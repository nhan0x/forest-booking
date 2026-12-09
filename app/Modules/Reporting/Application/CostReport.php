<?php

namespace App\Modules\Reporting\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Content\Infrastructure\Persistence\Video;
use App\Modules\Reporting\Infrastructure\Persistence\MetricImport;
use App\Modules\Reporting\Infrastructure\Persistence\VideoMetric;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Cost vs. sales: what each KOC / staff member / month / product cost, what was paid, and the GMV their clips
 * brought in (from imported Seller Center files). Bookings with unknown fees are counted but kept out of cost.
 */
final class CostReport
{
    /** @var array<string, string> */
    public const GROUPS = ['koc' => 'KOC', 'owner' => 'Nhân viên', 'month' => 'Tháng hợp tác', 'brand' => 'Thương hiệu', 'product' => 'Sản phẩm'];

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, total: array<string, mixed>, gmvPeriods: string}
     */
    public function build(User $viewer, string $fromMonth, string $toMonth, ?int $owner, string $groupBy): array
    {
        $from = CarbonImmutable::createFromFormat('!Y-m', $fromMonth)->startOfMonth();
        $to = CarbonImmutable::createFromFormat('!Y-m', $toMonth)->endOfMonth();
        $bookings = Booking::visibleTo($viewer)->where('status', 'active')->when($owner, fn ($q) => $q->where('owner_id', $owner))
            ->whereBetween('cooperation_month', [$from->toDateString(), $to->toDateString()])
            ->with(['creator', 'owner', 'videos.product', 'payments'])->get();
        $videoIds = $bookings->flatMap(fn (Booking $b) => $b->videos->pluck('id'));
        $metrics = VideoMetric::whereIn('video_id', $videoIds)->selectRaw('video_id, SUM(gmv) gmv, SUM(items_sold) items')->groupBy('video_id')->get()->keyBy('video_id');

        $lines = in_array($groupBy, ['product', 'brand'], true) ? $this->productLines($bookings, $metrics, $groupBy) : $bookings->map(fn (Booking $b) => [
            'key' => match ($groupBy) {
                'owner' => $b->owner?->name ?? 'Chưa rõ', 'month' => $b->cooperation_month->format('Y-m'), default => '@'.($b->creator?->tiktok_id ?? 'unknown')
            },
            'label' => match ($groupBy) {
                'owner' => $b->owner?->name ?? 'Chưa rõ', 'month' => $b->cooperation_month->format('m/Y'), default => '@'.($b->creator?->tiktok_id ?? 'unknown').' · '.($b->creator?->name ?? 'Chưa rõ')
            },
            'booking' => $b->id, 'clips' => $b->videos->count(), 'cost' => $b->due, 'paid' => $b->paid, 'balance' => $b->balance,
            'gmv' => (int) $b->videos->sum(fn (Video $v) => $metrics[$v->id]->gmv ?? 0),
            'items' => (int) $b->videos->sum(fn (Video $v) => $metrics[$v->id]->items ?? 0),
        ]);
        $rows = $lines->groupBy('key')->map(fn (Collection $g) => self::summarise($g, $g->first()['label']))->sortByDesc('gmv')->values();

        return ['rows' => $rows, 'total' => self::summarise($lines, 'Tổng'), 'gmvPeriods' => MetricImport::orderBy('period_start')->get()->map->label->implode(', ')];
    }

    /**
     * Product view: a booking's fee is split evenly across its clips (an estimate — one batch fee covers several products).
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  Collection<int, VideoMetric>  $metrics
     * @return Collection<int, array<string, mixed>>
     */
    private function productLines(Collection $bookings, Collection $metrics, string $groupBy): Collection
    {
        return $bookings->flatMap(function (Booking $b) use ($metrics, $groupBy) {
            if ($b->videos->isEmpty()) {
                return [['key' => 'Chưa có clip', 'label' => 'Chưa có clip', 'booking' => $b->id, 'clips' => 0, 'cost' => $b->due, 'paid' => $b->paid, 'balance' => $b->balance, 'gmv' => 0, 'items' => 0]];
            }
            $share = fn (?int $amount) => $amount === null ? null : (int) round($amount / $b->videos->count());

            $label = fn (Video $v) => $groupBy === 'brand' ? ($v->product?->brand ?? 'Chưa rõ thương hiệu') : ($v->product?->label ?? Product::UNKNOWN);

            return $b->videos->map(fn (Video $v) => ['key' => $label($v), 'label' => $label($v), 'booking' => $b->id, 'clips' => 1,
                'cost' => $share($b->due), 'paid' => $share($b->paid), 'balance' => $share($b->balance),
                'gmv' => (int) ($metrics[$v->id]->gmv ?? 0), 'items' => (int) ($metrics[$v->id]->items ?? 0)]);
        });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private static function summarise(Collection $lines, string $label): array
    {
        $known = $lines->whereNotNull('cost');
        $cost = (int) $known->sum('cost');
        $gmv = (int) $lines->sum('gmv');
        $items = (int) $lines->sum('items');

        return [
            'label' => $label, 'bookings' => $lines->pluck('booking')->unique()->count(), 'clips' => (int) $lines->sum('clips'),
            'cost' => $cost, 'unknown' => $lines->whereNull('cost')->pluck('booking')->unique()->count(),
            'paid' => (int) $lines->sum('paid'), 'balance' => (int) $known->sum('balance'), 'gmv' => $gmv, 'items' => $items,
            'roas' => $cost > 0 ? round($gmv / $cost, 2) : null,
            'cost_per_item' => $items > 0 && $cost > 0 ? (int) round($cost / $items) : null,
        ];
    }
}
