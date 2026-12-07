<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryStock extends Model
{
    protected $fillable = [
        'product_variant_id',
        'on_hand_quantity',
        'reserved_quantity',
        'reorder_point',
    ];

    public function productVariant()
    {
        return $this->belongsTo(
            ProductVariant::class
        );
    }

    public function reservations()
    {
        return $this->hasMany(
            InventoryReservation::class,
            'product_variant_id',
            'product_variant_id'
        );
    }

    public function transactions()
    {
        return $this->hasMany(
            InventoryTransaction::class,
            'product_variant_id',
            'product_variant_id'
        );
    }
}
