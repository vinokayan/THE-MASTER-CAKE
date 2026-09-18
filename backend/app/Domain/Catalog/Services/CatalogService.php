<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class CatalogService
{
    public function categories(): Collection
    {
        return Category::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
    }

    public function products(array $filters): LengthAwarePaginator
    {
        return Product::query()
            ->with(['category', 'images', 'variants' => fn ($query) => $query->where('is_active', true), 'addons' => fn ($query) => $query->where('is_active', true)])
            ->where('status', 'ACTIVE')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%");
            }))
            ->when($filters['category_id'] ?? null, fn ($query, $categoryId) => $query->where('category_id', $categoryId))
            ->when(array_key_exists('featured', $filters), fn ($query) => $query->where('is_featured', (bool) $filters['featured']))
            ->latest('published_at')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();
    }

    public function productBySlug(string $slug): Product
    {
        return Product::query()
            ->with([
                'category',
                'images',
                'variants' => fn ($query) => $query->where('is_active', true)->with('stock'),
                'addons' => fn ($query) => $query->where('is_active', true),
            ])
            ->where('status', 'ACTIVE')
            ->where('slug', $slug)
            ->firstOrFail();
    }
}
