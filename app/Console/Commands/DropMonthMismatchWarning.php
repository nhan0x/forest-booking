<?php

namespace App\Console\Commands;

use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes the retired "post month differs from tab month" reason from stored source rows.
 * Only that one reason is removed: other reasons, resolved status and the raw sheet cells stay as they are.
 * Safe to run again; each real run saves the previous reasons so they can be restored.
 */
class DropMonthMismatchWarning extends Command
{
    public const WARNING = 'Ngày đăng khác tháng tab';

    protected $signature = 'booking:drop-month-warning
        {--dry-run : Chỉ thống kê, không lưu}
        {--restore= : Đường dẫn file sao lưu (trong storage/app/private) để trả lại lý do cũ}';

    protected $description = 'Bỏ riêng lý do "Ngày đăng khác tháng tab" khỏi các dòng nguồn đã nhập (chạy lặp lại an toàn)';

    public function handle(): int
    {
        if ($this->option('restore')) {
            return $this->restore((string) $this->option('restore'));
        }
        $affected = $this->affectedRows();
        $before = $this->stats();
        $this->table(['', 'Số dòng'], [
            ['Dòng có lý do "'.self::WARNING.'"', count($affected)],
            ['  · chỉ có lý do này (sẽ rời danh sách cần xử lý nếu chưa xử lý)', collect($affected)->filter(fn (array $issues) => count($issues) === 1)->count()],
            ['  · còn lý do khác (giữ nguyên các lý do đó)', collect($affected)->filter(fn (array $issues) => count($issues) > 1)->count()],
            ['Dòng đang cần xử lý trước khi chạy', $before['pending']],
        ]);
        if ($affected === []) {
            $this->info('Không còn dòng nào có lý do này. Không thay đổi gì.');

            return self::SUCCESS;
        }
        if ($this->option('dry-run')) {
            $this->line('Chạy thử: chưa lưu gì.');

            return self::SUCCESS;
        }

        $backup = 'maintenance/month-warning-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($backup, json_encode(array_map(fn (array $issues) => $issues, $affected), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        DB::transaction(function () use ($affected, $backup): void {
            foreach ($affected as $id => $issues) {
                $kept = array_values(array_filter($issues, fn (string $issue) => $issue !== self::WARNING));
                DB::table('booking_source_rows')->where('id', $id)->update(['issues' => json_encode($kept, JSON_UNESCAPED_UNICODE)]);
            }
            DB::table('audit_logs')->insert([
                'actor_id' => null, 'entity_type' => 'review', 'entity_id' => 0, 'event' => 'cleaned',
                'changes' => json_encode(['removed_warning' => count($affected), 'backup_file' => $backup], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $after = $this->stats();
        $this->table(['', 'Trước', 'Sau'], [
            ['Dòng có lý do "'.self::WARNING.'"', count($affected), count($this->affectedRows())],
            ['Dòng đang cần xử lý', $before['pending'], $after['pending']],
            ['Tổng dòng nguồn (không xoá dòng nào)', $before['total'], $after['total']],
        ]);
        $this->info('Đã lưu. Lý do cũ được sao lưu tại storage/app/private/'.$backup.' (dùng --restore để trả lại).');

        return self::SUCCESS;
    }

    /**
     * @return array<int, list<string>> row id → its current reasons, only rows that still carry the warning
     */
    private function affectedRows(): array
    {
        return DB::table('booking_source_rows')->where('issues', 'like', '%'.self::WARNING.'%')->orderBy('id')->pluck('issues', 'id')
            ->map(fn (string $json) => json_decode($json, true))
            ->filter(fn (array $issues) => in_array(self::WARNING, $issues, true))
            ->all();
    }

    /**
     * @return array{pending: int, total: int}
     */
    private function stats(): array
    {
        return ['pending' => BookingSourceRow::needsReview()->count(), 'total' => BookingSourceRow::count()];
    }

    private function restore(string $file): int
    {
        if (! Storage::disk('local')->exists($file)) {
            $this->error('Không tìm thấy file sao lưu: '.$file);

            return self::FAILURE;
        }
        $saved = json_decode(Storage::disk('local')->get($file), true, flags: JSON_THROW_ON_ERROR);
        $restored = 0;
        DB::transaction(function () use ($saved, &$restored): void {
            foreach ($saved as $id => $issues) {
                $current = DB::table('booking_source_rows')->where('id', $id)->value('issues');
                if ($current === null || in_array(self::WARNING, json_decode($current, true), true)) {
                    continue;
                }
                $merged = array_values(array_unique([...$issues, ...json_decode($current, true)]));
                DB::table('booking_source_rows')->where('id', $id)->update(['issues' => json_encode($merged, JSON_UNESCAPED_UNICODE)]);
                $restored++;
            }
        });
        $this->info("Đã trả lại lý do cũ cho {$restored} dòng.");

        return self::SUCCESS;
    }
}
