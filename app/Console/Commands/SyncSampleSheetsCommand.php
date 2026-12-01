<?php

namespace App\Console\Commands;

use App\Modules\Booking\Application\SyncSampleSheets;
use Illuminate\Console\Command;
use RuntimeException;

class SyncSampleSheetsCommand extends Command
{
    protected $signature = 'forest:sync-sample-sheets
        {--force : Đồng bộ lại ngay cả khi file Google Sheet chưa thay đổi}
        {--dry-run : Chỉ kiểm tra dữ liệu, không ghi vào database}
        {--source= : Chỉ đồng bộ một spreadsheet_id cụ thể}';

    protected $description = 'Đồng bộ tự động 2 Google Sheets hàng mẫu vào tài khoản Thu Thảo';

    public function handle(SyncSampleSheets $sync): int
    {
        try {
            $results = $sync->syncAll(
                force: (bool) $this->option('force'),
                dryRun: (bool) $this->option('dry-run'),
                onlySpreadsheetId: $this->option('source') ?: null,
            );
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $failed = 0;
        foreach ($results as $r) {
            $stats = $r['stats'];
            if ($r['status'] === 'failed') {
                $failed++;
                $this->error("[{$r['label']}] Thất bại: {$r['error']}");

                continue;
            }

            if ($r['status'] === 'unchanged') {
                $this->line("[{$r['label']}] Không có thay đổi so với lần đồng bộ trước — bỏ qua.");

                continue;
            }

            $prefix = $r['status'] === 'dry_run' ? '[DRY-RUN] ' : '';
            $this->info(sprintf(
                '%s[%s] Duyệt: %d · KOC mới: %d · Đợt mới: %d · Đợt cập nhật: %d · Video mới: %d · Video cập nhật: %d · Trùng/bỏ qua: %d',
                $prefix,
                $r['label'],
                $stats['approved_rows'] ?? 0,
                $stats['creators_created'] ?? 0,
                $stats['bookings_created'] ?? 0,
                $stats['bookings_updated'] ?? 0,
                $stats['videos_created'] ?? 0,
                $stats['videos_updated'] ?? 0,
                $stats['videos_skipped_conflict'] ?? 0,
            ));

            foreach (array_slice($r['warnings'], 0, 10) as $warning) {
                $this->warn('  - '.$warning);
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
