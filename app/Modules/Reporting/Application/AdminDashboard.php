<?php

namespace App\Modules\Reporting\Application;

use App\Models\User;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use App\Modules\Payments\Presentation\Filament\Resources\PaymentRequestResource;
use App\Modules\Reporting\Presentation\Filament\Pages\Tasks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything the manager's home screen shows, in the order a manager reads it:
 * what needs a decision now, how the month is going against last month, where bookings stand, and who did what.
 */
final class AdminDashboard
{
    public function __construct(private BookingOverview $overview, private CostReport $costs) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $viewer, string $month, ?int $owner = null, ?string $day = null): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $previous = $start->subMonthNoOverflow();
        $report = $this->overview->get($viewer, $month, $owner);
        $before = $this->overview->get($viewer, $previous->format('Y-m'), $owner);
        $money = $this->costs->build($viewer, $month, $month, $owner, 'koc')['total'];
        $byOwner = $this->costs->build($viewer, $month, $month, $owner, 'owner')['rows']->keyBy('label');

        return [
            'month' => $start,
            'actions' => $this->actions($viewer, $owner),
            'kpis' => [
                'bookings' => ['now' => $report['batchCount'], 'before' => $before['batchCount']],
                'clips' => ['now' => $report['clipCount'], 'before' => $before['clipCount']],
                'koc' => ['now' => $report['kocCount'], 'before' => $before['kocCount']],
            ],
            'compare' => $this->samePeriod($viewer, $start, $owner),
            'money' => $money,
            'debt' => $this->debt($viewer, $owner),
            'pipeline' => $this->pipeline($report['bookings']),
            'topKoc' => $this->topKoc($report['videos']),
            'report' => $report,
            'today' => $this->overview->day($viewer, $day ?? today()->toDateString(), $owner),
            'staff' => $report['members']->map(fn (array $m) => [...$m,
                'cost' => $byOwner[$m['name']]['cost'] ?? 0,
                'gmv' => $byOwner[$m['name']]['gmv'] ?? 0,
                'roas' => $byOwner[$m['name']]['roas'] ?? null,
            ])->sortByDesc('clips')->values(),
        ];
    }

    /**
     * This month so far against the same days of last month (a finished month: the whole of both months),
     * so the first half of a month is never compared with a full one.
     *
     * @return array{now: array{from: CarbonImmutable, to: CarbonImmutable}, before: array{from: CarbonImmutable, to: CarbonImmutable}, rows: list<array{key: string, label: string, hint: string, now: int, before: int}>}
     */
    private function samePeriod(User $viewer, CarbonImmutable $start, ?int $owner): array
    {
        $end = $start->isSameMonth(today()) ? CarbonImmutable::today() : $start->endOfMonth()->startOfDay();
        $prevStart = $start->subMonthNoOverflow();
        $prevEnd = $start->isSameMonth(today()) ? $prevStart->addDays(min($end->day, $prevStart->daysInMonth) - 1) : $prevStart->endOfMonth()->startOfDay();
        $count = function (CarbonImmutable $from, CarbonImmutable $to) use ($viewer, $owner): array {
            $bookings = Booking::visibleTo($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner));
            $videos = Video::whereHas('booking', fn ($q) => $q->visibleTo($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner)))
                ->whereBetween('published_at', [$from->toDateString(), $to->toDateString()])->with('booking:id,creator_id')->get(['id', 'booking_id']);

            return [
                'bookings' => (clone $bookings)->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])->count(),
                'clips' => $videos->count(),
                'koc' => $videos->pluck('booking.creator_id')->unique()->count(),
            ];
        };
        $now = $count($start, $end);
        $before = $count($prevStart, $prevEnd);
        $labels = [
            'bookings' => ['Đợt chốt mới', 'Số đợt hợp tác được tạo trên web'],
            'clips' => ['Video KOC đã đăng', 'Tính theo ngày KOC đăng thật'],
            'koc' => ['KOC đã đăng video', 'Mỗi KOC đếm một lần dù đăng nhiều clip'],
        ];

        return [
            'now' => ['from' => $start, 'to' => $end],
            'before' => ['from' => $prevStart, 'to' => $prevEnd],
            'rows' => collect($labels)->map(fn (array $l, string $k) => ['key' => $k, 'label' => $l[0], 'hint' => $l[1], 'now' => $now[$k], 'before' => $before[$k]])->values()->all(),
        ];
    }

    /**
     * What is owed to KOC right now across every running booking (any month), and what per-clip bookings will add
     * once the promised clips are posted. Unknown fees are counted, never guessed.
     *
     * @return array{owed: int, upcoming: int, unknown: int, bookings: int}
     */
    private function debt(User $viewer, ?int $owner): array
    {
        $bookings = Booking::visibleTo($viewer)->where('status', 'active')->when($owner, fn ($q) => $q->where('owner_id', $owner))->with(['videos', 'payments'])->get();

        return [
            'owed' => (int) $bookings->sum(fn (Booking $b) => $b->balance ?? 0),
            'upcoming' => (int) $bookings->sum(fn (Booking $b) => $b->upcoming ?? 0),
            'unknown' => $bookings->filter(fn (Booking $b) => $b->due === null || $b->upcoming === null)->count(),
            'bookings' => $bookings->count(),
        ];
    }

    /**
     * Counts that need someone to act, each with where to go to act on it.
     *
     * @return list<array{key: string, title: string, hint: string, count: int, amount: int|null, tone: string, url: string}>
     */
    private function actions(User $viewer, ?int $owner): array
    {
        $bookings = fn () => Booking::visibleTo($viewer)->where('status', 'active')->when($owner, fn ($q) => $q->where('owner_id', $owner));
        $requests = fn (string $status) => PaymentRequest::visibleTo($viewer)->where('status', $status)
            ->when($owner, fn ($q) => $q->whereHas('booking', fn ($b) => $b->where('owner_id', $owner)));
        $waiting = array_map(fn (BookingStage $s) => $s->value, BookingStage::waitingForClips());
        $remind = $bookings()->where('stage', BookingStage::SampleSent->value)->whereDate('sent_at', '<=', today()->subDays(TaskList::REMIND_AFTER_DAYS))
            ->where(fn ($q) => $q->whereNull('air_deadline')->orWhereDate('air_deadline', '>=', today()))->count();
        $missingAds = Video::whereHas('booking', fn ($q) => $q->visibleTo($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner)))
            ->where(fn ($q) => $q->whereNull('ads_code')->orWhere('ads_code', ''))->whereDate('published_at', '>=', today()->subDays(TaskList::RECENT_DAYS))->count();
        $bookingsUrl = fn (string $tab) => BookingResource::getUrl(parameters: ['tab' => $tab]);
        $requestsUrl = fn (string $status) => PaymentRequestResource::getUrl(parameters: ['filters' => ['status' => ['value' => $status]]]);

        return [
            ['key' => 'approve', 'title' => 'Đề xuất chi chờ duyệt', 'hint' => 'Bạn duyệt thì kế toán mới chuyển tiền', 'count' => $requests('pending')->count(), 'amount' => (int) $requests('pending')->sum('amount'), 'tone' => 'danger', 'url' => $requestsUrl('pending')],
            ['key' => 'overdue', 'title' => 'Quá hạn air', 'hint' => 'Đã qua hạn mà KOC chưa đủ clip', 'count' => $bookings()->whereDate('air_deadline', '<', today())->whereIn('stage', $waiting)->count(), 'amount' => null, 'tone' => 'danger', 'url' => $bookingsUrl('overdue')],
            ['key' => 'remind', 'title' => 'Cần nhắc KOC', 'hint' => 'Gửi mẫu từ '.TaskList::REMIND_AFTER_DAYS.' ngày, chưa có clip', 'count' => $remind, 'amount' => null, 'tone' => 'warning', 'url' => Tasks::getUrl()],
            ['key' => 'unknown_fee', 'title' => 'Chưa rõ phí', 'hint' => 'Chưa tính được công nợ', 'count' => $bookings()->whereNull('fee')->count(), 'amount' => null, 'tone' => 'warning', 'url' => $bookingsUrl('unknown_fee')],
            ['key' => 'ads', 'title' => 'Thiếu mã ads', 'hint' => 'Video '.TaskList::RECENT_DAYS.' ngày qua chưa có mã', 'count' => $missingAds, 'amount' => null, 'tone' => 'info', 'url' => VideoResource::getUrl()],
            ['key' => 'to_transfer', 'title' => 'Đã duyệt, chờ chuyển', 'hint' => 'Kế toán đang xử lý', 'count' => $requests('approved')->count(), 'amount' => (int) $requests('approved')->sum('amount'), 'tone' => 'gray', 'url' => $requestsUrl('approved')],
        ];
    }

    /**
     * Bookings of the month by step, in the order a booking moves through them.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return list<array{stage: string, label: string, color: string, count: int}>
     */
    private function pipeline(Collection $bookings): array
    {
        $order = [BookingStage::New, BookingStage::SampleSent, BookingStage::Demo, BookingStage::Airing, BookingStage::Aired, BookingStage::Done, BookingStage::Unknown, BookingStage::Cancelled];

        return collect($order)->map(fn (BookingStage $s) => ['stage' => $s->value, 'label' => $s->label(), 'color' => $s->color(), 'count' => $bookings->where('stage', $s)->count()])
            ->filter(fn (array $row) => $row['count'] > 0)->values()->all();
    }

    /**
     * The five KOC with the most clips posted this month.
     *
     * @param  Collection<int, Video>  $videos
     * @return list<array{handle: string, name: string, owner: string, clips: int}>
     */
    private function topKoc(Collection $videos): array
    {
        return $videos->groupBy('booking.creator_id')->map(fn (Collection $vs) => [
            'handle' => $vs->first()->booking->creator->tiktok_id,
            'name' => $vs->first()->booking->creator->name,
            'owner' => $vs->first()->booking->owner->name,
            'clips' => $vs->count(),
        ])->sortByDesc('clips')->take(5)->values()->all();
    }
}
