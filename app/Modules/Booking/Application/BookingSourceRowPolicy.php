<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;

class BookingSourceRowPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'manager';
    }

    public function view(User $user, BookingSourceRow $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, BookingSourceRow $record): bool
    {
        return false;
    }

    public function delete(User $user, BookingSourceRow $record): bool
    {
        return false;
    }
}
