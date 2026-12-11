<?php

namespace App\Modules\Content\Application;

use App\Models\User;
use App\Modules\Content\Infrastructure\Persistence\Video;

class VideoPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff', 'finance'], true);
    }

    public function view(User $user, Video $record): bool
    {
        return match ($user->role) {
            'manager' => true,
            'staff' => $record->booking->owner_id === $user->id,
            'finance' => $record->hasAdsCode(),
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    public function update(User $user, Video $record): bool
    {
        return $user->role === 'manager' || ($user->role === 'staff' && $record->booking->owner_id === $user->id);
    }

    public function pay(User $user, Video $record): bool
    {
        return in_array($user->role, ['manager', 'finance'], true)
            && $record->hasAdsCode()
            && ! $record->is_paid
            && ($record->payable_amount ?? 0) > 0;
    }

    /**
     * Whoever may edit a video may remove it when it was added by mistake, unless money was already sent for it.
     */
    public function delete(User $user, Video $record): bool
    {
        return $this->update($user, $record) && $record->payment === null;
    }

    public function deleteAny(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }
}
