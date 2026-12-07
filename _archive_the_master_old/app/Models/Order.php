<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'promotion_id',
        'order_number',
        'status',
        'delivery_method',
        'currency',
        'subtotal_amount',
        'discount_amount',
        'shipping_amount',
        'total_amount',
        'customer_name',
        'customer_email',
        'customer_phone',
        'address_snapshot',
        'customer_note',
        'payment_due_at',
        'paid_at',
        'processing_at',
        'ready_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'address_snapshot' => 'array',
        'payment_due_at' => 'datetime',
        'paid_at' => 'datetime',
        'processing_at' => 'datetime',
        'ready_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    public function delivery()
    {
        return $this->hasOne(Delivery::class);
    }

    public function productionOrder()
    {
        return $this->hasOne(ProductionOrder::class);
    }
}
