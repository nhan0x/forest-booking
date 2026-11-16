<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The company starts using the web from December 2026 and drops everything imported from the Google Sheet:
 * bookings created by the import, their videos, every Sheet source row and the audit entries about them.
 * GMV rows imported from Seller Center are kept; they simply lose their link to the deleted video.
 * Kept: KOC directory, products, user accounts, and anything created on the web (bookings without Sheet rows).
 * Refuses to run if money was recorded against a Sheet booking, so no payment history is ever deleted silently.
 * Dry run by default; --force deletes.
 */
class PurgeSheetData extends Command
{
    protected $signature = 'booking:purge-sheet-data {--force : Xoá thật (mặc định chỉ chạy thử)}';

    protected $description = 'Xoá toàn bộ dữ liệu nhập từ Google Sheet (đợt, video, dòng nguồn), giữ danh bạ KOC, sản phẩm, tài khoản và dữ liệu tạo trên web';

    private const BOOKING = 'App\\Modules\\Booking\\Infrastructure\\Persistence\\Booking';

    private const VIDEO = 'App\\Modules\\Content\\Infrastructure\\Persistence\\Video';

    public function handle(): int
    {
        $bookings = DB::table('booking_source_rows')->whereNotNull('booking_id')->distinct()->pluck('booking_id');
        $videos = $this->idsIn('videos', 'booking_id', $bookings);
        $plan = $this->plan($bookings, $videos);

        $this->table(['Sẽ xoá', 'Số lượng'], collect($plan)->map(fn (int $n, string $label) => [$label, number_format($n, 0, ',', '.')])->values()->all());
        $this->table(['Giữ nguyên', 'Số lượng'], [
            ['Danh bạ KOC', number_format(DB::table('creators')->count(), 0, ',', '.')],
            ['Sản phẩm', DB::table('products')->count()],
            ['Dữ liệu GMV (chỉ bỏ liên kết tới video bị xoá)', DB::table('video_metrics')->count()],
            ['Tài khoản', DB::table('users')->count()],
            ['Đợt tạo trên web (không có dòng Sheet)', DB::table('bookings')->whereNotIn('id', $bookings)->count()],
        ]);

        $payments = $this->countIn('payments', 'booking_id', $bookings);
        $requests = $this->countIn('payment_requests', 'booking_id', $bookings);
        if ($payments || $requests) {
            $this->error("Dừng lại: có {$payments} khoản chi và {$requests} đề xuất chi gắn với đợt từ Sheet. Không xoá lịch sử tiền khi chưa được quản lý xác nhận riêng.");

            return self::FAILURE;
        }
        if (! $this->option('force')) {
            $this->line('Chạy thử: chưa xoá gì. Thêm --force để xoá thật (nhớ sao lưu trước).');

            return self::SUCCESS;
        }
        if (array_sum($plan) === 0) {
            $this->info('Không còn dữ liệu Sheet nào để xoá.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($bookings, $videos, $plan): void {
            foreach ($videos->chunk(1000) as $chunk) {
                DB::table('audit_logs')->where('entity_type', self::VIDEO)->whereIn('entity_id', $chunk)->delete();
            }
            DB::table('booking_source_rows')->delete();
            foreach ($videos->chunk(1000) as $chunk) {
                DB::table('videos')->whereIn('id', $chunk)->delete();
            }
            foreach ($bookings->chunk(1000) as $chunk) {
                DB::table('audit_logs')->where('entity_type', self::BOOKING)->whereIn('entity_id', $chunk)->delete();
                DB::table('bookings')->whereIn('id', $chunk)->delete();
            }
            DB::table('audit_logs')->whereIn('entity_type', ['import', 'review'])->where('event', '!=', 'purged')->delete();
            DB::table('audit_logs')->insert([
                'actor_id' => null, 'entity_type' => 'review', 'entity_id' => 0, 'event' => 'purged',
                'changes' => json_encode($plan, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $this->info('Đã xoá dữ liệu Sheet. Còn lại: '.DB::table('bookings')->count().' đợt, '.DB::table('videos')->count().' video, '.DB::table('booking_source_rows')->count().' dòng nguồn.');

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, int>  $bookings
     * @param  Collection<int, int>  $videos
     * @return array<string, int>
     */
    private function plan(Collection $bookings, Collection $videos): array
    {
        $auditBookings = $bookings->chunk(1000)->sum(fn ($c) => DB::table('audit_logs')->where('entity_type', self::BOOKING)->whereIn('entity_id', $c)->count());
        $auditVideos = $videos->chunk(1000)->sum(fn ($c) => DB::table('audit_logs')->where('entity_type', self::VIDEO)->whereIn('entity_id', $c)->count());

        return [
            'Đợt hợp tác nhập từ Sheet' => $bookings->count(),
            'Video của các đợt đó' => $videos->count(),
            'Dòng nguồn Sheet (gồm dòng chưa ghép đợt)' => DB::table('booking_source_rows')->count(),
            'Nhật ký về các đợt/video/lần nhập đó' => $auditBookings + $auditVideos + DB::table('audit_logs')->whereIn('entity_type', ['import', 'review'])->where('event', '!=', 'purged')->count(),
        ];
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return Collection<int, int>
     */
    private function idsIn(string $table, string $column, Collection $ids): Collection
    {
        return $ids->chunk(1000)->flatMap(fn ($c) => DB::table($table)->whereIn($column, $c)->pluck('id'))->values();
    }

    /**
     * @param  Collection<int, int>  $ids
     */
    private function countIn(string $table, string $column, Collection $ids): int
    {
        return $ids->chunk(1000)->sum(fn ($c) => DB::table($table)->whereIn($column, $c)->count());
    }
}
