<?php

namespace App\Domain\Cart\Models;

use App\Domain\Catalog\Models\ProductAddon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItemAddon extends Model
{
    protected $fillable = ['cart_item_id', 'product_addon_id', 'quantity'];

    public function cartItem(): BelongsTo
    {
        return $this->belongsTo(CartItem::class);
    }

    public function addon(): BelongsTo
    {
        return $this->belongsTo(ProductAddon::class, 'product_addon_id');
    }
}
