<?php

namespace Tests\Feature;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAddon;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\InventoryStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_categories_can_be_accessed(): void
    {
        Category::query()->create([
            'name' => 'Bread',
            'slug' => 'bread',
            'sort_order' => 2,
            'is_active' => true,
        ]);
        Category::query()->create([
            'name' => 'Cakes',
            'slug' => 'cakes',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        Category::query()->create([
            'name' => 'Archived',
            'slug' => 'archived',
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/categories');

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'cakes')
            ->assertJsonPath('data.1.slug', 'bread')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'slug', 'description', 'sort_order', 'is_active'],
                ],
            ]);
    }

    public function test_active_products_can_be_listed_with_pagination(): void
    {
        $category = $this->makeCategory();
        $product = $this->makeProduct($category, [
            'name' => 'Chocolate Cake',
            'slug' => 'chocolate-cake',
            'is_featured' => true,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '20 cm',
            'sku' => 'CC-20',
            'price_amount' => 150000,
            'is_default' => true,
            'is_active' => true,
        ]);
        $this->makeProduct($category, [
            'name' => 'Draft Cake',
            'slug' => 'draft-cake',
            'status' => 'DRAFT',
        ]);

        $response = $this->getJson('/api/v1/products?per_page=1');

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.category.id', $category->id)
            ->assertJsonPath('data.0.variants.0.sku', 'CC-20')
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'slug', 'category', 'images', 'variants', 'addons'],
                ],
                'links',
                'meta',
            ]);
    }

    public function test_an_active_product_detail_can_be_accessed_by_slug(): void
    {
        $category = $this->makeCategory();
        $product = $this->makeProduct($category, [
            'name' => 'Red Velvet Cake',
            'slug' => 'red-velvet-cake',
        ]);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'products/red-velvet.jpg',
            'alt_text' => 'Red Velvet Cake',
            'is_primary' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '20 cm',
            'sku' => 'RV-20',
            'price_amount' => 175000,
            'is_default' => true,
            'is_active' => true,
        ]);
        InventoryStock::query()->create([
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 10,
            'reserved_quantity' => 2,
        ]);
        ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => 'Inactive Size',
            'sku' => 'RV-INACTIVE',
            'price_amount' => 200000,
            'is_active' => false,
        ]);
        ProductAddon::query()->create([
            'product_id' => $product->id,
            'name' => 'Happy Birthday Plaque',
            'price_amount' => 15000,
            'max_quantity' => 1,
            'is_active' => true,
        ]);
        ProductAddon::query()->create([
            'product_id' => $product->id,
            'name' => 'Inactive Addon',
            'price_amount' => 5000,
            'max_quantity' => 1,
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/products/red-velvet-cake');

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.category.slug', $category->slug)
            ->assertJsonPath('data.images.0.path', 'products/red-velvet.jpg')
            ->assertJsonPath('data.images.0.url', 'http://localhost/storage/products/red-velvet.jpg')
            ->assertJsonPath('data.primary_image.id', $product->images()->firstOrFail()->id)
            ->assertJsonPath('data.variants.0.sku', 'RV-20')
            ->assertJsonPath('data.variants.0.stock.available_quantity', 8)
            ->assertJsonCount(1, 'data.variants')
            ->assertJsonPath('data.addons.0.name', 'Happy Birthday Plaque')
            ->assertJsonCount(1, 'data.addons');
    }

    public function test_products_can_be_filtered_by_search_category_featured_and_per_page(): void
    {
        $cakes = $this->makeCategory(['name' => 'Cakes', 'slug' => 'cakes']);
        $bread = $this->makeCategory(['name' => 'Bread', 'slug' => 'bread']);
        $matchingProduct = $this->makeProduct($cakes, [
            'name' => 'Chocolate Cake',
            'slug' => 'chocolate-cake',
            'description' => 'Rich chocolate cake',
            'is_featured' => true,
        ]);
        $this->makeProduct($cakes, [
            'name' => 'Vanilla Cake',
            'slug' => 'vanilla-cake',
            'is_featured' => false,
        ]);
        $this->makeProduct($bread, [
            'name' => 'Chocolate Bread',
            'slug' => 'chocolate-bread',
            'is_featured' => true,
        ]);

        $response = $this->getJson("/api/v1/products?search=Chocolate&category_id={$cakes->id}&featured=1&per_page=1");

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingProduct->id)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 1);
    }

    public function test_products_reject_excessive_page_size(): void
    {
        $this->getJson('/api/v1/products?per_page=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_images_are_returned_by_sort_order(): void
    {
        $category = $this->makeCategory();
        $product = $this->makeProduct($category);
        $imageA = ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'products/image-a.jpg',
            'sort_order' => 2,
        ]);
        $imageB = ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'products/image-b.jpg',
            'sort_order' => 1,
        ]);

        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.images.0.id', $imageB->id)
            ->assertJsonPath('data.images.1.id', $imageA->id);
    }
    public function test_private_and_unknown_image_disks_do_not_expose_urls(): void
    {
        $category = $this->makeCategory();
        $product = $this->makeProduct($category);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'disk' => 'private',
            'path' => 'payment-proofs/private.jpg',
            'sort_order' => 1,
            'is_primary' => true,
        ]);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'disk' => 'unknown-media-disk',
            'path' => 'products/unknown.jpg',
            'sort_order' => 2,
        ]);

        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.images.0.disk', 'private')
            ->assertJsonPath('data.images.0.url', null)
            ->assertJsonPath('data.images.1.disk', 'unknown-media-disk')
            ->assertJsonPath('data.images.1.url', null)
            ->assertJsonPath('data.primary_image.url', null);
    }

    public function test_product_without_images_has_a_null_primary_image(): void
    {
        $category = $this->makeCategory();
        $product = $this->makeProduct($category);

        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertOk()
            ->assertJsonCount(0, 'data.images')
            ->assertJsonPath('data.primary_image', null);
    }

    public function test_primary_image_is_selected_from_the_loaded_image_collection(): void
    {
        $category = $this->makeCategory();
        $product = $this->makeProduct($category);
        $fallbackImage = ProductImage::query()->create([
            'product_id' => $product->id,
            'disk' => 'public',
            'path' => 'products/fallback.jpg',
            'sort_order' => 1,
            'is_primary' => false,
        ]);
        $primaryImage = ProductImage::query()->create([
            'product_id' => $product->id,
            'disk' => 'public',
            'path' => 'products/primary.jpg',
            'sort_order' => 2,
            'is_primary' => true,
        ]);

        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.images.0.id', $fallbackImage->id)
            ->assertJsonPath('data.primary_image.id', $primaryImage->id)
            ->assertJsonPath('data.primary_image.url', 'http://localhost/storage/products/primary.jpg');
    }

    private function makeCategory(array $attributes = []): Category
    {
        return Category::query()->create([
            'name' => 'Pastries',
            'slug' => 'pastries-'.uniqid(),
            'sort_order' => 0,
            'is_active' => true,
            ...$attributes,
        ]);
    }

    private function makeProduct(Category $category, array $attributes = []): Product
    {
        return Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Sample Product',
            'slug' => 'sample-product-'.uniqid(),
            'status' => 'ACTIVE',
            'is_featured' => false,
            'published_at' => now(),
            ...$attributes,
        ]);
    }
}
