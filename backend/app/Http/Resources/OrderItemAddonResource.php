<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemAddonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'addon_name' => $this->addon_name,
            'unit_price_amount' => $this->unit_price_amount,
            'quantity' => $this->quantity,
            'line_total_amount' => $this->line_total_amount,
        ];
    }
}
