<?php

namespace App\Console\Commands;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use Illuminate\Console\Command;

class RefreshBookingStages extends Command
{
    protected $signature = 'bookings:refresh-stages';

    protected $description = 'Tính lại bước tiến độ của mọi đợt hợp tác từ video, thanh toán và trạng thái gửi mẫu';

    public function handle(): int
    {
        $counts = [];
        Booking::with(['videos', 'payments'])->chunkById(200, function ($bookings) use (&$counts): void {
            foreach ($bookings as $booking) {
                $stage = $booking->refreshStage()->label();
                $counts[$stage] = ($counts[$stage] ?? 0) + 1;
            }
        });
        foreach ($counts as $stage => $count) {
            $this->line($stage.': '.$count);
        }

        return self::SUCCESS;
    }
}
