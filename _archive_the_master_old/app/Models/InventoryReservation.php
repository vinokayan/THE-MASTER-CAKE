<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryReservation extends Model
{
    protected $fillable = [
        'product_variant_id',
        'order_id',
        'quantity',
        'status',
        'expires_at',
        'released_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'released_at' => 'datetime',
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
}
