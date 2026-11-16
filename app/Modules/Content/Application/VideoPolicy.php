<?php

namespace App\Modules\Content\Application;

use App\Models\User;
use App\Modules\Content\Infrastructure\Persistence\Video;

class VideoPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    public function view(User $user, Video $record): bool
    {
        return $user->role === 'manager' || ($user->role === 'staff' && $record->booking->owner_id === $user->id);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    public function update(User $user, Video $record): bool
    {
        return $user->role === 'manager' || ($user->role === 'staff' && $record->booking->owner_id === $user->id);
    }

    public function delete(User $user, Video $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
