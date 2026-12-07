<?php

namespace App\Domain\Order\Services;

use App\Domain\Cart\Models\Cart;
use App\Domain\Inventory\Models\InventoryStock;
use Illuminate\Validation\ValidationException;

class CheckoutValidationService
{
    public function validate(Cart $cart): void
    {
        if ($cart->items->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => ['Your cart is empty.'],
            ]);
        }

        foreach ($cart->items as $item) {
            if (
                $item->product === null ||
                $item->product->status !== 'ACTIVE'
            ) {
                throw ValidationException::withMessages([
                    'cart' => [
                        'A product in your cart is no longer available.',
                    ],
                ]);
            }

            if (
                $item->variant === null ||
                ! $item->variant->is_active ||
                $item->variant->product_id !== $item->product_id
            ) {
                throw ValidationException::withMessages([
                    'cart' => [
                        'A product variant in your cart is no longer available.',
                    ],
                ]);
            }

            foreach ($item->addons as $cartItemAddon) {
                $addon = $cartItemAddon->addon;

                if (
                    $addon === null ||
                    ! $addon->is_active ||
                    $addon->product_id !== $item->product_id ||
                    $cartItemAddon->quantity > $addon->max_quantity
                ) {
                    throw ValidationException::withMessages([
                        'cart' => [
                            'An add-on in your cart is no longer available.',
                        ],
                    ]);
                }
            }
        }


    }

    public function validateStockAvailability(Cart $cart): void
    {
        $quantities = [];

        foreach ($cart->items as $item) {
            $variantId = (int) $item->product_variant_id;

            $quantities[$variantId] =
                ($quantities[$variantId] ?? 0) + (int) $item->quantity;
        }

        ksort($quantities, SORT_NUMERIC);

        $stocks = InventoryStock::query()
            ->whereIn('product_variant_id', array_keys($quantities))
            ->orderBy('product_variant_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_variant_id');

        foreach ($quantities as $variantId => $quantity) {
            $stock = $stocks->get($variantId);

            if ($stock === null || $stock->availableQuantity() < $quantity) {
                throw ValidationException::withMessages([
                    'items' => [
                        "Insufficient stock for variant {$variantId}.",
                    ],
                ]);
            }
        }
    }
}