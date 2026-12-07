<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quantity' => $this->quantity,
            'unit_price_amount' => $this->unit_price_amount,
            'base_total_amount' => $this->base_total_amount,
            'addons_total_amount' => $this->addons_total_amount,
            'line_total_amount' => $this->line_total_amount,
            'product' => new ProductResource($this->whenLoaded('product')),
            'variant' => new ProductVariantResource($this->whenLoaded('variant')),
            'addons' => CartItemAddonResource::collection($this->whenLoaded('addons')),
        ];
    }
}
