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
    public function __construct(private readonly CartPricingCalculator $pricingCalculator) {}

    public function getForUser(User $user): Cart
    {
        $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);

        $cart->load(['items.product.category', 'items.variant.stock', 'items.addons.addon']);

        return $this->attachPricing($cart);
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

            $requestedAddonIds = collect($attributes['addons'] ?? [])
                ->pluck('product_addon_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($requestedAddonIds === []) {
                $item->addons()->delete();
            } else {
                $item->addons()->whereNotIn('product_addon_id', $requestedAddonIds)->delete();
            }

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

    private function attachPricing(Cart $cart): Cart
    {
        $pricing = $this->pricingCalculator->calculate($cart);
        $itemSummaries = collect($pricing['items'])->keyBy('cart_item_id');

        $cart->setAttribute('currency', $pricing['currency']);
        $cart->setAttribute('subtotal_amount', $pricing['subtotal_amount']);
        $cart->setAttribute('discount_amount', $pricing['discount_amount']);
        $cart->setAttribute('shipping_amount', $pricing['shipping_amount']);
        $cart->setAttribute('total_amount', $pricing['total_amount']);

        foreach ($cart->items as $cartItem) {
            $itemSummary = $itemSummaries->get((int) $cartItem->getKey());

            if ($itemSummary === null) {
                throw new \LogicException('Cart pricing is missing an item summary.');
            }

            $addonSummaries = collect($itemSummary['addons'])->keyBy('cart_item_addon_id');

            $cartItem->setAttribute('unit_price_amount', $itemSummary['unit_price_amount']);
            $cartItem->setAttribute('base_total_amount', $itemSummary['base_total_amount']);
            $cartItem->setAttribute('addons_total_amount', $itemSummary['addons_total_amount']);
            $cartItem->setAttribute('line_total_amount', $itemSummary['line_total_amount']);

            foreach ($cartItem->addons as $cartItemAddon) {
                $addonSummary = $addonSummaries->get((int) $cartItemAddon->getKey());

                if ($addonSummary === null) {
                    throw new \LogicException('Cart pricing is missing an add-on summary.');
                }

                $cartItemAddon->setAttribute('unit_price_amount', $addonSummary['unit_price_amount']);
                $cartItemAddon->setAttribute('line_total_amount', $addonSummary['line_total_amount']);
            }
        }

        return $cart;
    }
}
