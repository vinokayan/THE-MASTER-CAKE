<?php

namespace App\Policies;

use App\Domain\Order\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('orders.view') || $user->hasRole('customer');
    }

    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id || $user->can('orders.view');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('customer') || $user->can('orders.manage');
    }

    public function updateStatus(User $user, Order $order): bool
    {
        return $user->can('orders.manage');
    }
}
