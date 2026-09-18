<?php

namespace Tests\Feature;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Cart\Models\CartItemAddon;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAddon;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customer\Models\CustomerAddress;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Order\Models\Order;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\InventoryReservationStatus;
use App\Domain\Shared\Enums\OrderStatus;
use App\Models\User;
use Database\Seeders\RoleAndAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerOrderApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payment.manual_bank_transfer.enabled' => true,

            'payment.manual_bank_transfer.bank_name' => 'BCA',

            'payment.manual_bank_transfer.account_number' => '1234567890',

            'payment.manual_bank_transfer.account_name' => 'THE MASTER BAKERY',
        ]);

        $this->seed(RoleAndAdminSeeder::class);
    }

    public function test_checkout_persists_the_order_payment_delivery_and_inventory_reservation(): void
    {
        $customer = $this->makeCustomer();
        [$cart, $variant] = $this->makeCartFor($customer);

        $response = $this->checkout($customer);
        $orderId = $response->json('data.id');
        $orderItemId = Order::query()->findOrFail($orderId)->items()->firstOrFail()->id;

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'user_id' => $customer->id,
            'status' => OrderStatus::PendingPayment->value,
            'subtotal_amount' => 330000,
            'total_amount' => 330000,
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $orderId,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'line_total_amount' => 300000,
        ]);
        $this->assertDatabaseHas('order_item_addons', [
            'order_item_id' => $orderItemId,
            'quantity' => 1,
            'line_total_amount' => 30000,
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $orderId,
            'status' => 'PENDING',
            'amount' => 330000,
        ]);
        $this->assertDatabaseHas('deliveries', [
            'order_id' => $orderId,
            'method' => DeliveryMethod::Pickup->value,
            'status' => 'PENDING',
        ]);
        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $orderId,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
            'status' => InventoryReservationStatus::Active->value,
        ]);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 10,
            'reserved_quantity' => 2,
        ]);
        $this->assertDatabaseMissing('cart_items', ['cart_id' => $cart->id]);
    }

    public function test_a_cart_can_only_be_checked_out_once(): void
    {
        $customer = $this->makeCustomer();
        [, $variant] = $this->makeCartFor($customer);

        $this->checkout($customer)->assertCreated();
        $this->checkout($customer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cart');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('inventory_reservations', 1);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 10,
            'reserved_quantity' => 2,
        ]);
    }

    public function test_cart_pricing_total_equals_the_authoritative_order_total(): void
    {
        $customer = $this->makeCustomer();
        $this->makeCartFor($customer);

        $cartResponse = $this->withToken($this->tokenFor($customer))->getJson('/api/v1/cart')->assertOk();
        $orderResponse = $this->checkout($customer)->assertCreated();

        $this->assertSame(330000, $cartResponse->json('data.total_amount'));
        $this->assertSame($cartResponse->json('data.currency'), $orderResponse->json('data.currency'));
        $this->assertSame($cartResponse->json('data.subtotal_amount'), $orderResponse->json('data.subtotal_amount'));
        $this->assertSame($cartResponse->json('data.total_amount'), $orderResponse->json('data.total_amount'));
    }

    public function test_checkout_ignores_client_supplied_prices_and_totals(): void
    {
        $customer = $this->makeCustomer();
        $this->makeCartFor($customer);

        $response = $this->withToken($this->tokenFor($customer))->postJson('/api/v1/orders', [
            'delivery_method' => DeliveryMethod::Pickup->value,
            'currency' => 'USD',
            'subtotal_amount' => 1,
            'discount_amount' => 330000,
            'shipping_amount' => 0,
            'total_amount' => 1,
            'items' => [[
                'unit_price_amount' => 1,
                'line_total_amount' => 1,
            ]],
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.currency', 'IDR')
            ->assertJsonPath('data.subtotal_amount', 330000)
            ->assertJsonPath('data.discount_amount', 0)
            ->assertJsonPath('data.shipping_amount', 0)
            ->assertJsonPath('data.total_amount', 330000)
            ->assertJsonPath('data.items.0.unit_price_amount', 150000)
            ->assertJsonPath('data.items.0.line_total_amount', 300000);
    }

    public function test_checkout_uses_the_configured_reservation_duration(): void
    {
        config(['bakery.inventory.reservation_minutes' => 15]);
        $customer = $this->makeCustomer();
        $this->makeCartFor($customer);

        $response = $this->checkout($customer)->assertCreated();
        $order = Order::query()->findOrFail($response->json('data.id'));
        $reservation = $order->reservations()->firstOrFail();

        $this->assertEquals(15 * 60, $order->created_at->diffInSeconds($reservation->expires_at));
    }

    public function test_checkout_rejects_a_product_that_was_deactivated_after_cart_addition(): void
    {
        $customer = $this->makeCustomer();
        [$cart] = $this->makeCartFor($customer);
        $item = $cart->items()->firstOrFail();
        $item->product()->update(['status' => 'ARCHIVED']);

        $this->checkout($customer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cart');
    }

    public function test_checkout_rejects_a_variant_that_was_deactivated_after_cart_addition(): void
    {
        $customer = $this->makeCustomer();
        [$cart] = $this->makeCartFor($customer);
        $cart->items()->firstOrFail()->variant()->update(['is_active' => false]);

        $this->checkout($customer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cart');
    }

    public function test_checkout_rejects_an_addon_that_was_deactivated_after_cart_addition(): void
    {
        $customer = $this->makeCustomer();
        [$cart] = $this->makeCartFor($customer);
        $cart->items()->firstOrFail()->addons()->firstOrFail()->addon()->update(['is_active' => false]);

        $this->checkout($customer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cart');
    }

    public function test_checkout_uses_current_server_prices_after_cart_addition(): void
    {
        $customer = $this->makeCustomer();
        [$cart, $variant] = $this->makeCartFor($customer);
        $addon = $cart->items()->firstOrFail()->addons()->firstOrFail()->addon;
        $variant->update(['price_amount' => 160000]);
        $addon->update(['price_amount' => 20000]);

        $this->checkout($customer)
            ->assertCreated()
            ->assertJsonPath('data.subtotal_amount', 360000)
            ->assertJsonPath('data.total_amount', 360000)
            ->assertJsonPath('data.items.0.unit_price_amount', 160000)
            ->assertJsonPath('data.items.0.line_total_amount', 320000)
            ->assertJsonPath('data.items.0.addons.0.unit_price_amount', 20000)
            ->assertJsonPath('data.items.0.addons.0.line_total_amount', 40000);
    }

    public function test_checkout_rejects_insufficient_stock(): void
    {
        $customer = $this->makeCustomer();
        [$cart, $variant] = $this->makeCartFor($customer);
        $variant->stock()->update(['on_hand_quantity' => 1]);

        $this->checkout($customer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('cart_items', ['cart_id' => $cart->id]);
    }

    public function test_checkout_empties_the_customers_cart(): void
    {
        $customer = $this->makeCustomer();
        [$cart] = $this->makeCartFor($customer);

        $this->checkout($customer)->assertCreated();

        $this->withToken($this->tokenFor($customer))
            ->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.id', $cart->id)
            ->assertJsonPath('data.items', []);
    }

    public function test_a_customer_can_view_their_order_history(): void
    {
        $customer = $this->makeCustomer();
        $this->makeOrder($customer);
        $this->makeOrder($customer);

        $response = $this->withToken($this->tokenFor($customer))->getJson('/api/v1/orders');

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'order_number', 'status', 'items', 'payments', 'delivery'],
                ],
                'links',
                'meta',
            ]);
    }

    public function test_a_customer_can_view_their_order_detail_and_status(): void
    {
        $customer = $this->makeCustomer();
        $order = $this->makeOrder($customer);

        $this->withToken($this->tokenFor($customer))
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $order->id)
            ->assertJsonPath('data.order_number', $order->order_number);

        $this->withToken($this->tokenFor($customer))
            ->getJson("/api/v1/orders/{$order->id}/status")
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'order_number' => $order->order_number,
                    'status' => OrderStatus::PendingPayment->value,
                    'payment_due_at' => null,
                    'paid_at' => null,
                    'processing_at' => null,
                    'ready_at' => null,
                    'completed_at' => null,
                    'cancelled_at' => null,
                ],
            ]);
    }

    public function test_a_customer_cannot_view_another_customers_order(): void
    {
        $owner = $this->makeCustomer();
        $otherCustomer = $this->makeCustomer();
        $order = $this->makeOrder($owner);

        $this->withToken($this->tokenFor($otherCustomer))
            ->getJson("/api/v1/orders/{$order->id}")
            ->assertNotFound();

        $this->withToken($this->tokenFor($otherCustomer))
            ->getJson("/api/v1/orders/{$order->id}/status")
            ->assertNotFound();
    }

    public function test_a_customer_cannot_checkout_with_another_users_address(): void
    {
        $customer = $this->makeCustomer();
        $addressOwner = $this->makeCustomer();
        [$cart] = $this->makeCartFor($customer);
        $foreignAddress = CustomerAddress::query()->create([
            'user_id' => $addressOwner->id,
            'label' => 'Home',
            'recipient_name' => $addressOwner->name,
            'phone' => $addressOwner->phone,
            'address_line' => 'Jl. Pemilik Alamat No. 1',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
        ]);

        $foreignAddressResponse = $this->withToken($this->tokenFor($customer))
            ->postJson('/api/v1/orders', [
                'delivery_method' => DeliveryMethod::Delivery->value,
                'address_id' => $foreignAddress->id,
            ]);
        $missingAddressResponse = $this->withToken($this->tokenFor($customer))
            ->postJson('/api/v1/orders', [
                'delivery_method' => DeliveryMethod::Delivery->value,
                'address_id' => 999999,
            ]);

        $foreignAddressResponse->assertUnprocessable()->assertJsonValidationErrors('address_id');
        $missingAddressResponse->assertUnprocessable()->assertJsonValidationErrors('address_id');
        $this->assertSame(
            $missingAddressResponse->json('errors.address_id'),
            $foreignAddressResponse->json('errors.address_id'),
        );
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('cart_items', ['cart_id' => $cart->id]);
    }

    public function test_address_changes_after_checkout_do_not_change_order_or_delivery_snapshots(): void
    {
        $customer = $this->makeCustomer();
        $this->makeCartFor($customer);
        $address = CustomerAddress::query()->create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'recipient_name' => $customer->name,
            'phone' => $customer->phone,
            'address_line' => 'Jl. Snapshot No. 1',
            'district' => 'Menteng',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'postal_code' => '10310',
            'is_default' => true,
        ]);

        $response = $this->withToken($this->tokenFor($customer))->postJson('/api/v1/orders', [
            'delivery_method' => DeliveryMethod::Delivery->value,
            'address_id' => $address->id,
        ])->assertCreated();

        $order = Order::query()->findOrFail($response->json('data.id'));
        $orderSnapshot = $order->address_snapshot;
        $deliverySnapshot = $order->delivery()->firstOrFail()->address_snapshot;

        $this->withToken($this->tokenFor($customer))
            ->patchJson("/api/v1/addresses/{$address->id}", ['address_line' => 'Jl. Changed No. 99'])
            ->assertOk();
        $this->withToken($this->tokenFor($customer))
            ->deleteJson("/api/v1/addresses/{$address->id}")
            ->assertNoContent();

        $this->assertSame($orderSnapshot, $order->refresh()->address_snapshot);
        $this->assertSame($deliverySnapshot, $order->delivery()->firstOrFail()->address_snapshot);
    }

    /** @return array{Cart, ProductVariant} */
    private function makeCartFor(User $customer): array
    {
        $category = Category::query()->create([
            'name' => 'Cakes '.uniqid(),
            'slug' => 'cakes-'.uniqid(),
            'is_active' => true,
        ]);
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Chocolate Cake',
            'slug' => 'chocolate-cake-'.uniqid(),
            'status' => 'ACTIVE',
            'published_at' => now(),
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '20 cm',
            'sku' => 'CC-'.uniqid(),
            'price_amount' => 150000,
            'is_default' => true,
            'is_active' => true,
        ]);
        $addon = ProductAddon::query()->create([
            'product_id' => $product->id,
            'name' => 'Birthday Plaque',
            'price_amount' => 15000,
            'max_quantity' => 1,
            'is_active' => true,
        ]);
        InventoryStock::query()->create([
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 10,
            'reserved_quantity' => 0,
        ]);
        $cart = Cart::query()->create(['user_id' => $customer->id]);
        $item = CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);
        CartItemAddon::query()->create([
            'cart_item_id' => $item->id,
            'product_addon_id' => $addon->id,
            'quantity' => 1,
        ]);

        return [$cart, $variant];
    }

    private function makeCustomer(): User
    {
        $customer = User::factory()->create(['phone' => '08123456789']);
        $customer->assignRole('customer');

        return $customer;
    }

    private function makeOrder(User $customer): Order
    {
        return Order::query()->create([
            'user_id' => $customer->id,
            'order_number' => 'TMB-'.uniqid(),
            'status' => OrderStatus::PendingPayment,
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 100000,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100000,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
        ]);
    }

    private function checkout(User $customer)
    {
        return $this->withToken($this->tokenFor($customer))->postJson('/api/v1/orders', [
            'delivery_method' => DeliveryMethod::Pickup->value,
            'customer_note' => 'Please prepare carefully.',
        ]);
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('feature-test')->plainTextToken;
    }
}
