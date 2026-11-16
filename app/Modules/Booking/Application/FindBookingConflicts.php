<?php

namespace App\Modules\Booking\Application;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Creators\Infrastructure\Persistence\Creator;
use Carbon\CarbonImmutable;

/**
 * Warns before two staff members work the same KOC at the same time, before one person books the same KOC twice in a month,
 * or before booking a blacklisted KOC.
 */
final class FindBookingConflicts
{
    /** Bookings by other staff within this many months either side count as a clash. */
    public const WINDOW_MONTHS = 2;

    /**
     * @return list<string> Human-readable warnings; empty when it is safe to book.
     */
    public function warnings(?int $creatorId, ?string $month, ?int $ownerId, ?int $exceptBookingId = null): array
    {
        if (! $creatorId) {
            return [];
        }
        $warnings = [];
        $creator = Creator::find($creatorId);
        if ($creator?->rating === 'blacklist') {
            $warnings[] = 'KOC đang trong danh sách KHÔNG BOOK'.($creator->rating_note ? ': '.$creator->rating_note : '.');
        }
        $center = CarbonImmutable::parse(preg_match('/^\d{4}-\d{2}$/', (string) $month) ? $month.'-01' : ($month ?: today()))->startOfMonth();
        $clashes = Booking::with('owner')->where('creator_id', $creatorId)->where('status', 'active')
            ->when($ownerId, fn ($q) => $q->where('owner_id', '!=', $ownerId))
            ->when($exceptBookingId, fn ($q) => $q->whereKeyNot($exceptBookingId))
            ->whereBetween('cooperation_month', [$center->subMonths(self::WINDOW_MONTHS)->toDateString(), $center->addMonths(self::WINDOW_MONTHS)->endOfMonth()->toDateString()])
            ->orderByDesc('cooperation_month')->get();
        $sameOwner = Booking::with('owner')->where('creator_id', $creatorId)->where('status', 'active')->whereDate('cooperation_month', $center->toDateString())
            ->when($ownerId, fn ($q) => $q->where('owner_id', $ownerId))
            ->when($exceptBookingId, fn ($q) => $q->whereKeyNot($exceptBookingId))
            ->when(! $ownerId, fn ($q) => $q->whereRaw('1 = 0'))
            ->get();
        foreach ($sameOwner as $twin) {
            $warnings[] = $twin->owner->name.' đã có đợt '.$twin->code.' với KOC này trong cùng tháng '.$twin->cooperation_month->format('m/Y').'. Nếu đây là đợt thêm, không phải bấm trùng, hãy tích ô xác nhận.';
        }
        foreach ($clashes as $clash) {
            $warnings[] = $clash->owner->name.' đang book KOC này: đợt '.$clash->code.' tháng '.$clash->cooperation_month->format('m/Y').' ('.$clash->stage->label().').';
        }

        return $warnings;
    }
}
