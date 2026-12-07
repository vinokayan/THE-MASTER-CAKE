<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductAddonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'price_amount' => $this->price_amount,
            'max_quantity' => $this->max_quantity,
            'is_active' => $this->is_active,
        ];
    }
}
