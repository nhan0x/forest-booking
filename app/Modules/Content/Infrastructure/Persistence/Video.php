<?php

namespace App\Modules\Content\Infrastructure\Persistence;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Video extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn (self $model) => $model->booking?->refreshStage());
        static::deleted(fn (self $model) => $model->booking?->refreshStage());
    }

    protected function casts(): array
    {
        return ['published_at' => 'date', 'clip_fee' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
