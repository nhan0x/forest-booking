<?php

namespace App\Modules\Booking\Application;

use App\Models\User;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;

class BookingSourceRowPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    public function view(User $user, BookingSourceRow $record): bool
    {
        return $user->role === 'manager' || ($user->role === 'staff' && $record->owner_id === $user->id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Marking a source row as handled; the raw sheet cells themselves are never editable.
     */
    public function update(User $user, BookingSourceRow $record): bool
    {
        return $this->view($user, $record);
    }

    public function delete(User $user, BookingSourceRow $record): bool
    {
        return false;
    }
}
