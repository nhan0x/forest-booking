<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class ImportBooking extends Command
{
    protected $signature = 'booking:import {file : Bản XLSX của BOOKING FOREST HAIR} {--dry-run : Lập bảng đối chiếu} {--report= : Đường dẫn JSON đầu ra}';

    protected $description = 'Đối chiếu dữ liệu booking theo dòng nguồn và vùng gộp ID KOC';

    public function handle(): int
    {
        if (! $this->option('dry-run') || ! is_file($this->argument('file'))) {
            $this->error('Cần file XLSX và tùy chọn --dry-run để lập bản đối chiếu.');

            return self::FAILURE;
        }

        $reader = new Process(['python3', base_path('scripts/read_booking_sheet.py'), realpath($this->argument('file'))]);
        $reader->mustRun();
        $report = json_decode($reader->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $report['source_sha256'] = hash_file('sha256', $this->argument('file'));
        $target = $this->option('report') ?: storage_path('app/private/imports/'.$report['source_sha256'].'.json');
        File::ensureDirectoryExists(dirname($target));
        File::replace($target, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $this->info($report['sheet']);
        $this->table(array_keys($report['summary']), [array_values($report['summary'])]);
        $this->line($target);

        return self::SUCCESS;
    }
}
