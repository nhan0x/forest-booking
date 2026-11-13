<?php

namespace App\Modules\Catalog\Application;

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Persistence\Product;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['manager', 'finance'], true);
    }

    public function view(User $user, Product $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->role === 'manager';
    }

    public function update(User $user, Product $record): bool
    {
        return $user->role === 'manager';
    }

    /**
     * Products are hidden, never deleted, so old clips and reports keep their product.
     */
    public function delete(User $user, Product $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
