<?php

namespace App\Modules\Creators\Infrastructure\Persistence;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Creator extends Model
{
    protected $guarded = [];

    /**
     * The staff member who looks after this KOC.
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Managers see the whole directory; everyone else only the KOC they look after.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->role === 'manager' ? $query : $query->where('owner_id', $user->id);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
