<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ImportBookingSnapshot
{
    public function handle(array $snapshot, int $year, array $owners, bool $dryRun = false): array
    {
        foreach ($owners as $id) {
            if (! User::whereKey($id)->where('role', 'staff')->exists()) {
                throw new RuntimeException('Người phụ trách phải là tài khoản nhân viên hiện có.');
            }
        }
        $stats = ['source_rows' => 0, 'bookings_created' => 0, 'videos_created' => 0, 'duplicates' => 0, 'unmapped' => 0, 'skipped' => 0];
        DB::beginTransaction();
        try {
            foreach ($snapshot['rows'] as $r) {
                if (! isset($owners[$r['owner']])) {
                    continue;
                }
                $owner = (int) $owners[$r['owner']];
                $month = sprintf('%04d-%02d-01', $year, $r['month']);
                $key = hash('sha256', $snapshot['spreadsheet_id'].'|'.$r['sheet'].'|'.$r['row']);
                $existing = DB::table('booking_source_rows')->where('source_key', $key)->first();
                if ($existing) {
                    if ((int) $existing->owner_id !== $owner || $existing->cooperation_month !== $month) {
                        throw new RuntimeException('Dòng nguồn đã có người phụ trách hoặc tháng khác, cần đối chiếu.');
                    }
                    if (json_decode($existing->payload, true)['raw'] !== $r['raw']) {
                        throw new RuntimeException('Dòng nguồn đã đổi, cần đối chiếu trước khi cập nhật: '.$r['sheet'].' / '.$r['row']);
                    }
                    $stats['skipped']++;

                    continue;
                }
                $month = sprintf('%04d-%02d-01', $year, $r['month']);
                $issues = $r['issues'];
                if ($r['published_at'] && (int) substr($r['published_at'], 0, 4) !== $year) {
                    $issues[] = 'Năm đăng trong ô nguồn khác năm hợp tác đã xác nhận';
                }
                if ($r['url'] && ! preg_match('~/video/\d+~', $r['url'])) {
                    $issues[] = 'Link rút gọn chưa xác minh ID video; cần đối chiếu trùng clip';
                }
                if (preg_match('~/@([^/]+)/video/~', $r['url'], $author) && strtolower($author[1]) !== $r['handle']) {
                    $issues[] = 'Kênh trong link video khác ID KOC';
                }
                $bookingId = null;
                $videoId = null;
                if ($r['handle']) {
                    $creator = DB::table('creators')->where('tiktok_id', $r['handle'])->first();
                    $creatorId = $creator?->id ?? DB::table('creators')->insertGetId([
                        'name' => $r['name'], 'tiktok_id' => $r['handle'], 'contact' => $r['contact'] ?: null,
                        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $legacyCode = $r['owner'] === 'Thảo' && $r['month'] === 7 ? 'T7-1859847379-'.$r['anchor'] : null;
                    $code = 'GS-'.substr(hash('sha256', $snapshot['spreadsheet_id'].'|'.$r['sheet']), 0, 12).'-'.$r['anchor'];
                    $booking = DB::table('bookings')->where('code', $legacyCode ?? $code)->first();
                    if ($booking && ((int) $booking->owner_id !== $owner || (int) $booking->creator_id !== (int) $creatorId || $booking->cooperation_month !== $month)) {
                        throw new RuntimeException('Đợt hiện có không khớp nhân viên/KOC/tháng: '.$booking->code);
                    }
                    $bookingId = $booking?->id;
                    if (! $bookingId) {
                        $bookingId = DB::table('bookings')->insertGetId([
                            'code' => $code, 'creator_id' => $creatorId, 'owner_id' => $owner, 'cooperation_month' => $month,
                            'fee' => $r['fee'], 'fee_type' => $r['fee_type'], 'promised_clips' => null,
                            'sample_products' => json_encode($r['product'] === 'Chưa rõ' ? [] : [$r['product']], JSON_UNESCAPED_UNICODE),
                            'sample_status' => $r['status'] === 'ĐÃ GỬI SP' ? 'sent' : 'unknown',
                            'status' => 'active', 'source_payment' => $r['source_payment'] ?: null,
                            'notes' => 'Nguồn Google Sheets: '.$r['sheet'].' · nhóm dòng '.$r['anchor'].' · phí gốc: '.$r['source_fee'].'. Xem Đối chiếu dữ liệu nhập để tra toàn bộ ô nguồn.',
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $stats['bookings_created']++;
                    }
                    if ($r['url'] && preg_match('~^https?://(?:[a-z0-9-]+\.)?tiktok\.com/\S+$~i', $r['url'])) {
                        $videoKey = preg_match('~/video/(\d+)~', $r['url'], $matches) ? $matches[1] : 'SHORT-'.hash('sha256', $r['url']);
                        $video = DB::table('videos')->where('video_key', $videoKey)->orWhere('url', $r['url'])->first();
                        if ($video) {
                            $videoId = $video->id;
                            $issues[] = 'Video đã tồn tại, không cộng thêm; giữ liên kết tới video #'.$videoId;
                            $stats['duplicates']++;
                            if ((int) $video->booking_id !== (int) $bookingId) {
                                $issues[] = 'Video xuất hiện ở nhiều đợt/tháng, cần xác nhận đợt gốc';
                            }
                        } else {
                            $videoId = DB::table('videos')->insertGetId([
                                'booking_id' => $bookingId, 'video_key' => $videoKey, 'url' => $r['url'], 'product' => $r['product'],
                                'published_at' => $r['published_at'], 'ads_code' => $r['ads_code'] ?: null,
                                'clip_fee' => $r['fee_type'] === 'clip' ? $r['fee'] : null,
                                'created_at' => now(), 'updated_at' => now(),
                            ]);
                            $stats['videos_created']++;
                        }
                    }
                } else {
                    $stats['unmapped']++;
                }
                $headers = array_change_key_case($r['headers'], CASE_UPPER);
                $sourceDate = null;
                foreach ($headers as $column => $label) {
                    if (in_array(mb_strtolower(trim($label)), ['ngày air', 'ngày đăng tải'], true)) {
                        $sourceDate = $r['resolved'][$column] ?? null;
                    }
                }
                DB::table('booking_source_rows')->insert([
                    'source_key' => $key, 'sheet' => $r['sheet'], 'source_row' => $r['row'], 'cooperation_month' => $month,
                    'owner_id' => $owner, 'booking_id' => $bookingId, 'video_id' => $videoId, 'koc' => $r['handle'] ?: null,
                    'source_fee' => $r['source_fee'], 'source_date' => $sourceDate, 'source_status' => $r['status'], 'source_url' => $r['url'],
                    'payload' => json_encode(['headers' => $r['headers'], 'raw' => $r['raw'], 'resolved' => $r['resolved']], JSON_UNESCAPED_UNICODE),
                    'issues' => json_encode($issues, JSON_UNESCAPED_UNICODE), 'snapshot_hash' => $snapshot['sha256'],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $stats['source_rows']++;
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $stats;
    }
}
