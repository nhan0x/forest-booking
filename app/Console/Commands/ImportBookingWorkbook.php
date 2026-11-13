<?php

namespace App\Console\Commands;

use App\Modules\Booking\Application\ImportBookingSnapshot as Importer;
use Illuminate\Console\Command;
use RuntimeException;
use Symfony\Component\Process\Process;

class ImportBookingWorkbook extends Command
{
    protected $signature = 'booking:import-xlsx {file : Bản xuất .xlsx gốc của BOOKING FOREST HAIR}
        {--year= : Năm hợp tác đã xác nhận}
        {--owners= : JSON ánh xạ tên nhân viên trong tab sang ID tài khoản, VD {"Thảo":2,"Ngân":3}}
        {--tabs= : Dấu hiệu tên tab = tên nhân viên; mặc định MINH NGÂN=Ngân,THẢO=Thảo,NGÂN=Ngân}
        {--dry-run : Chỉ thống kê, không lưu}';

    protected $description = 'Đọc các tab KOC theo tháng từ file Excel và nhập lặp lại an toàn: dòng cũ bỏ qua, dòng sửa vào hàng chờ xử lý, video không trùng';

    public function handle(Importer $importer): int
    {
        $year = filter_var($this->option('year'), FILTER_VALIDATE_INT);
        $owners = json_decode($this->option('owners') ?: '{}', true, flags: JSON_THROW_ON_ERROR);
        if (! $year || $year < 2000 || $year > 2100 || ! $owners || ! is_file($this->argument('file'))) {
            $this->error('Cần file .xlsx, --year và --owners.');

            return self::FAILURE;
        }
        $reader = new Process(['python3', '-I', base_path('scripts/read_booking_workbook.py'), realpath($this->argument('file')), '--owners', $this->option('tabs') ?: 'MINH NGÂN=Ngân,THẢO=Thảo,NGÂN=Ngân']);
        $reader->setTimeout(300)->mustRun();
        $snapshot = json_decode($reader->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $snapshot['rows'] = array_values(array_filter($snapshot['rows'], fn (array $r) => isset($owners[$r['owner']])));
        $this->info('Đọc '.count($snapshot['rows']).' dòng từ các tab đã ánh xạ.');
        try {
            $stats = $importer->handle($snapshot, $year, $owners, (bool) $this->option('dry-run'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->table(['Dòng mới', 'Đợt mới', 'Video mới', 'Video trùng', 'Thiếu ID KOC', 'Không đổi', 'Sheet đã sửa'], [array_values($stats)]);
        $this->line($this->option('dry-run') ? 'Chạy thử: chưa lưu gì.' : 'Đã lưu. Xem "Dòng cần xử lý" trên web.');

        return self::SUCCESS;
    }
}
