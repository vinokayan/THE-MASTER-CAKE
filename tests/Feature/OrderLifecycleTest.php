<?php

namespace Tests\Feature;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Inventory\Services\InventoryReservationService;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Services\OrderStatusTransitionService;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\InventoryReservationStatus;
use App\Domain\Shared\Enums\InventoryTransactionType;
use App\Domain\Shared\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_allows_the_approved_order_lifecycle(): void
    {
        $order = $this->makeOrder();
        $service = app(OrderStatusTransitionService::class);

        foreach ([
            OrderStatus::WaitingConfirmation,
            OrderStatus::Paid,
            OrderStatus::Processing,
            OrderStatus::Ready,
            OrderStatus::Completed,
        ] as $targetStatus) {
            $order = $service->transition($order, $targetStatus);
            $this->assertSame($targetStatus, $order->status);
        }

        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->completed_at);
    }

    public function test_it_rejects_an_invalid_order_transition(): void
    {
        $this->expectException(LogicException::class);

        app(OrderStatusTransitionService::class)->transition($this->makeOrder(), OrderStatus::Completed);
    }

    public function test_cancelling_a_pending_payment_order_releases_active_inventory(): void
    {
        [$order, $variant] = $this->makeOrderWithReservation();

        $cancelledOrder = app(OrderStatusTransitionService::class)->transition(
            $order,
            OrderStatus::Cancelled,
            'Customer cancelled before payment.'
        );

        $this->assertSame(OrderStatus::Cancelled, $cancelledOrder->status);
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
            'reason' => 'Customer cancelled before payment.',
        ]);
    }

    public function test_cancelling_a_waiting_confirmation_order_releases_active_inventory(): void
    {
        [$order, $variant] = $this->makeOrderWithReservation();
        $service = app(OrderStatusTransitionService::class);

        $waitingOrder = $service->transition($order, OrderStatus::WaitingConfirmation);
        $cancelledOrder = $service->transition(
            $waitingOrder,
            OrderStatus::Cancelled,
            'Customer cancelled while payment was under review.'
        );

        $this->assertSame(OrderStatus::Cancelled, $cancelledOrder->status);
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
            'reason' => 'Customer cancelled while payment was under review.',
        ]);
    }

    public function test_a_paid_order_cannot_be_cancelled_without_a_refund_workflow(): void
    {
        [$order, $variant] = $this->makeOrderWithReservation();
        $service = app(OrderStatusTransitionService::class);

        $waitingOrder = $service->transition($order, OrderStatus::WaitingConfirmation);
        $paidOrder = $service->transition($waitingOrder, OrderStatus::Paid);

        try {
            $service->transition($paidOrder, OrderStatus::Cancelled);
            $this->fail('A paid order should not be cancellable through the standard lifecycle.');
        } catch (LogicException) {
            // Expected: paid orders require a dedicated refund and restock workflow.
        }

        $this->assertSame(OrderStatus::Paid, $paidOrder->refresh()->status);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 3,
            'reserved_quantity' => 0,
        ]);
        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $order->id,
            'status' => InventoryReservationStatus::Consumed->value,
        ]);
    }

    public function test_repeated_pending_payment_cancellation_does_not_duplicate_inventory_effects(): void
    {
        [$order, $variant] = $this->makeOrderWithReservation();
        $service = app(OrderStatusTransitionService::class);

        $service->transition($order, OrderStatus::Cancelled);
        $service->transition($order->refresh(), OrderStatus::Cancelled);

        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 0,
        ]);
        $this->assertDatabaseCount('inventory_transactions', 1);
    }

    private function makeOrder(): Order
    {
        $user = User::factory()->create();

        return Order::query()->create([
            'user_id' => $user->id,
            'order_number' => 'TMB-20260907-0001',
            'status' => OrderStatus::PendingPayment,
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 100000,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100000,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone' => '08123456789',
        ]);
    }

    /** @return array{Order, ProductVariant} */
    private function makeOrderWithReservation(): array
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
            'status' => OrderStatus::PendingPayment,
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 200000,
            'total_amount' => 200000,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone' => '08123456789',
            'payment_due_at' => now()->addHours(24),
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->name,
            'sku' => $variant->sku,
            'unit_price_amount' => 100000,
            'quantity' => 2,
            'line_total_amount' => 200000,
        ]);
        InventoryStock::query()->create([
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        app(InventoryReservationService::class)->reserveForOrder($order);

        return [$order, $variant];
    }
}
