<?php

namespace App\Policies;

use App\Domain\Inventory\Models\InventoryStock;
use App\Models\User;

class InventoryStockPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('inventory.manage');
    }

    public function adjust(User $user, InventoryStock $stock): bool
    {
        return $user->can('inventory.manage');
    }
}
