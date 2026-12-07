<?php

namespace App\Domain\Order\Services;

use App\Domain\Inventory\Services\InventoryReservationService;
use App\Domain\Order\Models\Order;
use App\Domain\Shared\Enums\OrderStatus;
use Illuminate\Support\Facades\DB;
use LogicException;

class OrderStatusTransitionService
{
    public function __construct(private readonly InventoryReservationService $inventoryReservations) {}

    /** @var array<string, list<OrderStatus>> */
    private const TRANSITIONS = [
        'PENDING_PAYMENT' => [OrderStatus::WaitingConfirmation, OrderStatus::Cancelled],
        'WAITING_CONFIRMATION' => [OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Cancelled],
        'PAID' => [OrderStatus::Processing],
        'PROCESSING' => [OrderStatus::Ready],
        'READY' => [OrderStatus::Completed],
        'COMPLETED' => [],
        'CANCELLED' => [],
    ];

    public function transition(Order $order, OrderStatus $targetStatus, ?string $cancellationReason = null): Order
    {
        return DB::transaction(function () use ($order, $targetStatus, $cancellationReason): Order {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->getKey());
            $currentStatus = $lockedOrder->status;

            if ($currentStatus === OrderStatus::Cancelled && $targetStatus === OrderStatus::Cancelled) {
                return $lockedOrder->refresh();
            }

            if (! in_array($targetStatus, self::TRANSITIONS[$currentStatus->value], true)) {
                throw new LogicException("Order cannot transition from {$currentStatus->value} to {$targetStatus->value}.");
            }

            $attributes = ['status' => $targetStatus];

            match ($targetStatus) {
                OrderStatus::Paid => $attributes['paid_at'] = now(),
                OrderStatus::Processing => $attributes['processing_at'] = now(),
                OrderStatus::Ready => $attributes['ready_at'] = now(),
                OrderStatus::Completed => $attributes['completed_at'] = now(),
                OrderStatus::Cancelled => $attributes = [
                    ...$attributes,
                    'cancelled_at' => now(),
                    'cancellation_reason' => $cancellationReason,
                ],
                default => null,
            };

            if ($targetStatus === OrderStatus::Cancelled) {
                $this->inventoryReservations->releaseForOrder(
                    $lockedOrder,
                    $cancellationReason ?? 'Order cancelled before payment.'
                );
            }

            $lockedOrder->update($attributes);

            if ($targetStatus === OrderStatus::Paid) {
                $this->inventoryReservations->consumeForOrder($lockedOrder);
            }

            return $lockedOrder->refresh();
        });
    }
}
