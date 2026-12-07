<?php

namespace App\Policies;

use App\Domain\Catalog\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('catalog.manage');
    }

    public function view(User $user, Product $product): bool
    {
        return $user->can('catalog.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('catalog.manage');
    }

    public function update(User $user, Product $product): bool
    {
        return $user->can('catalog.manage');
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->can('catalog.manage');
    }
}
