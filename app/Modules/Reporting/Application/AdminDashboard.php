<?php

namespace App\Modules\Reporting\Application;

use App\Models\User;
use App\Modules\Booking\Domain\BookingStage;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Booking\Presentation\Filament\Resources\BookingResource;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Content\Presentation\Filament\Resources\VideoResource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything the manager's home screen shows, in the order a manager reads it:
 * what needs a decision now, how the month is going against last month, where bookings stand, and who did what.
 */
final class AdminDashboard
{
    /** Days after sending the sample before the KOC should be reminded about the clip. */
    private const REMIND_AFTER_DAYS = 3;

    /** How far back "missing ads code" looks at published videos. */
    private const RECENT_DAYS = 30;

    public function __construct(private BookingOverview $overview, private CostReport $costs) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $viewer, string $month, ?int $owner = null, ?string $day = null): array
    {
        $resolvedDay = $day ?? today()->toDateString();
        $cacheKey = implode(':', [
            'admin',
            $viewer->id,
            $viewer->role,
            $month,
            $owner ?? 'all',
            $resolvedDay,
            today()->toDateString(),
        ]);

        $cached = DashboardCache::remember($cacheKey, function () use ($viewer, $month, $owner, $resolvedDay): array {
            $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
            $previous = $start->subMonthNoOverflow();
            $report = $this->overview->get($viewer, $month, $owner);
            $before = $this->overview->get($viewer, $previous->format('Y-m'), $owner);
            $money = $this->costs->build($viewer, $month, $month, $owner, 'koc')['total'];
            $byOwner = $this->costs->build($viewer, $month, $month, $owner, 'owner')['rows']->keyBy('label');
            $today = $this->overview->day($viewer, $resolvedDay, $owner);

            // Cache only plain PHP arrays/scalars (Laravel 13 unserializes cache with allowed_classes=false).
            return [
                'month_iso' => $start->toDateString(),
                'actions' => $this->actions($viewer, $owner),
                'kpis' => [
                    'bookings' => ['now' => $report['batchCount'], 'before' => $before['batchCount']],
                    'clips' => ['now' => $report['clipCount'], 'before' => $before['clipCount']],
                    'koc' => ['now' => $report['kocCount'], 'before' => $before['kocCount']],
                ],
                'money' => $money,
                'pipeline' => $this->pipeline($report['bookings']),
                'topKoc' => $this->topKoc($report['videos']),
                'report' => [
                    'missingDates' => $report['missingDates'],
                    'daily' => $report['daily']->all(),
                    'days' => $report['days'],
                    'members' => $report['members']->all(),
                    'batchCount' => $report['batchCount'],
                    'clipCount' => $report['clipCount'],
                    'kocCount' => $report['kocCount'],
                    'balance' => $report['balance'],
                    'unknown' => $report['unknown'],
                    'missingAds' => $report['missingAds'],
                    'paid' => $report['paid'],
                    'dateLabel' => $report['dateLabel'],
                    'rhythm' => $report['rhythm'],
                ],
                'today' => [
                    'date' => $today['date'],
                    'rows' => $today['rows']->all(),
                    'total' => $today['total'],
                ],
                'staff' => $report['members']->map(fn (array $m) => [...$m,
                    'cost' => $byOwner[$m['name']]['cost'] ?? 0,
                    'gmv' => $byOwner[$m['name']]['gmv'] ?? 0,
                    'roas' => $byOwner[$m['name']]['roas'] ?? null,
                ])->sortByDesc('clips')->values()->all(),
            ];
        });

        return [
            'month' => CarbonImmutable::parse($cached['month_iso']),
            'actions' => $cached['actions'],
            'kpis' => $cached['kpis'],
            'money' => $cached['money'],
            'pipeline' => $cached['pipeline'],
            'topKoc' => $cached['topKoc'],
            'report' => [
                ...$cached['report'],
                'daily' => collect($cached['report']['daily']),
                'members' => collect($cached['report']['members']),
            ],
            'today' => [
                ...$cached['today'],
                'rows' => collect($cached['today']['rows']),
            ],
            'staff' => collect($cached['staff']),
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
        $videos = fn () => Video::whereHas('booking', fn ($q) => $q->visibleTo($viewer)->when($owner, fn ($q) => $q->where('owner_id', $owner)));
        $waiting = array_map(fn (BookingStage $s) => $s->value, BookingStage::waitingForClips());
        $remind = $bookings()->where('stage', BookingStage::SampleSent->value)->whereDate('sent_at', '<=', today()->subDays(self::REMIND_AFTER_DAYS))
            ->where(fn ($q) => $q->whereNull('air_deadline')->orWhereDate('air_deadline', '>=', today()))->count();
        $missingAds = $videos()->where(fn ($q) => $q->whereNull('ads_code')->orWhere('ads_code', ''))->whereDate('published_at', '>=', today()->subDays(self::RECENT_DAYS))->count();
        $awaitingVideos = $videos()->awaitingPayment()->with(['booking.videos', 'booking.payments', 'payment'])->get();
        $overdueVideos = $awaitingVideos->filter(fn (Video $v) => $v->payment_state === 'overdue');
        $bookingsUrl = fn (string $tab) => BookingResource::getUrl(parameters: ['tab' => $tab]);
        $videosPaymentUrl = fn (string $status) => VideoResource::getUrl(parameters: ['filters' => ['payment_status' => ['value' => $status]]]);

        return [
            ['key' => 'payment_overdue', 'title' => 'Quá hạn thanh toán', 'hint' => 'Quá '.Video::PAYMENT_DUE_DAYS.' ngày từ khi có mã ads chưa chuyển', 'count' => $overdueVideos->count(), 'amount' => (int) $overdueVideos->sum('payable_amount'), 'tone' => 'danger', 'url' => $videosPaymentUrl('overdue')],
            ['key' => 'overdue', 'title' => 'Quá hạn air', 'hint' => 'Đã qua hạn mà KOC chưa đủ clip', 'count' => $bookings()->whereDate('air_deadline', '<', today())->whereIn('stage', $waiting)->count(), 'amount' => null, 'tone' => 'danger', 'url' => $bookingsUrl('overdue')],
            ['key' => 'remind', 'title' => 'Cần nhắc KOC', 'hint' => 'Gửi mẫu từ '.self::REMIND_AFTER_DAYS.' ngày, chưa có clip', 'count' => $remind, 'amount' => null, 'tone' => 'warning', 'url' => $bookingsUrl('waiting')],
            ['key' => 'unknown_fee', 'title' => 'Chưa rõ phí', 'hint' => 'Chưa tính được công nợ', 'count' => $bookings()->whereNull('fee')->count(), 'amount' => null, 'tone' => 'warning', 'url' => $bookingsUrl('unknown_fee')],
            ['key' => 'ads', 'title' => 'Thiếu mã ads', 'hint' => 'Video '.self::RECENT_DAYS.' ngày qua chưa có mã', 'count' => $missingAds, 'amount' => null, 'tone' => 'info', 'url' => VideoResource::getUrl()],
            ['key' => 'to_transfer', 'title' => 'Chờ kế toán chuyển', 'hint' => 'Đã có mã ads, hạn thanh toán '.Video::PAYMENT_DUE_DAYS.' ngày', 'count' => $awaitingVideos->count(), 'amount' => (int) $awaitingVideos->sum('payable_amount'), 'tone' => 'gray', 'url' => $videosPaymentUrl('unpaid')],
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
            'handle' => $vs->first()?->booking?->creator?->tiktok_id ?? 'unknown',
            'name' => $vs->first()?->booking?->creator?->name ?? 'Chưa rõ',
            'owner' => $vs->first()?->booking?->owner?->name ?? 'Chưa rõ',
            'clips' => $vs->count(),
        ])->sortByDesc('clips')->take(5)->values()->all();
    }
}
