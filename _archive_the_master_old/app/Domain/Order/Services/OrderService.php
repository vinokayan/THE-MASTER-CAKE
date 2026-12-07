<?php

namespace App\Domain\Order\Services;

use App\Domain\Cart\Models\Cart;
use App\Domain\Delivery\Models\Delivery;
use App\Domain\Inventory\Services\InventoryReservationService;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Models\Payment;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\OrderStatus;
use App\Domain\Shared\Enums\PaymentStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private readonly InventoryReservationService $inventoryReservations) {}

    public function createFromCart(User $user, array $attributes): Order
    {
        return DB::transaction(function () use ($user, $attributes): Order {
            $cart = Cart::query()->with(['items.product', 'items.variant', 'items.addons.addon'])->where('user_id', $user->id)->first();

            if ($cart === null || $cart->items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => ['Your cart is empty.']]);
            }

            $method = DeliveryMethod::from($attributes['delivery_method']);
            $address = null;

            if ($method === DeliveryMethod::Delivery) {
                $address = $user->addresses()->find($attributes['address_id'] ?? null);

                if ($address === null) {
                    throw ValidationException::withMessages(['address_id' => ['A valid address is required for delivery.']]);
                }
            }

            $subtotal = 0;
            foreach ($cart->items as $cartItem) {
                $subtotal += ($cartItem->variant->price_amount * $cartItem->quantity);
                foreach ($cartItem->addons as $addon) {
                    $subtotal += $addon->addon->price_amount * $addon->quantity * $cartItem->quantity;
                }
            }

            $order = Order::query()->create([
                'user_id' => $user->id,
                'order_number' => 'TMB-'.now()->format('YmdHis').'-'.Str::upper(Str::random(5)),
                'status' => OrderStatus::PendingPayment,
                'delivery_method' => $method,
                'currency' => config('bakery.currency', 'IDR'),
                'subtotal_amount' => $subtotal,
                'discount_amount' => 0,
                'shipping_amount' => 0,
                'total_amount' => $subtotal,
                'customer_name' => $user->name,
                'customer_email' => $user->email,
                'customer_phone' => $user->phone ?? '',
                'address_snapshot' => $address?->only(['label', 'recipient_name', 'phone', 'address_line', 'district', 'city', 'province', 'postal_code', 'latitude', 'longitude']),
                'customer_note' => $attributes['customer_note'] ?? null,
                'payment_due_at' => now()->addHours(24),
            ]);

            foreach ($cart->items as $cartItem) {
                $orderItem = $order->items()->create([
                    'product_id' => $cartItem->product_id,
                    'product_variant_id' => $cartItem->product_variant_id,
                    'product_name' => $cartItem->product->name,
                    'variant_name' => $cartItem->variant->name,
                    'sku' => $cartItem->variant->sku,
                    'unit_price_amount' => $cartItem->variant->price_amount,
                    'quantity' => $cartItem->quantity,
                    'line_total_amount' => $cartItem->variant->price_amount * $cartItem->quantity,
                    'product_snapshot' => ['name' => $cartItem->product->name, 'variant' => $cartItem->variant->name, 'sku' => $cartItem->variant->sku],
                ]);

                foreach ($cartItem->addons as $addon) {
                    $orderItem->addons()->create([
                        'product_addon_id' => $addon->product_addon_id,
                        'addon_name' => $addon->addon->name,
                        'unit_price_amount' => $addon->addon->price_amount,
                        'quantity' => $addon->quantity,
                        'line_total_amount' => $addon->addon->price_amount * $addon->quantity * $cartItem->quantity,
                    ]);
                }
            }

            Payment::query()->create([
                'order_id' => $order->id,
                'provider' => 'MANUAL',
                'method' => 'BANK_TRANSFER',
                'status' => PaymentStatus::Pending,
                'amount' => $order->total_amount,
                'currency' => $order->currency,
            ]);

            Delivery::query()->create([
                'order_id' => $order->id,
                'method' => $method,
                'status' => 'PENDING',
                'address_snapshot' => $order->address_snapshot,
            ]);

            $this->inventoryReservations->reserveForOrder($order->load('items'));
            $cart->items()->delete();

            return $order->load(['items.addons', 'payments', 'delivery']);
        });
    }
}
