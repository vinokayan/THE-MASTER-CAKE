<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Cart\Models\CartItemAddon;
use App\Domain\Order\Models\OrderItemAddon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductAddon extends Model
{
    use SoftDeletes;

    protected $fillable = ['product_id', 'name', 'price_amount', 'max_quantity', 'is_active'];

    protected function casts(): array
    {
        return ['price_amount' => 'integer', 'is_active' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function cartItemAddons(): HasMany
    {
        return $this->hasMany(CartItemAddon::class);
    }

    public function orderItemAddons(): HasMany
    {
        return $this->hasMany(OrderItemAddon::class);
    }
}
