<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryStock extends Model
{
    protected $fillable = ['product_variant_id', 'on_hand_quantity', 'reserved_quantity', 'reorder_point'];

    protected function casts(): array
    {
        return ['on_hand_quantity' => 'integer', 'reserved_quantity' => 'integer', 'reorder_point' => 'integer'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function availableQuantity(): int
    {
        return $this->on_hand_quantity - $this->reserved_quantity;
    }
}
