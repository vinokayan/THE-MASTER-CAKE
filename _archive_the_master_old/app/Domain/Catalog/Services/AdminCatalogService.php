<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class AdminCatalogService
{
    public function createProduct(array $attributes): Product
    {
        return Product::query()->create($attributes)->load(['category', 'images', 'variants', 'addons']);
    }

    public function updateProduct(Product $product, array $attributes): Product
    {
        $product->update($attributes);

        return $product->refresh()->load(['category', 'images', 'variants', 'addons']);
    }

    public function deleteProduct(Product $product): void
    {
        $product->update(['status' => 'ARCHIVED']);
        $product->delete();
    }

    public function createVariant(Product $product, array $attributes): ProductVariant
    {
        return DB::transaction(function () use ($product, $attributes): ProductVariant {
            if (($attributes['is_default'] ?? false) === true) {
                $product->variants()->update(['is_default' => false]);
            }

            return $product->variants()->create($attributes);
        });
    }
}
