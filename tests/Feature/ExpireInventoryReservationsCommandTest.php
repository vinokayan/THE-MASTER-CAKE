<?php

namespace Tests\Feature;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\InventoryReservation;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Inventory\Services\InventoryReservationService;
use App\Domain\Order\Models\Order;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\InventoryReservationStatus;
use App\Domain\Shared\Enums\InventoryTransactionType;
use App\Domain\Shared\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExpireInventoryReservationsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_processes_expired_reservations_in_batches_and_leaves_consumed_reservations_untouched(): void
    {
        [$firstExpiredOrder, $firstExpiredReservation] =
            $this->makeOrderWithReservation(
                now()->subMinutes(2)
            );

        [$secondExpiredOrder, $secondExpiredReservation] =
            $this->makeOrderWithReservation(
                now()->subMinute()
            );

        [$consumedOrder, $consumedReservation] =
            $this->makeOrderWithReservation(
                now()->addHour()
            );

        app(InventoryReservationService::class)
            ->consumeForOrder($consumedOrder);

        $consumedReservation->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->artisan(
            'inventory:expire-reservations',
            [
                '--batch' => 1,
            ]
        )
            ->expectsOutput(
                'Expired 2 inventory reservation(s).'
            )
            ->assertExitCode(0);

        $this->assertSame(
            InventoryReservationStatus::Expired,
            $firstExpiredReservation->refresh()->status
        );

        $this->assertSame(
            InventoryReservationStatus::Expired,
            $secondExpiredReservation->refresh()->status
        );

        $this->assertSame(
            InventoryReservationStatus::Consumed,
            $consumedReservation->refresh()->status
        );

        $this->assertDatabaseCount(
            'inventory_transactions',
            3
        );

        $this->assertDatabaseHas(
            'inventory_transactions',
            [
                'order_id' => $firstExpiredOrder->id,
                'type' => InventoryTransactionType::ReservationExpired->value,
            ]
        );

        $this->assertDatabaseHas(
            'inventory_transactions',
            [
                'order_id' => $secondExpiredOrder->id,
                'type' => InventoryTransactionType::ReservationExpired->value,
            ]
        );

        $this->assertDatabaseHas(
            'inventory_transactions',
            [
                'order_id' => $consumedOrder->id,
                'type' => InventoryTransactionType::OrderCommitted->value,
            ]
        );
    }

    public function test_repeated_expiry_commands_are_idempotent(): void
    {
        [$order, $reservation] =
            $this->makeOrderWithReservation(
                now()->subMinute()
            );

        $this->artisan(
            'inventory:expire-reservations'
        )
            ->expectsOutput(
                'Expired 1 inventory reservation(s).'
            )
            ->assertExitCode(0);

        $this->artisan(
            'inventory:expire-reservations'
        )
            ->expectsOutput(
                'Expired 0 inventory reservation(s).'
            )
            ->assertExitCode(0);

        $this->assertSame(
            InventoryReservationStatus::Expired,
            $reservation->refresh()->status
        );

        $this->assertDatabaseCount(
            'inventory_transactions',
            1
        );

        $this->assertDatabaseHas(
            'inventory_transactions',
            [
                'order_id' => $order->id,
                'type' => InventoryTransactionType::ReservationExpired->value,
            ]
        );
    }

    public function test_it_rejects_an_invalid_batch_size(): void
    {
        $this->artisan(
            'inventory:expire-reservations',
            [
                '--batch' => 0,
            ]
        )
            ->expectsOutput(
                'The --batch option must be greater than zero.'
            )
            ->assertExitCode(2);
    }

    /**
     * @return array{Order, InventoryReservation}
     */
    private function makeOrderWithReservation(
        Carbon $expiresAt
    ): array {

        $user = User::factory()->create();

        $product = Product::query()->create([
            'name' => 'Chocolate Cake',
            'slug' => 'chocolate-cake-'.uniqid(),
            'status' => 'ACTIVE',
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '20 cm',
            'sku' => 'CC-'.uniqid(),
            'price_amount' => 100000,
            'is_default' => true,
            'is_active' => true,
        ]);

        $order = Order::query()->create([
            'user_id' => $user->id,
            'order_number' => 'TMB-'.uniqid(),
            'status' => OrderStatus::PendingPayment,
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 100000,
            'total_amount' => 100000,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone' => '08123456789',

            // Payment deadline tetap terpisah
            'payment_due_at' => now()->addMinutes(15),
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->name,
            'sku' => $variant->sku,
            'unit_price_amount' => 100000,
            'quantity' => 1,
            'line_total_amount' => 100000,
        ]);

        InventoryStock::query()->create([
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        $service = app(
            InventoryReservationService::class
        );

        $service->reserveForOrder($order);

        $reservation = InventoryReservation::query()
            ->where(
                'order_id',
                $order->id
            )
            ->firstOrFail();

        /*
         * Override expiry inventory.
         * Tidak memakai payment_due_at.
         */
        $reservation->update([
            'expires_at' => $expiresAt,
        ]);

        return [
            $order,
            $reservation->refresh(),
        ];
    }
}
