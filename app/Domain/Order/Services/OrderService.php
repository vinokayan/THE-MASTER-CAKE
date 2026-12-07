<?php

namespace App\Domain\Order\Services;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Services\CartPricingCalculator;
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
use LogicException;

class OrderService
{
    public function __construct(
        private readonly InventoryReservationService $inventoryReservations,
        private readonly CartPricingCalculator $pricingCalculator,
        private readonly CheckoutValidationService $checkoutValidation,
    ) {}

    public function createFromCart(User $user, array $attributes): Order
    {
        return DB::transaction(function () use ($user, $attributes): Order {
            $cart = Cart::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($cart === null) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty.'],
                ]);
            }

            $cart->load([
                'items.product',
                'items.variant',
                'items.addons.addon',
            ]);

            $this->checkoutValidation->validate($cart);


            /*
             * Prevent order creation when payment provider
             * is unavailable.
             */
            $this->validatePaymentAvailability();

            $method = DeliveryMethod::from($attributes['delivery_method']);

            $address = null;

            if ($method === DeliveryMethod::Delivery) {
                $address = $user->addresses()
                    ->find($attributes['address_id'] ?? null);

                if ($address === null) {
                    throw ValidationException::withMessages([
                        'address_id' => [
                            'A valid address is required for delivery.',
                        ],
                    ]);
                }
            }

            $pricing = $this->pricingCalculator->calculate($cart);

            $this->checkoutValidation->validateStockAvailability($cart);

            $itemSummaries = collect($pricing['items'])
                ->keyBy('cart_item_id');

            $order = Order::query()->create([
                'user_id' => $user->id,
                'order_number' => 'TMB-'
                    .now()->format('YmdHis')
                    .'-'
                    .Str::upper(Str::random(5)),

                'status' => OrderStatus::PendingPayment,

                'delivery_method' => $method,

                'currency' => $pricing['currency'],

                'subtotal_amount' => $pricing['subtotal_amount'],

                'discount_amount' => $pricing['discount_amount'],

                'shipping_amount' => $pricing['shipping_amount'],

                'total_amount' => $pricing['total_amount'],

                'customer_name' => $user->name,

                'customer_email' => $user->email,

                'customer_phone' => $user->phone ?? '',

                'address_snapshot' => $address?->only([
                    'label',
                    'recipient_name',
                    'phone',
                    'address_line',
                    'district',
                    'city',
                    'province',
                    'postal_code',
                    'latitude',
                    'longitude',
                ]),

                'customer_note' => $attributes['customer_note'] ?? null,

                'payment_due_at' => now()
                    ->addMinutes($this->reservationMinutes()),
            ]);

            foreach ($cart->items as $cartItem) {

                $itemSummary = $itemSummaries->get(
                    (int) $cartItem->getKey()
                );

                if ($itemSummary === null) {
                    throw new LogicException(
                        'Cart pricing is missing an item summary.'
                    );
                }

                $orderItem = $order->items()->create([
                    'product_id' => $cartItem->product_id,

                    'product_variant_id' => $cartItem->product_variant_id,

                    'product_name' => $cartItem->product->name,

                    'variant_name' => $cartItem->variant->name,

                    'sku' => $cartItem->variant->sku,

                    'unit_price_amount' => $itemSummary['unit_price_amount'],

                    'quantity' => $cartItem->quantity,

                    'line_total_amount' => $itemSummary['base_total_amount'],

                    'product_snapshot' => [
                        'name' => $cartItem->product->name,
                        'variant' => $cartItem->variant->name,
                        'sku' => $cartItem->variant->sku,
                    ],
                ]);

                $addonSummaries = collect($itemSummary['addons'])
                    ->keyBy('cart_item_addon_id');

                foreach ($cartItem->addons as $addon) {

                    $addonSummary = $addonSummaries->get(
                        (int) $addon->getKey()
                    );

                    if ($addonSummary === null) {
                        throw new LogicException(
                            'Cart pricing is missing an add-on summary.'
                        );
                    }

                    $orderItem->addons()->create([
                        'product_addon_id' => $addon->product_addon_id,

                        'addon_name' => $addon->addon->name,

                        'unit_price_amount' => $addonSummary['unit_price_amount'],

                        'quantity' => $addon->quantity,

                        'line_total_amount' => $addonSummary['line_total_amount'],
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

            $this->inventoryReservations
                ->reserveForOrder(
                    $order->load('items')
                );

            $cart->items()->delete();

            return $order->load([
                'items.addons',
                'payments',
                'delivery',
            ]);
        });
    }

    private function validatePaymentAvailability(): void
    {
        $enabled = (bool) config(
            'payment.manual_bank_transfer.enabled',
            false
        );

        if (! $enabled) {
            throw ValidationException::withMessages([
                'payment' => [
                    'Payment method is currently unavailable.',
                ],
            ]);
        }
    }

    private function reservationMinutes(): int
    {
        return max(
            1,
            (int) config(
                'bakery.inventory.reservation_minutes',
                15
            )
        );
    }
}
