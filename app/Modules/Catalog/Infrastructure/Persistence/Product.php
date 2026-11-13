<?php

namespace App\Modules\Catalog\Infrastructure\Persistence;

use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A product KOCs can promote, grouped by brand. Aliases are the free-text names staff typed in the old sheet,
 * so imports land on the right product instead of creating "Dầu Ủ" next to "Dầu ủ".
 */
class Product extends Model
{
    public const UNKNOWN = 'Chưa rõ sản phẩm';

    protected $guarded = [];

    /** @var array<string, int>|null */
    private static ?array $lookup = null;

    protected function casts(): array
    {
        return ['aliases' => 'array', 'is_active' => 'boolean', 'sample_cost' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$lookup = null);
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function getLabelAttribute(): string
    {
        return $this->brand.' · '.$this->name;
    }

    /**
     * Options for a select, grouped by brand. Products already on a record stay selectable even after being hidden.
     *
     * @param  list<int>  $keep
     * @return array<string, array<int, string>>
     */
    public static function options(array $keep = []): array
    {
        return self::query()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_filter($keep)))
            ->orderBy('brand')->orderBy('sort')->orderBy('name')->get()
            ->groupBy('brand')->map(fn ($group) => $group->pluck('name', 'id')->all())->all();
    }

    /**
     * Match a name typed in the sheet ("Dầu Ủ", "Gội xả yoneya", "Forest Hair") to a catalog product.
     */
    public static function resolve(?string $raw): ?int
    {
        $key = self::normalize((string) $raw);
        if ($key === '' || $key === 'chưa rõ') {
            return null;
        }
        if (self::$lookup === null) {
            $byAlias = $byBrandName = $byName = [];
            foreach (self::all() as $p) {
                foreach ($p->aliases ?? [] as $alias) {
                    $byAlias[self::normalize($alias)] = $p->id;
                }
                $byBrandName[self::normalize($p->brand.' '.$p->name)] = $p->id;
                $byName[self::normalize($p->name)][] = $p->id;
            }
            $unique = array_map(fn ($ids) => $ids[0], array_filter($byName, fn ($ids) => count($ids) === 1));
            self::$lookup = $byAlias + $byBrandName + $unique;
        }

        return self::$lookup[$key] ?? null;
    }

    public static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text)));
    }

    public static function forget(): void
    {
        self::$lookup = null;
    }
}
