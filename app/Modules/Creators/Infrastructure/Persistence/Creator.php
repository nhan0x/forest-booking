<?php

namespace App\Modules\Creators\Infrastructure\Persistence;

use App\Modules\Booking\Infrastructure\Persistence\Booking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Creator extends Model
{
    protected $guarded = [];

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
