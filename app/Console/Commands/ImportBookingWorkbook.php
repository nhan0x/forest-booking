<?php

namespace App\Console\Commands;

use App\Modules\Booking\Application\SyncBookingSheet;
use Illuminate\Console\Command;
use RuntimeException;

class ImportBookingWorkbook extends Command
{
    protected $signature = 'booking:import-xlsx {file : Bản xuất .xlsx gốc của BOOKING FOREST HAIR}
        {--year= : Năm hợp tác đã xác nhận}
        {--owners= : JSON ánh xạ tên nhân viên trong tab sang ID tài khoản, VD {"Thảo":2,"Ngân":3}; để trống = tự khớp theo tên tài khoản nhân viên}
        {--tabs= : Dấu hiệu tên tab = tên nhân viên, để trống tên nếu tab ghi phụ trách từng dòng}
        {--year-of= : Tab thuộc năm khác năm --year, VD "BOOKING KOC T12=2025"}
        {--dry-run : Chỉ thống kê, không lưu}';

    protected $description = 'Đọc các tab KOC theo tháng từ file Excel và nhập lặp lại an toàn: dòng cũ bỏ qua, dòng sửa vào hàng chờ xử lý, video không trùng';

    public function handle(SyncBookingSheet $sync): int
    {
        $year = filter_var($this->option('year'), FILTER_VALIDATE_INT);
        $owners = $this->option('owners') ? json_decode($this->option('owners'), true, flags: JSON_THROW_ON_ERROR) : null;
        if (! $year || $year < 2000 || $year > 2100 || $owners === [] || ! is_file($this->argument('file'))) {
            $this->error('Cần file .xlsx và --year.');

            return self::FAILURE;
        }
        try {
            $result = $sync->handle(realpath($this->argument('file')), $year, $owners, (bool) $this->option('dry-run'), $this->option('tabs'), $this->option('year-of'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Đọc '.$result['total'].' dòng, nhập '.$result['imported'].' dòng của các nhân viên đã ánh xạ.');
        foreach ($result['skipped_owners'] as $name => $count) {
            $this->warn("Bỏ qua {$count} dòng của \"{$name}\" (chưa khớp tài khoản nhân viên).");
        }
        $this->table(['Dòng mới', 'Đợt mới', 'Video mới', 'Video trùng', 'Thiếu ID KOC', 'Không đổi', 'Sheet đã sửa'], [array_values($result['stats'])]);
        $this->line($this->option('dry-run') ? 'Chạy thử: chưa lưu gì.' : 'Đã lưu. Xem "Dòng cần xử lý" trên web.');

        return self::SUCCESS;
    }
}
