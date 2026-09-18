<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Inventory\Models\InventoryTransaction;
use App\Domain\Shared\Enums\InventoryTransactionType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryManagementService
{
    public function adjust(ProductVariant $variant, int $quantityDelta, string $reason, User $actor, string $type = 'ADJUSTMENT'): InventoryStock
    {
        if ($quantityDelta === 0) {
            throw ValidationException::withMessages(['quantity_delta' => ['The quantity delta cannot be zero.']]);
        }

        return DB::transaction(function () use ($variant, $quantityDelta, $reason, $actor, $type): InventoryStock {
            $stock = InventoryStock::query()->firstOrCreate(['product_variant_id' => $variant->id]);
            $stock = InventoryStock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $newBalance = $stock->on_hand_quantity + $quantityDelta;

            if ($newBalance < $stock->reserved_quantity) {
                throw ValidationException::withMessages([
                    'quantity_delta' => ['The adjustment would reduce stock below the reserved quantity.'],
                ]);
            }

            $stock->update(['on_hand_quantity' => $newBalance]);
            InventoryTransaction::query()->create([
                'product_variant_id' => $variant->id,
                'actor_id' => $actor->id,
                'type' => $type === 'RESTOCK' ? InventoryTransactionType::Restock : InventoryTransactionType::Adjustment,
                'quantity_delta' => $quantityDelta,
                'balance_after' => $newBalance,
                'reason' => $reason,
            ]);

            return $stock->refresh();
        });
    }
}
