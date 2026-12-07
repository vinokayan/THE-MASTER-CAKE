<?php

namespace App\Domain\Order\Models;

use App\Domain\Delivery\Models\Delivery;
use App\Domain\Inventory\Models\InventoryReservation;
use App\Domain\Payment\Models\Payment;
use App\Domain\Production\Models\ProductionOrder;
use App\Domain\Promotion\Models\Promotion;
use App\Domain\Promotion\Models\PromotionUsage;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $fillable = [
        'user_id', 'promotion_id', 'order_number', 'status', 'delivery_method', 'currency',
        'subtotal_amount', 'discount_amount', 'shipping_amount', 'total_amount', 'customer_name',
        'customer_email', 'customer_phone', 'address_snapshot', 'customer_note', 'payment_due_at',
        'paid_at', 'processing_at', 'ready_at', 'completed_at', 'cancelled_at', 'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'delivery_method' => DeliveryMethod::class,
            'address_snapshot' => 'array',
            'subtotal_amount' => 'integer',
            'discount_amount' => 'integer',
            'shipping_amount' => 'integer',
            'total_amount' => 'integer',
            'payment_due_at' => 'datetime',
            'paid_at' => 'datetime',
            'processing_at' => 'datetime',
            'ready_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function productionOrder(): HasOne
    {
        return $this->hasOne(ProductionOrder::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class);
    }

    public function promotionUsage(): HasOne
    {
        return $this->hasOne(PromotionUsage::class);
    }
}
