<?php

namespace App\Modules\Creators\Application;

use App\Models\User;
use App\Modules\Creators\Infrastructure\Persistence\Creator;

class CreatorPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    /** Every staff member can look up any KOC (contact, history, who is booking them) to avoid double booking. */
    public function view(User $user, Creator $record): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    public function update(User $user, Creator $record): bool
    {
        return $user->role === 'manager' || ($user->role === 'staff' && in_array($user->id, [$record->created_by, $record->owner_id], true));
    }

    public function delete(User $user, Creator $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
