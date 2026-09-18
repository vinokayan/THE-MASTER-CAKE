<?php

namespace App\Services;

use App\Models\InventoryStock;
use App\Models\InventoryReservation;
use App\Models\InventoryTransaction;
use Illuminate\Support\Facades\DB;
use Exception;

class InventoryService
{
    public function checkAvailability($productVariantId, $quantity)
    {
        $stock = InventoryStock::where(
            'product_variant_id',
            $productVariantId
        )->first();

        if (!$stock) {
            throw new Exception('Stock tidak ditemukan');
        }

        $available =
            $stock->on_hand_quantity -
            $stock->reserved_quantity;

        return $available >= $quantity;
    }


    public function reserve(
        $productVariantId,
        $orderId,
        $quantity
    )
    {
        return DB::transaction(function () use (
            $productVariantId,
            $orderId,
            $quantity
        ){

            $stock = InventoryStock::where(
                'product_variant_id',
                $productVariantId
            )
            ->lockForUpdate()
            ->first();


            if (!$stock) {
                throw new Exception(
                    'Stock tidak tersedia'
                );
            }


            $available =
                $stock->on_hand_quantity -
                $stock->reserved_quantity;


            if ($available < $quantity) {
                throw new Exception(
                    'Stock tidak mencukupi'
                );
            }


            $stock->increment(
                'reserved_quantity',
                $quantity
            );


            return InventoryReservation::create([
                'product_variant_id'=>$productVariantId,
                'order_id'=>$orderId,
                'quantity'=>$quantity,
                'status'=>'ACTIVE',
                'expires_at'=>now()->addMinutes(30),
            ]);

        });
    }
}