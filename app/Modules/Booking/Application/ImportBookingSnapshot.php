<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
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
        self::assertNotSanitized($snapshot);
        $stats = ['source_rows' => 0, 'bookings_created' => 0, 'videos_created' => 0, 'duplicates' => 0, 'unmapped' => 0, 'skipped' => 0, 'changed' => 0];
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
                    $previous = json_decode($existing->payload, true)['raw'];
                    if ($previous === $r['raw']) {
                        $stats['skipped']++;

                        continue;
                    }
                    $this->recordChangedRow($existing, $r, $previous, $snapshot['sha256'], $stats);
                    $stats['changed']++;

                    continue;
                }
                $month = sprintf('%04d-%02d-01', $year, $r['month']);
                $issues = $r['issues'];
                if (filled($r['product']) && $r['product'] !== 'Chưa rõ' && ! Product::resolve($r['product'])) {
                    $issues[] = 'Sản phẩm "'.$r['product'].'" chưa có trong danh mục: thêm tên này vào Sản phẩm rồi nhập lại';
                }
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
                    $bookingId = $booking ? (int) $booking->id : null;
                    if (! $bookingId) {
                        $bookingId = DB::table('bookings')->insertGetId([
                            'code' => $code, 'creator_id' => $creatorId, 'owner_id' => $owner, 'cooperation_month' => $month,
                            'fee' => $r['fee'], 'fee_type' => $r['fee_type'], 'promised_clips' => null,
                            'sample_products' => json_encode(array_values(array_filter([Product::resolve($r['product'])]))),
                            'sample_status' => $r['status'] === 'ĐÃ GỬI SP' ? 'sent' : 'unknown',
                            'status' => 'active', 'source_payment' => $r['source_payment'] ?: null,
                            'notes' => 'Nguồn Google Sheets: '.$r['sheet'].' · nhóm dòng '.$r['anchor'].' · phí gốc: '.$r['source_fee'].'. Xem Đối chiếu dữ liệu nhập để tra toàn bộ ô nguồn.',
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $stats['bookings_created']++;
                    }
                    $videoId = $this->attachVideo($r, $bookingId, $issues, $stats);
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
            DB::table('audit_logs')->insert([
                'actor_id' => auth()->id(), 'entity_type' => 'import', 'entity_id' => 0, 'event' => 'imported',
                'changes' => json_encode(['file_sha256' => $snapshot['sha256'], ...$stats], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $touched = DB::table('booking_source_rows')->where('snapshot_hash', $snapshot['sha256'])->whereNotNull('booking_id')->distinct()->pluck('booking_id');
            Booking::with(['videos', 'payments'])->whereIn('id', $touched)->get()->each->refreshStage();
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $stats;
    }

    /**
     * Links a sheet row's air link to its booking, never counting the same clip twice.
     *
     * @param  array<string, mixed>  $r
     * @param  list<string>  $issues
     * @param  array<string, int>  $stats
     */
    private function attachVideo(array $r, ?int $bookingId, array &$issues, array &$stats): ?int
    {
        if (! $bookingId || ! $r['url'] || ! preg_match('~^https?://(?:[a-z0-9-]+\.)?tiktok\.com/\S+$~i', $r['url'])) {
            return null;
        }
        $videoKey = preg_match('~/video/(\d+)~', $r['url'], $matches) ? $matches[1] : 'SHORT-'.hash('sha256', $r['url']);
        $video = DB::table('videos')->where('video_key', $videoKey)->orWhere('url', $r['url'])->first();
        if ($video) {
            $issues[] = 'Video đã tồn tại, không cộng thêm; giữ liên kết tới video #'.$video->id;
            $stats['duplicates']++;
            if ((int) $video->booking_id !== $bookingId) {
                $issues[] = 'Video xuất hiện ở nhiều đợt/tháng, cần xác nhận đợt gốc';
            }

            return (int) $video->id;
        }
        $stats['videos_created']++;

        return DB::table('videos')->insertGetId([
            'booking_id' => $bookingId, 'video_key' => $videoKey, 'url' => $r['url'], 'product_id' => Product::resolve($r['product']), 'source_product' => $r['product'],
            'published_at' => $r['published_at'], 'ads_code' => $r['ads_code'] ?: null,
            'clip_fee' => $r['fee_type'] === 'clip' ? $r['fee'] : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * A row edited in the sheet after it was imported: keep the booking as staff left it,
     * add a newly filled air link as a video, and put the row back in the review queue with the cell diff.
     *
     * @param  array<string, mixed>  $r
     * @param  array<string, string>  $previous
     * @param  array<string, int>  $stats
     */
    private function recordChangedRow(object $existing, array $r, array $previous, string $snapshotHash, array &$stats): void
    {
        $issues = json_decode($existing->issues, true);
        $diff = [];
        foreach (array_unique([...array_keys($previous), ...array_keys($r['raw'])]) as $column) {
            $before = $previous[$column] ?? '';
            $after = $r['raw'][$column] ?? '';
            if ($before !== $after) {
                $label = trim($r['headers'][$column] ?? $column);
                $diff[] = $label.': "'.mb_strimwidth($before, 0, 60, '…').'" → "'.mb_strimwidth($after, 0, 60, '…').'"';
            }
        }
        $issues[] = 'Sheet đã sửa sau lần nhập trước ('.now()->format('d/m/Y').'): '.implode('; ', $diff);
        $videoId = $existing->video_id ?? $this->attachVideo($r, $existing->booking_id ? (int) $existing->booking_id : null, $issues, $stats);
        DB::table('booking_source_rows')->where('id', $existing->id)->update([
            'payload' => json_encode(['headers' => $r['headers'], 'raw' => $r['raw'], 'resolved' => $r['resolved'], 'previous_raw' => $previous], JSON_UNESCAPED_UNICODE),
            'issues' => json_encode($issues, JSON_UNESCAPED_UNICODE), 'video_id' => $videoId, 'source_url' => $r['url'],
            'source_status' => $r['status'], 'source_fee' => $r['source_fee'], 'snapshot_hash' => $snapshotHash,
            'resolved_at' => null, 'resolved_by' => null, 'updated_at' => now(),
        ]);
    }

    /**
     * Refuse anonymised demo exports so masked cells never overwrite real records.
     *
     * @param  array{rows: list<array<string, mixed>>}  $snapshot
     */
    private static function assertNotSanitized(array $snapshot): void
    {
        $masked = 0;
        foreach ($snapshot['rows'] as $r) {
            foreach ($r['raw'] as $value) {
                if (str_contains((string) $value, '[Đã ẩn') || str_contains((string) $value, '[Thông tin đã ẩn') || str_starts_with((string) $value, 'ADS-MAU-')) {
                    $masked++;
                }
            }
        }
        if ($masked > 0) {
            throw new RuntimeException('File đã bị ẩn hoặc thay dữ liệu ('.$masked.' ô như "[Đã ẩn]", "ADS-MAU-…"). Dùng bản xuất gốc từ Google Sheets để nhập.');
        }
    }
}
