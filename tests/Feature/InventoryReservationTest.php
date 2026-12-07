<?php

namespace Tests\Feature;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\InventoryReservation;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Inventory\Models\InventoryTransaction;
use App\Domain\Inventory\Services\InventoryManagementService;
use App\Domain\Inventory\Services\InventoryReservationService;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\OrderItem;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\InventoryReservationStatus;
use App\Domain\Shared\Enums\InventoryTransactionType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class InventoryReservationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reserves_stock_for_an_order_without_changing_on_hand_stock(): void
    {
        [$order, $variant] = $this->makeOrderWithVariant();

        InventoryStock::query()->create([
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        app(InventoryReservationService::class)
            ->reserveForOrder($order);

        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 2,
        ]);

        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'status' => InventoryReservationStatus::Active->value,
        ]);

        $reservation = InventoryReservation::query()
            ->where('order_id', $order->id)
            ->firstOrFail();

        $this->assertEquals(
            config('bakery.inventory.reservation_minutes') * 60,
            $order->created_at
                ->diffInSeconds($reservation->expires_at)
        );
    }

    public function test_it_consumes_an_active_reservation_and_records_the_commit(): void
    {
        [$order, $variant] = $this->makeOrderWithVariant();

        $this->createStock($variant);

        $service = app(InventoryReservationService::class);

        $service->reserveForOrder($order);
        $service->consumeForOrder($order);

        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 3,
            'reserved_quantity' => 0,
        ]);

        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $order->id,
            'status' => InventoryReservationStatus::Consumed->value,
        ]);

        $this->assertDatabaseHas('inventory_transactions', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'type' => InventoryTransactionType::OrderCommitted->value,
            'quantity_delta' => -2,
            'balance_after' => 3,
        ]);

        $this->assertNotNull(
            InventoryReservation::query()
                ->firstOrFail()
                ->consumed_at
        );
    }

    public function test_it_releases_an_active_reservation_and_records_the_release(): void
    {
        [$order, $variant] = $this->makeOrderWithVariant();

        $this->createStock($variant);

        $service = app(InventoryReservationService::class);

        $service->reserveForOrder($order);

        $service->releaseForOrder(
            $order,
            'Customer cancelled checkout.'
        );

        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $order->id,
            'status' => InventoryReservationStatus::Released->value,
        ]);

        $this->assertDatabaseHas('inventory_transactions', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'type' => InventoryTransactionType::ReservationReleased->value,
            'quantity_delta' => 0,
            'balance_after' => 5,
            'reason' => 'Customer cancelled checkout.',
        ]);
    }

    public function test_it_expires_due_reservations_and_releases_their_stock(): void
    {
        [$order, $variant] = $this->makeOrderWithVariant();

        $this->createStock($variant);

        $service = app(InventoryReservationService::class);

        $service->reserveForOrder($order);

        $reservation = InventoryReservation::query()
            ->where('order_id', $order->id)
            ->firstOrFail();

        $reservation->update([
            'expires_at' => now()->subMinute(),
        ]);

        $expired = $service->expireDueReservations();

        $this->assertSame(1, $expired);

        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $order->id,
            'status' => InventoryReservationStatus::Expired->value,
        ]);

        $this->assertDatabaseHas('inventory_transactions', [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'type' => InventoryTransactionType::ReservationExpired->value,
            'quantity_delta' => 0,
            'balance_after' => 5,
        ]);
    }

    public function test_repeated_lifecycle_calls_do_not_duplicate_stock_effects_or_ledger_entries(): void
    {
        [$order, $variant] = $this->makeOrderWithVariant();

        $this->createStock($variant);

        $service = app(InventoryReservationService::class);

        $service->reserveForOrder($order);

        $service->consumeForOrder($order);

        $service->consumeForOrder($order);

        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 3,
            'reserved_quantity' => 0,
        ]);

        $this->assertDatabaseCount(
            'inventory_transactions',
            1
        );
    }

    public function test_inventory_transaction_cannot_be_changed_after_creation(): void
    {
        [, $variant] = $this->makeOrderWithVariant();

        $transaction = InventoryTransaction::query()->create([
            'product_variant_id' => $variant->id,
            'type' => InventoryTransactionType::InitialStock,
            'quantity_delta' => 10,
            'balance_after' => 10,
        ]);

        $this->expectException(LogicException::class);

        $transaction->update([
            'reason' => 'Must not be allowed',
        ]);
    }

    public function test_stock_adjustment_cannot_reduce_on_hand_below_reserved_quantity(): void
    {
        [$order, $variant] = $this->makeOrderWithVariant();

        $this->createStock($variant);

        app(InventoryReservationService::class)
            ->reserveForOrder($order);

        $this->expectException(
            ValidationException::class
        );

        app(InventoryManagementService::class)
            ->adjust(
                $variant,
                -4,
                'Correction',
                User::factory()->create()
            );
    }

    private function makeOrderWithVariant(): array
    {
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
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 200000,
            'total_amount' => 200000,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone' => '08123456789',
            'payment_due_at' => now()->addMinutes(15),
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->name,
            'sku' => $variant->sku,
            'unit_price_amount' => 100000,
            'quantity' => 2,
            'line_total_amount' => 200000,
        ]);

        return [$order, $variant];
    }

    private function createStock(ProductVariant $variant): InventoryStock
    {
        return InventoryStock::query()->create([
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 0,
        ]);
    }
}
