<?php

namespace App\Modules\Payments\Application;

use App\Models\User;
use App\Modules\Payments\Infrastructure\Persistence\Payment;

class PaymentPolicy
{
    /** Staff follow money through their own payment requests; the ledger is for the manager and accounting. */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['manager', 'finance'], true);
    }

    public function view(User $user, Payment $record): bool
    {
        return in_array($user->role, ['manager', 'finance'], true);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['manager', 'finance'], true);
    }

    /**
     * The transfer screenshot goes to the staff member in charge of the booking, so they can forward it to the KOC.
     */
    public function viewProof(User $user, Payment $record): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return in_array($user->role, ['manager', 'finance'], true)
            || ($user->role === 'staff' && $record->booking?->owner_id === $user->id);
    }

    /**
     * Screenshots can be added to a recorded payment (one paid before this feature, or a missing page), never removed.
     */
    public function attachProof(User $user, Payment $record): bool
    {
        return in_array($user->role, ['manager', 'finance'], true)
            && count($record->proofImages()) < Payment::MAX_PROOF_IMAGES;
    }

    /**
     * Accounting and the manager correct a recorded payment (amount, date, code, note, screenshots); the audit log keeps
     * every version.
     */
    public function update(User $user, Payment $record): bool
    {
        return in_array($user->role, ['manager', 'finance'], true);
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
