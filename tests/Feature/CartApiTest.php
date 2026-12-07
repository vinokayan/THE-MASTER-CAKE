<?php

namespace Tests\Feature;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Cart\Models\CartItemAddon;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAddon;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\InventoryStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_cart_has_zero_integer_pricing_totals(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.currency', 'IDR')
            ->assertJsonPath('data.subtotal_amount', 0)
            ->assertJsonPath('data.discount_amount', 0)
            ->assertJsonPath('data.shipping_amount', 0)
            ->assertJsonPath('data.total_amount', 0)
            ->assertJsonPath('data.items', []);
    }

    public function test_a_single_cart_item_has_server_calculated_pricing(): void
    {
        $user = User::factory()->create();
        [$product, $variant] = $this->makeCatalogProduct();
        $cart = Cart::query()->create(['user_id' => $user->id]);
        CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.subtotal_amount', 300000)
            ->assertJsonPath('data.total_amount', 300000)
            ->assertJsonPath('data.items.0.unit_price_amount', 150000)
            ->assertJsonPath('data.items.0.base_total_amount', 300000)
            ->assertJsonPath('data.items.0.addons_total_amount', 0)
            ->assertJsonPath('data.items.0.line_total_amount', 300000);
    }

    public function test_multiple_cart_items_are_included_in_the_total(): void
    {
        $user = User::factory()->create();
        [$firstProduct, $firstVariant] = $this->makeCatalogProduct();
        [$secondProduct, $secondVariant] = $this->makeCatalogProduct();
        $secondVariant->update(['price_amount' => 50000]);
        $cart = Cart::query()->create(['user_id' => $user->id]);

        CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $firstProduct->id,
            'product_variant_id' => $firstVariant->id,
            'quantity' => 2,
        ]);
        CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $secondProduct->id,
            'product_variant_id' => $secondVariant->id,
            'quantity' => 3,
        ]);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.subtotal_amount', 450000)
            ->assertJsonPath('data.total_amount', 450000)
            ->assertJsonCount(2, 'data.items');
    }

    public function test_addon_totals_are_multiplied_by_addon_and_parent_item_quantities(): void
    {
        $user = User::factory()->create();
        [$product, $variant, $addon] = $this->makeCatalogProduct();
        $addon->update(['max_quantity' => 2]);
        $cart = Cart::query()->create(['user_id' => $user->id]);
        $item = CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 3,
        ]);
        CartItemAddon::query()->create([
            'cart_item_id' => $item->id,
            'product_addon_id' => $addon->id,
            'quantity' => 2,
        ]);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.subtotal_amount', 540000)
            ->assertJsonPath('data.items.0.base_total_amount', 450000)
            ->assertJsonPath('data.items.0.addons_total_amount', 90000)
            ->assertJsonPath('data.items.0.line_total_amount', 540000)
            ->assertJsonPath('data.items.0.addons.0.unit_price_amount', 15000)
            ->assertJsonPath('data.items.0.addons.0.line_total_amount', 90000);
    }

    public function test_cart_pricing_uses_the_configured_currency(): void
    {
        config(['bakery.currency' => 'USD']);
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.currency', 'USD');
    }

    public function test_a_user_can_view_their_cart(): void
    {
        $user = User::factory()->create();
        [$product, $variant, $addon] = $this->makeCatalogProduct();
        $cart = Cart::query()->create(['user_id' => $user->id]);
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

        $response = $this->withToken($this->tokenFor($user))->getJson('/api/v1/cart');

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $cart->id)
            ->assertJsonPath('data.items.0.id', $item->id)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.product.id', $product->id)
            ->assertJsonPath('data.items.0.variant.id', $variant->id)
            ->assertJsonPath('data.items.0.addons.0.addon.id', $addon->id)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'items' => [[
                        'id', 'quantity', 'product', 'variant', 'addons',
                    ]],
                ],
            ]);
    }

    public function test_a_user_can_add_an_item_to_their_cart(): void
    {
        $user = User::factory()->create();
        [, $variant, $addon] = $this->makeCatalogProduct();

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/v1/cart/items', [
            'product_variant_id' => $variant->id,
            'quantity' => 3,
            'addons' => [[
                'product_addon_id' => $addon->id,
                'quantity' => 1,
            ]],
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.items.0.quantity', 3)
            ->assertJsonPath('data.items.0.variant.id', $variant->id)
            ->assertJsonPath('data.items.0.addons.0.addon.id', $addon->id);

        $cart = Cart::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $cart->id,
            'product_variant_id' => $variant->id,
            'quantity' => 3,
        ]);
        $this->assertDatabaseHas('cart_item_addons', [
            'product_addon_id' => $addon->id,
            'quantity' => 1,
        ]);
    }

    public function test_replacing_cart_item_addons_removes_omitted_addons(): void
    {
        $user = User::factory()->create();
        [$product, $variant, $addon] = $this->makeCatalogProduct();
        $cart = Cart::query()->create(['user_id' => $user->id]);
        $item = CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);
        CartItemAddon::query()->create([
            'cart_item_id' => $item->id,
            'product_addon_id' => $addon->id,
            'quantity' => 1,
        ]);

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/cart/items', [
                'product_variant_id' => $variant->id,
                'quantity' => 1,
                'addons' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.addons', []);

        $this->assertDatabaseMissing('cart_item_addons', ['cart_item_id' => $item->id]);
    }

    public function test_a_user_can_update_the_quantity_of_their_cart_item(): void
    {
        $user = User::factory()->create();
        [$product, $variant] = $this->makeCatalogProduct();
        $cart = Cart::query()->create(['user_id' => $user->id]);
        $item = CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);

        $response = $this->withToken($this->tokenFor($user))
            ->patchJson("/api/v1/cart/items/{$item->id}", ['quantity' => 4]);

        $response
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $item->id)
            ->assertJsonPath('data.items.0.quantity', 4);

        $this->assertDatabaseHas('cart_items', ['id' => $item->id, 'quantity' => 4]);
    }

    public function test_a_user_can_remove_an_item_from_their_cart(): void
    {
        $user = User::factory()->create();
        [$product, $variant] = $this->makeCatalogProduct();
        $cart = Cart::query()->create(['user_id' => $user->id]);
        $item = CartItem::query()->create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);

        $response = $this->withToken($this->tokenFor($user))
            ->deleteJson("/api/v1/cart/items/{$item->id}");

        $response
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->assertDatabaseMissing('cart_items', ['id' => $item->id]);
    }

    public function test_a_user_cannot_access_or_modify_another_users_cart_item(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        [$product, $variant] = $this->makeCatalogProduct();
        $ownerCart = Cart::query()->create(['user_id' => $owner->id]);
        $item = CartItem::query()->create([
            'cart_id' => $ownerCart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);

        $this->withToken($this->tokenFor($otherUser))
            ->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.items', []);

        $this->withToken($this->tokenFor($otherUser))
            ->patchJson("/api/v1/cart/items/{$item->id}", ['quantity' => 5])
            ->assertNotFound();

        $this->assertDatabaseHas('cart_items', ['id' => $item->id, 'quantity' => 2]);
    }

    /** @return array{Product, ProductVariant, ProductAddon} */
    private function makeCatalogProduct(): array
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

        return [$product, $variant, $addon];
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('feature-test')->plainTextToken;
    }
}
