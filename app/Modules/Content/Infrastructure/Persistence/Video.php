<?php

namespace App\Modules\Content\Infrastructure\Persistence;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Video extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['published_at' => 'date', 'clip_fee' => 'integer'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
