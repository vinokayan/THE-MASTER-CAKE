<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'reviewed_by',
        'provider',
        'method',
        'provider_reference',
        'status',
        'amount',
        'currency',
        'submitted_at',
        'verified_at',
        'rejection_reason',
        'gateway_payload',
    ];

    protected $casts = [
        'gateway_payload' => 'array',
        'submitted_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function proofs()
    {
        return $this->hasMany(PaymentProof::class);
    }
}
