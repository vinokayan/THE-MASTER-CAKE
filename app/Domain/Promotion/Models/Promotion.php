<?php

namespace App\Domain\Promotion\Models;

use App\Domain\Order\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promotion extends Model
{
    protected $fillable = [
        'code', 'name', 'discount_type', 'discount_value', 'minimum_order_amount', 'maximum_discount_amount',
        'usage_limit', 'per_customer_limit', 'starts_at', 'ends_at', 'rules', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'integer',
            'minimum_order_amount' => 'integer',
            'maximum_discount_amount' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'rules' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function usages(): HasMany
    {
        return $this->hasMany(PromotionUsage::class);
    }
}
