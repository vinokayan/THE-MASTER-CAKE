<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Models\InventoryReservation;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Order\Models\Order;
use App\Domain\Shared\Enums\InventoryReservationStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryReservationService
{
    public function reserveForOrder(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $order->loadMissing('items');

            foreach ($order->items as $item) {
                $stock = InventoryStock::query()
                    ->where('product_variant_id', $item->product_variant_id)
                    ->lockForUpdate()
                    ->first();

                if ($stock === null || $stock->availableQuantity() < $item->quantity) {
                    throw ValidationException::withMessages([
                        'items' => ["Insufficient stock for {$item->product_name}."],
                    ]);
                }

                $stock->increment('reserved_quantity', $item->quantity);

                InventoryReservation::query()->create([
                    'product_variant_id' => $item->product_variant_id,
                    'order_id' => $order->getKey(),
                    'quantity' => $item->quantity,
                    'status' => InventoryReservationStatus::Active,
                    'expires_at' => now()->addMinutes(config('bakery.inventory.reservation_minutes')),
                ]);
            }
        });
    }
}
