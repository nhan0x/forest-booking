<?php

namespace App\Modules\Reporting\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Carbon\CarbonImmutable;

final class BookingOverview
{
    public function get(User $user, string $month, ?int $owner = null): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->endOfMonth();
        $base = Booking::visibleTo($user)->when($owner, fn ($q) => $q->where('owner_id', $owner));
        $cohort = (clone $base)->whereBetween('cooperation_month', [$start, $end])->with(['creator', 'owner', 'videos', 'payments'])->get();
        $videos = Video::whereIn('booking_id', (clone $base)->select('id'))->whereBetween('published_at', [$start, $end])->with(['booking.creator', 'booking.owner'])->get();
        $daily = $videos->groupBy(fn ($v) => $v->published_at->format('j'))->map->count();
        $members = User::where('role', 'staff')->when($user->role === 'staff', fn ($q) => $q->whereKey($user->id))->when($owner, fn ($q) => $q->whereKey($owner))->get()->map(function ($person) use ($cohort, $videos) {
            $b = $cohort->where('owner_id', $person->id);
            $v = $videos->filter(fn ($v) => $v->booking->owner_id === $person->id);

            return ['name' => $person->name, 'cast' => $b->filter(fn ($b) => $b->fee !== null && $b->fee > 0)->count(), 'free' => $b->whereStrict('fee', 0)->count(), 'unknown' => $b->whereNull('fee')->count(), 'koc' => $v->pluck('booking.creator_id')->unique()->count(), 'clips' => $v->count(), 'balance' => $b->sum('balance')];
        });

        return ['missingDates' => Video::whereIn('booking_id', (clone $base)->select('id'))->whereNull('published_at')->count(), 'bookings' => $cohort, 'videos' => $videos, 'daily' => $daily, 'days' => $start->daysInMonth, 'members' => $members, 'batchCount' => $cohort->count(), 'clipCount' => $videos->count(), 'kocCount' => $videos->pluck('booking.creator_id')->unique()->count(), 'balance' => $cohort->sum('balance'), 'unknown' => $cohort->whereNull('due')->count(), 'missingAds' => $videos->filter(fn ($v) => blank($v->ads_code))->count(), 'reminders' => $cohort->filter->needs_reminder, 'paid' => $cohort->sum('paid'), 'dateLabel' => $start->format('m/Y')];
    }
}
