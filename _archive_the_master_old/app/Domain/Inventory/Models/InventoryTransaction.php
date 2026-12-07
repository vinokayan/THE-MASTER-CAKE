<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Order\Models\Order;
use App\Domain\Shared\Enums\InventoryTransactionType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

class InventoryTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['product_variant_id', 'order_id', 'actor_id', 'type', 'quantity_delta', 'balance_after', 'reference_type', 'reference_id', 'reason', 'metadata'];

    protected function casts(): array
    {
        return ['type' => InventoryTransactionType::class, 'metadata' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Inventory transactions are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Inventory transactions are immutable.');
        });
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
