<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'method' => $this->method,
            'status' => $this->status,
            'courier_name' => $this->courier_name,
            'tracking_number' => $this->tracking_number,
            'pickup_code' => $this->pickup_code,
            'scheduled_for' => $this->scheduled_for?->toISOString(),
            'delivered_at' => $this->delivered_at?->toISOString(),
            'receiver_name' => $this->receiver_name,
        ];
    }
}
