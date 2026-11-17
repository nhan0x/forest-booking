<?php

namespace App\Modules\Reporting\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class BookingOverview
{
    /**
     * One line per staff member for a single day: KOC newly booked that day, KOC who posted a clip that day,
     * and what is still owed across all their bookings (known fees only; unknown fees are counted apart).
     *
     * @return array{date: string, rows: Collection<int, array{id: int, name: string, booked: int, posted: int, clips: int, owed: int, unknown_fee: int}>, total: array{booked: int, posted: int, clips: int, owed: int, unknown_fee: int}}
     */
    public function day(User $user, string $date, ?int $owner = null): array
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        $staff = User::where('role', 'staff')->where('is_active', true)->when($owner, fn ($q) => $q->whereKey($owner))->orderBy('name')->get();
        $bookings = Booking::visibleTo($user)->whereIn('owner_id', $staff->pluck('id'))->where('status', 'active')->with(['videos', 'payments'])->get();
        $videos = Video::whereDate('published_at', $day)->whereHas('booking', fn ($q) => $q->whereIn('owner_id', $staff->pluck('id')))->with('booking')->get();
        $rows = $staff->map(function (User $person) use ($bookings, $videos, $day) {
            $mine = $bookings->where('owner_id', $person->id);
            $posted = $videos->filter(fn (Video $v) => $v->booking->owner_id === $person->id);

            return [
                'id' => $person->id,
                'name' => $person->name,
                'booked' => $mine->filter(fn (Booking $b) => $b->created_at->isSameDay($day))->pluck('creator_id')->unique()->count(),
                'posted' => $posted->pluck('booking.creator_id')->unique()->count(),
                'clips' => $posted->count(),
                'owed' => (int) $mine->sum(fn (Booking $b) => $b->balance ?? 0),
                'unknown_fee' => $mine->filter(fn (Booking $b) => $b->due === null)->count(),
                'upcoming' => (int) $mine->sum(fn (Booking $b) => $b->upcoming ?? 0),
            ];
        })->values();

        return [
            'date' => $day->toDateString(),
            'rows' => $rows,
            'total' => collect(['booked', 'posted', 'clips', 'owed', 'unknown_fee', 'upcoming'])->mapWithKeys(fn (string $k) => [$k => (int) $rows->sum($k)])->all(),
        ];
    }

    public function get(User $user, string $month, ?int $owner = null): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->endOfMonth();
        $base = Booking::visibleTo($user)->when($owner, fn ($q) => $q->where('owner_id', $owner));
        $cohort = (clone $base)->whereBetween('cooperation_month', [$start, $end])->with(['creator', 'owner', 'videos', 'payments'])->get();
        $videos = Video::whereIn('booking_id', (clone $base)->select('id'))->whereBetween('published_at', [$start, $end])->with(['booking.creator', 'booking.owner'])->get();
        $daily = $videos->groupBy(fn ($v) => $v->published_at->format('j'))->map->count();
        $lastDay = $start->isSameMonth(today()) ? today()->day : $start->daysInMonth;
        $peakDay = $daily->sortDesc()->keys()->first();
        $rhythm = ['peakDay' => $peakDay, 'peak' => $peakDay ? $daily[$peakDay] : 0, 'average' => $lastDay ? round($videos->count() / $lastDay, 1) : 0,
            'emptyDays' => collect(range(1, $lastDay))->reject(fn (int $d) => $daily->has($d))->count(), 'daysCounted' => $lastDay];
        $members = User::where('role', 'staff')->when($user->role === 'staff', fn ($q) => $q->whereKey($user->id))->when($owner, fn ($q) => $q->whereKey($owner))->get()->map(function ($person) use ($cohort, $videos) {
            $b = $cohort->where('owner_id', $person->id);
            $v = $videos->filter(fn ($v) => $v->booking->owner_id === $person->id);

            return ['id' => $person->id, 'name' => $person->name, 'cast' => $b->filter(fn ($b) => $b->fee !== null && $b->fee > 0)->count(), 'free' => $b->whereStrict('fee', 0)->count(), 'unknown' => $b->whereNull('fee')->count(), 'koc' => $v->pluck('booking.creator_id')->unique()->count(), 'clips' => $v->count(), 'balance' => $b->sum('balance')];
        });

        return ['missingDates' => Video::whereIn('booking_id', (clone $base)->select('id'))->whereNull('published_at')->count(), 'bookings' => $cohort, 'videos' => $videos, 'daily' => $daily, 'days' => $start->daysInMonth, 'members' => $members, 'batchCount' => $cohort->count(), 'clipCount' => $videos->count(), 'kocCount' => $videos->pluck('booking.creator_id')->unique()->count(), 'balance' => $cohort->sum('balance'), 'unknown' => $cohort->whereNull('due')->count(), 'missingAds' => $videos->filter(fn ($v) => blank($v->ads_code))->count(), 'reminders' => $cohort->filter->needs_reminder, 'paid' => $cohort->sum('paid'), 'dateLabel' => $start->format('m/Y'), 'rhythm' => $rhythm];
    }
}
