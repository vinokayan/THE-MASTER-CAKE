<?php

namespace App\Domain\Cart\Services;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function getForUser(User $user): Cart
    {
        $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);

        return $cart->load(['items.product.category', 'items.variant.stock', 'items.addons.addon']);
    }

    public function addItem(User $user, array $attributes): Cart
    {
        return DB::transaction(function () use ($user, $attributes): Cart {
            $variant = ProductVariant::query()->with('product')->findOrFail($attributes['product_variant_id']);

            if (! $variant->is_active || $variant->product->status !== 'ACTIVE') {
                throw ValidationException::withMessages(['product_variant_id' => ['The selected product variant is unavailable.']]);
            }

            $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);
            $item = $cart->items()->updateOrCreate(
                ['product_variant_id' => $variant->id],
                ['product_id' => $variant->product_id, 'quantity' => $attributes['quantity']],
            );

            foreach ($attributes['addons'] ?? [] as $addon) {
                $productAddon = $variant->product->addons()->whereKey($addon['product_addon_id'])->where('is_active', true)->first();

                if ($productAddon === null || $addon['quantity'] > $productAddon->max_quantity) {
                    throw ValidationException::withMessages(['addons' => ['An add-on is invalid for this product or exceeds its limit.']]);
                }

                $item->addons()->updateOrCreate(
                    ['product_addon_id' => $productAddon->id],
                    ['quantity' => $addon['quantity']],
                );
            }

            return $this->getForUser($user);
        });
    }

    public function updateItem(User $user, CartItem $item, int $quantity): Cart
    {
        $this->ensureOwnership($user, $item);
        $item->update(['quantity' => $quantity]);

        return $this->getForUser($user);
    }

    public function removeItem(User $user, CartItem $item): Cart
    {
        $this->ensureOwnership($user, $item);
        $item->delete();

        return $this->getForUser($user);
    }

    private function ensureOwnership(User $user, CartItem $item): void
    {
        abort_unless($item->cart()->where('user_id', $user->id)->exists(), 404);
    }
}
