<?php

namespace App\Modules\Reporting\Infrastructure\Persistence;

use App\Models\User;
use App\Modules\Content\Infrastructure\Persistence\Video;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VideoMetric extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['gmv' => 'integer', 'items_sold' => 'integer'];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(MetricImport::class, 'metric_import_id');
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    /**
     * Staff see sales of their own booked clips; manager and finance also see clips that sell without a booking.
     */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return $user->role === 'staff' ? $q->whereHas('video.booking', fn ($b) => $b->where('owner_id', $user->id)) : $q;
    }
}
