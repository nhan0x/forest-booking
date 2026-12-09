<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Reporting\Application\DashboardCache;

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
