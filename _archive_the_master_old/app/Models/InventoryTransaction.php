<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryTransaction extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_variant_id',
        'order_id',
        'actor_id',
        'type',
        'quantity_delta',
        'balance_after',
        'reference_type',
        'reference_id',
        'reason',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function productVariant()
    {
        return $this->belongsTo(
            ProductVariant::class
        );
    }

    public function order()
    {
        return $this->belongsTo(
            Order::class
        );
    }

    public function actor()
    {
        return $this->belongsTo(
            User::class,
            'actor_id'
        );
    }
}
