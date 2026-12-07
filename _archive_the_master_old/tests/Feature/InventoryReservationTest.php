<?php

namespace Tests\Feature;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Inventory\Models\InventoryTransaction;
use App\Domain\Inventory\Services\InventoryReservationService;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\OrderItem;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\InventoryReservationStatus;
use App\Domain\Shared\Enums\InventoryTransactionType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        app(InventoryReservationService::class)->reserveForOrder($order);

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
        $transaction->update(['reason' => 'Must not be allowed']);
    }

    /** @return array{Order, ProductVariant} */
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
}
