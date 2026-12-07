<?php

namespace App\Domain\Delivery\Models;

use App\Domain\Order\Models\Order;
use App\Domain\Shared\Enums\DeliveryMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    protected $fillable = [
        'order_id', 'method', 'status', 'courier_name', 'tracking_number', 'pickup_code',
        'scheduled_for', 'delivered_at', 'receiver_name', 'address_snapshot', 'notes',
    ];

    protected function casts(): array
    {
        return ['method' => DeliveryMethod::class, 'scheduled_for' => 'datetime', 'delivered_at' => 'datetime', 'address_snapshot' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
