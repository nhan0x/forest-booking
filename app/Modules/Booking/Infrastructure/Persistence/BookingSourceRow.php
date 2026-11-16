<?php

namespace App\Modules\Booking\Infrastructure\Persistence;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingSourceRow extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'issues' => 'array', 'cooperation_month' => 'date', 'resolved_at' => 'datetime'];
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return $user->role === 'staff' ? $q->where('owner_id', $user->id) : $q;
    }

    public function scopeNeedsReview(Builder $q): Builder
    {
        return $q->whereNull('resolved_at')->where('issues', '!=', '[]');
    }

    /**
     * Keep Vietnamese text readable in the JSON columns so issue filters (LIKE) match rows written by the importer.
     */
    protected function asJson($value, $flags = 0): string|false
    {
        return parent::asJson($value, $flags | JSON_UNESCAPED_UNICODE);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
