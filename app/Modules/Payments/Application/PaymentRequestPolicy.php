<?php

namespace App\Modules\Payments\Application;

use App\Models\User;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;

class PaymentRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, PaymentRequest $record): bool
    {
        return match ($user->role) {
            'manager' => true,
            'staff' => $record->booking->owner_id === $user->id,
            'finance' => in_array($record->status, PaymentRequest::FINANCE_STATUSES, true),
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['manager', 'staff'], true);
    }

    /**
     * Approve or reject: only the manager decides where money goes.
     */
    public function decide(User $user, PaymentRequest $record): bool
    {
        return $user->role === 'manager' && $record->status === 'pending';
    }

    /**
     * Record the actual transfer for an approved request.
     */
    public function pay(User $user, PaymentRequest $record): bool
    {
        return in_array($user->role, ['manager', 'finance'], true) && $record->status === 'approved';
    }

    public function update(User $user, PaymentRequest $record): bool
    {
        return false;
    }

    public function delete(User $user, PaymentRequest $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
