<?php

namespace App\Policies;

use App\Domain\Cart\Models\Cart;
use App\Models\User;

class CartPolicy
{
    public function view(User $user, Cart $cart): bool
    {
        return $user->id === $cart->user_id;
    }

    public function update(User $user, Cart $cart): bool
    {
        return $this->view($user, $cart);
    }
}
