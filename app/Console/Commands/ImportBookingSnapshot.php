<?php

namespace App\Console\Commands;

use App\Modules\Booking\Application\ImportBookingSnapshot as Importer;
use Illuminate\Console\Command;

class ImportBookingSnapshot extends Command
{
    protected $signature = 'booking:import-snapshot {file} {--year= : Năm hợp tác đã xác nhận} {--owners= : JSON ánh xạ tên nguồn sang ID nhân viên} {--dry-run}';

    protected $description = 'Nhập bản đối chiếu Google Sheets, giữ nguyên dòng nguồn và ngăn trùng video';

    public function handle(Importer $importer): int
    {
        $year = filter_var($this->option('year'), FILTER_VALIDATE_INT);
        if (! $year || $year < 2000 || $year > 2100) {
            $this->error('Cần --year là năm đã được xác nhận.');

            return self::FAILURE;
        }
        $owners = json_decode($this->option('owners') ?: '{}', true, flags: JSON_THROW_ON_ERROR);
        if (! $owners) {
            $this->error('Cần ánh xạ tài khoản nhân viên --owners.');

            return self::FAILURE;
        }
        $snapshot = json_decode(file_get_contents($this->argument('file')), true, flags: JSON_THROW_ON_ERROR);
        $this->line(json_encode($importer->handle($snapshot, $year, $owners, (bool) $this->option('dry-run')), JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
