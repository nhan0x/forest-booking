<?php

namespace App\Modules\Payments\Application;

use App\Models\User;
use App\Modules\Payments\Infrastructure\Persistence\Payment;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Payment $record): bool
    {
        return $user->role !== 'staff' || $record->booking->owner_id === $user->id;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['manager', 'finance'], true);
    }

    public function update(User $user, Payment $record): bool
    {
        return false;
    }

    public function delete(User $user, Payment $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
