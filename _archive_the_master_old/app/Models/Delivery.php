<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    protected $fillable = [
        'order_id',
        'method',
        'status',
        'courier_name',
        'tracking_number',
        'pickup_code',
        'scheduled_for',
        'delivered_at',
        'receiver_name',
        'address_snapshot',
        'notes',
    ];

    protected $casts = [
        'scheduled_for' => 'datetime',
        'delivered_at' => 'datetime',
        'address_snapshot' => 'array',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
