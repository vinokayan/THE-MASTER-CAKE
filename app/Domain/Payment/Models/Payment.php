<?php

namespace App\Domain\Payment\Models;

use App\Domain\Order\Models\Order;
use App\Domain\Shared\Enums\PaymentStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Payment extends Model
{
    protected $fillable = [
        'order_id', 'reviewed_by', 'provider', 'method', 'provider_reference', 'status', 'amount',
        'currency', 'submitted_at', 'verified_at', 'rejection_reason', 'gateway_payload',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'gateway_payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Payment $payment): void {
            if ($payment->getRawOriginal('status') === PaymentStatus::Verified->value) {
                throw new LogicException('Verified payments are immutable.');
            }
        });

        static::deleting(function (Payment $payment): void {
            if ($payment->getRawOriginal('status') === PaymentStatus::Verified->value) {
                throw new LogicException('Verified payments cannot be deleted.');
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class);
    }
}
