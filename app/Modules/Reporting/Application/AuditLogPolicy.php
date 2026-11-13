<?php

namespace App\Modules\Reporting\Application;

use App\Models\User;
use App\Modules\Reporting\Infrastructure\Persistence\AuditLog;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['manager', 'finance'], true);
    }

    public function view(User $user, AuditLog $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AuditLog $record): bool
    {
        return false;
    }

    public function delete(User $user, AuditLog $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
