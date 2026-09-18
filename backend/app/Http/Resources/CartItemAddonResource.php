<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartItemAddonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quantity' => $this->quantity,
            'unit_price_amount' => $this->unit_price_amount,
            'line_total_amount' => $this->line_total_amount,
            'addon' => new ProductAddonResource($this->whenLoaded('addon')),
        ];
    }
}
