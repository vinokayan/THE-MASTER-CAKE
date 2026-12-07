<?php

namespace App\Domain\Production\Models;

use App\Domain\Order\Models\Order;
use App\Domain\Shared\Enums\ProductionStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionOrder extends Model
{
    protected $fillable = ['order_id', 'assigned_to', 'status', 'priority', 'scheduled_for', 'started_at', 'ready_at', 'completed_at'];

    protected function casts(): array
    {
        return [
            'status' => ProductionStatus::class,
            'scheduled_for' => 'datetime',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
