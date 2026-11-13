<?php

namespace App\Modules\Booking\Domain;

final class BookingAmounts
{
    public static function due(?int $fee, string $type, array $clipFees): ?int
    {
        if ($fee === null) {
            return null;
        }
        if ($type === 'batch') {
            return $fee;
        }
        if (in_array(null, $clipFees, true)) {
            return null;
        }

        return array_sum($clipFees);
    }

    public static function paymentStatus(?int $due, int $paid): string
    {
        if ($due === null) {
            return 'Chưa rõ phí';
        }
        if ($due === 0) {
            return $paid > 0 ? 'Cần kiểm tra' : 'Không áp dụng';
        }
        if ($paid > $due) {
            return 'Trả vượt';
        }
        if ($paid === $due) {
            return 'Đã trả';
        }

        return $paid > 0 ? 'Đã trả một phần' : 'Chưa trả';
    }
}
