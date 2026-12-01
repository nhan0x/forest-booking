<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Reporting\Application\DashboardCache;
use Illuminate\Support\Collection;

/**
 * Powers Bé Dâu's dedicated 2-brand workspace (Forest Hair & Yoneya), including
 * side-by-side tracking for KOCs who receive samples from both brands.
 */
final class SampleBrandWorkspace
{
    public const BRAND_FOREST = 'Forest Hair';

    public const BRAND_YONEYA = 'Yoneya';

    /** @var list<string> */
    public const COMMON_REQUESTED_ITEMS = [
        'COMBO GỘI XẢ 100ML',
        'DẦU GỘI 330ML',
        'Ủ 30ml',
        'KEM Ủ TÓC TẶNG DẦU DƯỠNG',
    ];

    /** @var list<string> */
    public const COMMON_PRODUCT_CODES = [
        '1737318631265699030',
        '1729633393767450838',
        '1731561764370549700',
        '1731022016370019268',
    ];

    /** @var array<string, string> */
    public const TRACKING_STATUS_OPTIONS = [
        'Đã hoàn thành' => 'Đã hoàn thành',
        'Chưa lên video' => 'Chưa lên video',
        'Hủy đơn' => 'Hủy đơn',
    ];

    /**
     * @return array<int, Product>
     */
    private static ?array $productsById = null;

    /**
     * Product select options scoped to Bé Dâu's two brands (Forest Hair & Yoneya).
     *
     * @param  list<int>  $keep
     * @return array<string, array<int, string>>
     */
    public static function productOptions(array $keep = []): array
    {
        $all = Product::options($keep);
        $filtered = array_intersect_key($all, array_flip([self::BRAND_FOREST, self::BRAND_YONEYA]));

        return $filtered !== [] ? $filtered : $all;
    }

    public static function defaultProductCodeFor(?int $productId): ?string
    {
        if (! $productId) {
            return null;
        }

        return self::productsById()[$productId]?->sku ?: null;
    }

    public static function isOwner(?User $user): bool
    {
        if (! $user instanceof User || $user->role !== 'staff') {
            return false;
        }

        $ownerEmail = trim((string) config('sample_sheets.owner_email', ''));
        if ($ownerEmail !== '') {
            return mb_strtolower($user->email) === mb_strtolower($ownerEmail);
        }

        $ownerName = trim((string) config('sample_sheets.owner_name', 'Bé Dâu'));

        return mb_strtolower(trim($user->name)) === mb_strtolower($ownerName);
    }

    public static function resolveOwnerUser(): ?User
    {
        $email = trim((string) config('sample_sheets.owner_email', ''));
        if ($email !== '') {
            return User::where('role', 'staff')->where('email', $email)->first();
        }

        $name = trim((string) config('sample_sheets.owner_name', 'Bé Dâu'));

        return User::where('role', 'staff')->get()->first(
            fn (User $u) => mb_strtolower(trim($u->name)) === mb_strtolower($name)
        );
    }

    /**
     * Resolves the brand of a booking from its sample products, external_key, or videos.
     */
    public static function brandOf(Booking $booking): string
    {
        $products = self::productsById();
        foreach ($booking->sample_products ?? [] as $pid) {
            if (isset($products[(int) $pid])) {
                return $products[(int) $pid]->brand;
            }
        }

        $ext = (string) ($booking->external_key ?? '');
        if ($ext !== '') {
            foreach (config('sample_sheets.sources', []) as $source) {
                $prefix = 'sample:'.substr((string) ($source['spreadsheet_id'] ?? ''), 0, 16).':';
                if (str_starts_with($ext, $prefix)) {
                    return (string) ($source['brand'] ?? self::BRAND_FOREST);
                }
            }
        }

        return self::BRAND_FOREST;
    }

    /**
     * @return list<string>
     */
    public static function productNamesOf(Booking $booking): array
    {
        $products = self::productsById();
        $names = [];
        foreach ($booking->sample_products ?? [] as $pid) {
            if (isset($products[(int) $pid])) {
                $names[] = $products[(int) $pid]->name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Returns booking IDs belonging to a specific brand for the given owner.
     *
     * @return list<int>
     */
    public static function bookingIdsForBrand(User $owner, string $brand): array
    {
        return DashboardCache::remember("sample_brand_ids:{$owner->id}:{$brand}", function () use ($owner, $brand): array {
            return Booking::query()
                ->where('owner_id', $owner->id)
                ->get(['id', 'sample_products', 'external_key'])
                ->filter(fn (Booking $b) => self::brandOf($b) === $brand)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        });
    }

    /**
     * Returns creator IDs that have bookings in BOTH Forest Hair and Yoneya for the given owner.
     *
     * @return list<int>
     */
    public static function dualBrandCreatorIds(User $owner): array
    {
        return DashboardCache::remember("sample_dual_creators:{$owner->id}", function () use ($owner): array {
            $brandsByCreator = [];
            Booking::query()
                ->where('owner_id', $owner->id)
                ->where('status', 'active')
                ->get(['id', 'creator_id', 'sample_products', 'external_key'])
                ->each(function (Booking $b) use (&$brandsByCreator): void {
                    $brandsByCreator[$b->creator_id][self::brandOf($b)] = true;
                });

            $dual = [];
            foreach ($brandsByCreator as $creatorId => $brands) {
                if (isset($brands[self::BRAND_FOREST], $brands[self::BRAND_YONEYA])) {
                    $dual[] = (int) $creatorId;
                }
            }

            return $dual;
        });
    }

    /**
     * Returns all brands a creator is working with under this owner.
     *
     * @return list<string>
     */
    public static function brandsForCreator(User $owner, int $creatorId): array
    {
        $map = DashboardCache::remember("sample_creator_brands:{$owner->id}", function () use ($owner): array {
            $out = [];
            Booking::query()
                ->where('owner_id', $owner->id)
                ->where('status', 'active')
                ->get(['id', 'creator_id', 'sample_products', 'external_key'])
                ->each(function (Booking $b) use (&$out): void {
                    $out[$b->creator_id][self::brandOf($b)] = true;
                });

            return array_map(fn (array $set) => array_keys($set), $out);
        });

        return $map[$creatorId] ?? [];
    }

    /**
     * Builds the full view model for Bé Dâu's 2-brand workspace.
     *
     * @return array<string, mixed>
     */
    public function build(User $owner, string $month = 'all', string $brandFilter = 'all', string $clipFilter = 'all', string $search = ''): array
    {
        $baseData = DashboardCache::remember("sample_workspace:{$owner->id}:{$month}", function () use ($owner, $month): array {
            $allBookings = Booking::query()
                ->where('owner_id', $owner->id)
                ->where('status', 'active')
                ->with(['creator:id,name,tiktok_id,contact,rating', 'videos:id,booking_id,url,ads_code,published_at'])
                ->orderByDesc('cooperation_month')
                ->orderByDesc('id')
                ->get();

            $months = $allBookings
                ->map(fn (Booking $b) => $b->cooperation_month?->format('Y-m'))
                ->filter()
                ->unique()
                ->sortDesc()
                ->values()
                ->all();

            $scoped = $month === 'all'
                ? $allBookings
                : $allBookings->filter(fn (Booking $b) => $b->cooperation_month?->format('Y-m') === $month)->values();

            $creatorBrands = [];
            $enriched = $scoped->map(function (Booking $b) use (&$creatorBrands): array {
                $brand = self::brandOf($b);
                $creatorBrands[$b->creator_id][$brand] = true;

                return [
                    'id' => $b->id,
                    'code' => $b->code,
                    'creator_id' => $b->creator_id,
                    'creator_name' => $b->creator?->name ?? '',
                    'tiktok_id' => $b->creator?->tiktok_id ?? '',
                    'brand' => $brand,
                    'products' => self::productNamesOf($b),
                    'month' => $b->cooperation_month?->format('m/Y') ?? '—',
                    'sent_at' => $b->sent_at?->format('d/m') ?? '—',
                    'notes' => $b->notes,
                    'clips_count' => $b->videos->count(),
                    'has_ads_code' => $b->videos->contains(fn ($v) => filled($v->ads_code)),
                    'videos' => $b->videos->map(fn ($v) => [
                        'url' => $v->url,
                        'has_ads' => filled($v->ads_code),
                    ])->values()->all(),
                ];
            });

            $dualCreatorIds = [];
            foreach ($creatorBrands as $cid => $brands) {
                if (isset($brands[self::BRAND_FOREST], $brands[self::BRAND_YONEYA])) {
                    $dualCreatorIds[$cid] = true;
                }
            }

            $rows = $enriched->map(fn (array $row) => [
                ...$row,
                'is_dual' => isset($dualCreatorIds[$row['creator_id']]),
            ])->values()->all();

            $rowsCollection = collect($rows);

            $summarize = function (Collection $items): array {
                return [
                    'kocs' => $items->pluck('creator_id')->unique()->count(),
                    'bookings' => $items->count(),
                    'clips' => (int) $items->sum('clips_count'),
                    'done' => $items->where('clips_count', '>', 0)->count(),
                    'pending' => $items->where('clips_count', 0)->count(),
                ];
            };

            $dualKocs = $rowsCollection
                ->where('is_dual', true)
                ->groupBy('creator_id')
                ->map(function (Collection $group): array {
                    $first = $group->first();
                    $forest = $group->where('brand', self::BRAND_FOREST);
                    $yoneya = $group->where('brand', self::BRAND_YONEYA);
                    $forestClips = (int) $forest->sum('clips_count');
                    $yoneyaClips = (int) $yoneya->sum('clips_count');

                    $status = match (true) {
                        $forestClips > 0 && $yoneyaClips > 0 => ['key' => 'both_done', 'label' => 'Đã có clip cả 2 brand', 'tone' => 'success'],
                        $forestClips > 0 && $yoneyaClips === 0 => ['key' => 'missing_yoneya', 'label' => 'Thiếu clip Yoneya', 'tone' => 'warning'],
                        $forestClips === 0 && $yoneyaClips > 0 => ['key' => 'missing_forest', 'label' => 'Thiếu clip Forest Hair', 'tone' => 'warning'],
                        default => ['key' => 'none', 'label' => 'Chưa có clip cả 2', 'tone' => 'gray'],
                    };

                    return [
                        'creator_id' => $first['creator_id'],
                        'creator_name' => $first['creator_name'],
                        'tiktok_id' => $first['tiktok_id'],
                        'forest' => [
                            'products' => $forest->flatMap(fn ($r) => $r['products'])->unique()->values()->all(),
                            'bookings' => $forest->count(),
                            'clips' => $forestClips,
                            'videos' => $forest->flatMap(fn ($r) => $r['videos'])->values()->all(),
                        ],
                        'yoneya' => [
                            'products' => $yoneya->flatMap(fn ($r) => $r['products'])->unique()->values()->all(),
                            'bookings' => $yoneya->count(),
                            'clips' => $yoneyaClips,
                            'videos' => $yoneya->flatMap(fn ($r) => $r['videos'])->values()->all(),
                        ],
                        'status' => $status,
                    ];
                })
                ->sortByDesc(fn (array $k) => $k['forest']['clips'] + $k['yoneya']['clips'])
                ->values()
                ->all();

            return [
                'months' => $months,
                'summary' => [
                    'all' => $summarize($rowsCollection),
                    'forest' => $summarize($rowsCollection->where('brand', self::BRAND_FOREST)),
                    'yoneya' => $summarize($rowsCollection->where('brand', self::BRAND_YONEYA)),
                    'dual' => [
                        'kocs' => count($dualKocs),
                        'both_done' => collect($dualKocs)->where('status.key', 'both_done')->count(),
                        'partial' => collect($dualKocs)->whereIn('status.key', ['missing_yoneya', 'missing_forest'])->count(),
                        'none' => collect($dualKocs)->where('status.key', 'none')->count(),
                    ],
                ],
                'rows' => $rows,
                'dualKocs' => $dualKocs,
            ];
        });

        $term = mb_strtolower(ltrim(trim($search), '@'));

        $filteredRows = collect($baseData['rows'])
            ->when($brandFilter === 'forest', fn ($c) => $c->where('brand', self::BRAND_FOREST))
            ->when($brandFilter === 'yoneya', fn ($c) => $c->where('brand', self::BRAND_YONEYA))
            ->when($brandFilter === 'dual', fn ($c) => $c->where('is_dual', true))
            ->when($clipFilter === 'done', fn ($c) => $c->where('clips_count', '>', 0))
            ->when($clipFilter === 'pending', fn ($c) => $c->where('clips_count', 0))
            ->when($term !== '', fn ($c) => $c->filter(
                fn (array $r) => str_contains(mb_strtolower($r['tiktok_id']), $term)
                    || str_contains(mb_strtolower($r['creator_name']), $term)
                    || str_contains(mb_strtolower(implode(' ', $r['products'])), $term)
            ))
            ->values()
            ->all();

        $filteredDual = collect($baseData['dualKocs'])
            ->when($clipFilter === 'done', fn ($c) => $c->where('status.key', 'both_done'))
            ->when($clipFilter === 'pending', fn ($c) => $c->where('status.key', '!=', 'both_done'))
            ->when($term !== '', fn ($c) => $c->filter(
                fn (array $k) => str_contains(mb_strtolower($k['tiktok_id']), $term)
                    || str_contains(mb_strtolower($k['creator_name']), $term)
            ))
            ->values()
            ->all();

        return [
            'months' => $baseData['months'],
            'summary' => $baseData['summary'],
            'rows' => $filteredRows,
            'dualKocs' => $filteredDual,
        ];
    }

    /**
     * @return array<int, Product>
     */
    private static function productsById(): array
    {
        if (self::$productsById === null) {
            self::$productsById = Product::all()->keyBy('id')->all();
        }

        return self::$productsById;
    }

    public static function forgetCache(): void
    {
        self::$productsById = null;
    }
}
