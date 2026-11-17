<?php

namespace App\Modules\Creators\Application;

use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Creators\Infrastructure\Persistence\Creator;

/**
 * Everything the team has done with one KOC, so whoever books next can judge price and reliability.
 */
final class CreatorHistory
{
    /** A sample sent this long ago with no clip counts as "took the sample, never aired". */
    public const GHOSTED_AFTER_DAYS = 30;

    /**
     * @return array{bookings: int, clips: int, owners: string, last_month: ?string, fees: string, paid: int, on_time: string, ghosted: int}
     */
    public function summary(Creator $creator): array
    {
        $bookings = $creator->bookings()->with(['owner', 'videos', 'payments'])->get();
        $withDeadline = $bookings->filter(fn (Booking $b) => $b->air_deadline && $b->videos->whereNotNull('published_at')->isNotEmpty());
        $onTime = $withDeadline->filter(fn (Booking $b) => $b->videos->whereNotNull('published_at')->min('published_at')->lte($b->air_deadline))->count();
        $fees = $bookings->whereNotNull('fee')->map(fn (Booking $b) => number_format($b->fee, 0, ',', '.').'đ'.match ($b->fee_type) {
            'clip' => '/clip', 'batch' => '/đợt', default => ''
        })->unique()->values();

        return [
            'bookings' => $bookings->count(),
            'clips' => $bookings->sum(fn (Booking $b) => $b->videos->count()),
            'owners' => $bookings->pluck('owner.display_name')->unique()->implode(', '),
            'last_month' => $bookings->max('cooperation_month')?->format('m/Y'),
            'fees' => $fees->isEmpty() ? 'Chưa rõ' : $fees->implode(' · '),
            'paid' => (int) $bookings->sum('paid'),
            'on_time' => $withDeadline->isEmpty() ? 'Chưa đủ dữ liệu' : $onTime.'/'.$withDeadline->count().' đợt air đúng hạn',
            'ghosted' => $bookings->filter(fn (Booking $b) => $b->status === 'active' && $b->stage === BookingStage::SampleSent && $b->sent_at?->lte(today()->subDays(self::GHOSTED_AFTER_DAYS)))->count(),
        ];
    }
}
