<?php

namespace App\Domain\Order\Models;

use App\Domain\Catalog\Models\ProductAddon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItemAddon extends Model
{
    protected $fillable = ['order_item_id', 'product_addon_id', 'addon_name', 'unit_price_amount', 'quantity', 'line_total_amount'];

    protected function casts(): array
    {
        return ['unit_price_amount' => 'integer', 'line_total_amount' => 'integer'];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function addon(): BelongsTo
    {
        return $this->belongsTo(ProductAddon::class, 'product_addon_id');
    }
}
