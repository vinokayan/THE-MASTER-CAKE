<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentInstructionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'payment_id' => $this->resource['payment_id'],
            'provider' => $this->resource['provider'],
            'method' => $this->resource['method'],
            'display_name' => $this->resource['display_name'],
            'status' => $this->resource['status'],
            'amount' => $this->resource['amount'],
            'currency' => $this->resource['currency'],
            'order_reference' => $this->resource['order_reference'],
            'payment_due_at' => $this->resource['payment_due_at']->toISOString(),
            'proof_required' => $this->resource['proof_required'],
            'rejection_reason' => $this->resource['rejection_reason'],
            'destination' => $this->resource['destination'],
            'instructions' => $this->resource['instructions'],
            'actions' => $this->resource['actions'],
        ];
    }
}
