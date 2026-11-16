<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\Booking;

class BookingPolicy
{
    /** Accounting works only from payment requests and the payment ledger. */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    public function view(User $user, Booking $record): bool
    {
        return $user->role === 'manager' || ($user->role === 'staff' && $record->owner_id === $user->id);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    public function update(User $user, Booking $record): bool
    {
        return $user->role === 'manager' || ($user->role === 'staff' && $record->owner_id === $user->id);
    }

    public function delete(User $user, Booking $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
