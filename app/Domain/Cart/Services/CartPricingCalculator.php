<?php

namespace App\Domain\Cart\Services;

use App\Domain\Cart\Models\Cart;
use LogicException;

final class CartPricingCalculator
{
    /**
     * @return array{
     *     currency: string,
     *     subtotal_amount: int,
     *     discount_amount: int,
     *     shipping_amount: int,
     *     total_amount: int,
     *     items: list<array{
     *         cart_item_id: int,
     *         product_variant_id: int,
     *         unit_price_amount: int,
     *         quantity: int,
     *         base_total_amount: int,
     *         addons_total_amount: int,
     *         line_total_amount: int,
     *         addons: list<array{
     *             cart_item_addon_id: int,
     *             product_addon_id: int,
     *             unit_price_amount: int,
     *             quantity: int,
     *             line_total_amount: int
     *         }>
     *     }>
     * }
     */
    public function calculate(Cart $cart): array
    {
        $subtotal = 0;
        $itemSummaries = [];

        foreach ($cart->items as $cartItem) {
            if ($cartItem->variant === null) {
                throw new LogicException('A cart item must have an available product variant to be priced.');
            }

            $quantity = (int) $cartItem->quantity;
            $unitPrice = (int) $cartItem->variant->price_amount;
            $baseTotal = $unitPrice * $quantity;
            $addonsTotal = 0;
            $addonSummaries = [];

            foreach ($cartItem->addons as $cartItemAddon) {
                if ($cartItemAddon->addon === null) {
                    throw new LogicException('A cart item add-on must be available to be priced.');
                }

                $addonQuantity = (int) $cartItemAddon->quantity;
                $addonUnitPrice = (int) $cartItemAddon->addon->price_amount;
                $addonLineTotal = $addonUnitPrice * $addonQuantity * $quantity;
                $addonsTotal += $addonLineTotal;

                $addonSummaries[] = [
                    'cart_item_addon_id' => (int) $cartItemAddon->getKey(),
                    'product_addon_id' => (int) $cartItemAddon->product_addon_id,
                    'unit_price_amount' => $addonUnitPrice,
                    'quantity' => $addonQuantity,
                    'line_total_amount' => $addonLineTotal,
                ];
            }

            $lineTotal = $baseTotal + $addonsTotal;
            $subtotal += $lineTotal;

            $itemSummaries[] = [
                'cart_item_id' => (int) $cartItem->getKey(),
                'product_variant_id' => (int) $cartItem->product_variant_id,
                'unit_price_amount' => $unitPrice,
                'quantity' => $quantity,
                'base_total_amount' => $baseTotal,
                'addons_total_amount' => $addonsTotal,
                'line_total_amount' => $lineTotal,
                'addons' => $addonSummaries,
            ];
        }

        $discount = 0;
        $shipping = 0;

        return [
            'currency' => (string) config('bakery.currency', 'IDR'),
            'subtotal_amount' => $subtotal,
            'discount_amount' => $discount,
            'shipping_amount' => $shipping,
            'total_amount' => $subtotal - $discount + $shipping,
            'items' => $itemSummaries,
        ];
    }
}
