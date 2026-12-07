<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'price_amount' => $this->price_amount,
            'weight_grams' => $this->weight_grams,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'stock' => $this->whenLoaded('stock', fn () => [
                'on_hand_quantity' => $this->stock->on_hand_quantity,
                'reserved_quantity' => $this->stock->reserved_quantity,
                'available_quantity' => $this->stock->availableQuantity(),
            ]),
        ];
    }
}
