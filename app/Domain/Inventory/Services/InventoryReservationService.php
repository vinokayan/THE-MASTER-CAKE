<?php

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Models\InventoryReservation;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Inventory\Models\InventoryTransaction;
use App\Domain\Order\Models\Order;
use App\Domain\Shared\Enums\InventoryReservationStatus;
use App\Domain\Shared\Enums\InventoryTransactionType;
use App\Domain\Shared\Enums\OrderStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryReservationService
{
    public function reserveForOrder(Order $order): void
    {
        DB::transaction(function () use ($order): void {

            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->getKey());

            $lockedOrder->load('items');

            $quantities = $this->quantitiesByVariant($lockedOrder);

            if ($quantities === []) {
                return;
            }

            $existingReservations = InventoryReservation::query()
                ->where('order_id', $lockedOrder->getKey())
                ->whereIn(
                    'product_variant_id',
                    array_keys($quantities)
                )
                ->orderBy('product_variant_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($existingReservations->isNotEmpty()) {

                foreach ($quantities as $variantId => $quantity) {

                    $reservation = $existingReservations
                        ->firstWhere(
                            'product_variant_id',
                            $variantId
                        );

                    if (
                        $reservation === null ||
                        $reservation->quantity !== $quantity ||
                        $reservation->status !== InventoryReservationStatus::Active
                    ) {
                        throw new LogicException(
                            'The order already has an incompatible inventory reservation.'
                        );
                    }
                }

                return;
            }

            $stocks = $this->lockStocks(
                array_keys($quantities)
            );

            foreach ($quantities as $variantId => $quantity) {

                $stock = $stocks->get($variantId);

                if (
                    $stock === null ||
                    $stock->availableQuantity() < $quantity
                ) {
                    throw ValidationException::withMessages([
                        'items' => [
                            "Insufficient stock for variant {$variantId}.",
                        ],
                    ]);
                }

                $stock->update([
                    'reserved_quantity' => $stock->reserved_quantity + $quantity,
                ]);

                InventoryReservation::query()->create([

                    'product_variant_id' => $variantId,

                    'order_id' => $lockedOrder->getKey(),

                    'quantity' => $quantity,

                    'status' => InventoryReservationStatus::Active,

                    /*
                     * Inventory reservation memiliki deadline sendiri.
                     * Tidak menggunakan payment_due_at.
                     */
                    'expires_at' => now()->addMinutes(
                        $this->reservationMinutes()
                    ),

                ]);
            }
        });
    }

    public function consumeForOrder(Order $order): void
    {
        DB::transaction(function () use ($order): void {

            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->getKey());

            $reservations = $this->lockReservationsForOrder(
                $lockedOrder
            );

            if (
                $reservations->isEmpty() ||
                $reservations->every(
                    fn (InventoryReservation $reservation): bool => $reservation->status === InventoryReservationStatus::Consumed
                )
            ) {
                return;
            }

            if (
                $reservations->contains(
                    fn (InventoryReservation $reservation): bool => $reservation->status !== InventoryReservationStatus::Active
                )
            ) {
                throw new LogicException(
                    'The order has a reservation that cannot be consumed.'
                );
            }

            $now = now();

            $stocks = $this->lockStocks(
                $reservations
                    ->pluck('product_variant_id')
                    ->unique()
                    ->sort()
                    ->values()
                    ->all()
            );

            foreach ($reservations as $reservation) {

                if ($reservation->expires_at->lte($now)) {

                    throw ValidationException::withMessages([
                        'inventory' => [
                            'The inventory reservation has expired.',
                        ],
                    ]);
                }

                $stock = $stocks->get(
                    $reservation->product_variant_id
                );

                if (
                    $stock === null ||
                    $stock->reserved_quantity < $reservation->quantity ||
                    $stock->on_hand_quantity < $reservation->quantity
                ) {
                    throw new LogicException(
                        'Inventory stock is inconsistent with the reservation.'
                    );
                }

                $newOnHand =
                    $stock->on_hand_quantity -
                    $reservation->quantity;

                $newReserved =
                    $stock->reserved_quantity -
                    $reservation->quantity;

                $stock->update([
                    'on_hand_quantity' => $newOnHand,
                    'reserved_quantity' => $newReserved,
                ]);

                $reservation->update([
                    'status' => InventoryReservationStatus::Consumed,
                    'consumed_at' => $now,
                ]);

                InventoryTransaction::query()->create([

                    'product_variant_id' => $reservation->product_variant_id,

                    'order_id' => $lockedOrder->getKey(),

                    'type' => InventoryTransactionType::OrderCommitted,

                    'quantity_delta' => -$reservation->quantity,

                    'balance_after' => $newOnHand,

                    'reason' => 'Inventory reservation consumed.',

                    'metadata' => [
                        'reservation_id' => $reservation->getKey(),
                    ],

                ]);
            }
        });
    }

    public function releaseForOrder(
        Order $order,
        ?string $reason = null
    ): void {

        DB::transaction(function () use ($order, $reason): void {

            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->getKey());

            $reservations = $this->lockReservationsForOrder(
                $lockedOrder
            );

            if (
                $reservations->isEmpty() ||
                $reservations->every(
                    fn (InventoryReservation $reservation): bool => in_array(
                        $reservation->status,
                        [
                            InventoryReservationStatus::Released,
                            InventoryReservationStatus::Expired,
                        ],
                        true
                    )
                )
            ) {
                return;
            }

            if (
                $reservations->contains(
                    fn (InventoryReservation $reservation): bool => $reservation->status === InventoryReservationStatus::Consumed
                )
            ) {
                throw new LogicException(
                    'A consumed inventory reservation cannot be released.'
                );
            }

            $activeReservations = $reservations->filter(
                fn (InventoryReservation $reservation): bool => $reservation->status === InventoryReservationStatus::Active
            );

            $stocks = $this->lockStocks(
                $activeReservations
                    ->pluck('product_variant_id')
                    ->unique()
                    ->sort()
                    ->values()
                    ->all()
            );

            $releasedAt = now();

            foreach ($activeReservations as $reservation) {

                $stock = $stocks->get(
                    $reservation->product_variant_id
                );

                if (
                    $stock === null ||
                    $stock->reserved_quantity < $reservation->quantity
                ) {
                    throw new LogicException(
                        'Inventory stock is inconsistent with the reservation.'
                    );
                }

                $stock->update([
                    'reserved_quantity' => $stock->reserved_quantity -
                        $reservation->quantity,
                ]);

                $reservation->update([
                    'status' => InventoryReservationStatus::Released,
                    'released_at' => $releasedAt,
                ]);

                $this->recordReservationTransaction(
                    $reservation,
                    $lockedOrder,
                    InventoryTransactionType::ReservationReleased,
                    $stock->on_hand_quantity,
                    $reason ?? 'Inventory reservation released.'
                );
            }
        });
    }

    public function expireDueReservations(
        ?CarbonInterface $now = null,
        int $limit = 100
    ): int {

        if ($limit < 1) {
            throw new \InvalidArgumentException(
                'The expiry batch limit must be greater than zero.'
            );
        }

        $now ??= now();

        return DB::transaction(function () use ($now, $limit): int {

            $candidateOrderIds = InventoryReservation::query()

                ->select('order_id')

                ->where(
                    'status',
                    InventoryReservationStatus::Active->value
                )

                ->where(
                    'expires_at',
                    '<=',
                    $now
                )

                ->whereHas('order', function ($query): void {

                    $query->whereIn(
                        'status',
                        [
                            OrderStatus::PendingPayment->value,
                            OrderStatus::WaitingConfirmation->value,
                        ]
                    );

                })

                ->orderBy('order_id')

                ->limit($limit)

                ->pluck('order_id')

                ->unique()

                ->values();

            if ($candidateOrderIds->isEmpty()) {
                return 0;
            }

            $orders = Order::query()

                ->whereIn('id', $candidateOrderIds)

                ->orderBy('id')

                ->lockForUpdate()

                ->get();

            $reservations = InventoryReservation::query()

                ->whereIn(
                    'order_id',
                    $orders->modelKeys()
                )

                ->where(
                    'status',
                    InventoryReservationStatus::Active->value
                )

                ->where(
                    'expires_at',
                    '<=',
                    $now
                )

                ->lockForUpdate()

                ->get();

            if ($reservations->isEmpty()) {
                return 0;
            }

            $stocks = $this->lockStocks(
                $reservations
                    ->pluck('product_variant_id')
                    ->unique()
                    ->sort()
                    ->values()
                    ->all()
            );

            $expiredAt = now();

            foreach ($reservations as $reservation) {

                $stock = $stocks->get(
                    $reservation->product_variant_id
                );

                if (
                    $stock === null ||
                    $stock->reserved_quantity < $reservation->quantity
                ) {
                    throw new LogicException(
                        'Inventory stock is inconsistent with the reservation.'
                    );
                }

                $stock->update([
                    'reserved_quantity' => $stock->reserved_quantity -
                        $reservation->quantity,
                ]);

                $reservation->update([
                    'status' => InventoryReservationStatus::Expired,
                    'released_at' => $expiredAt,
                ]);

                $this->recordReservationTransaction(
                    $reservation,
                    $orders->firstWhere(
                        'id',
                        $reservation->order_id
                    ),
                    InventoryTransactionType::ReservationExpired,
                    $stock->on_hand_quantity,
                    'Inventory reservation expired.'
                );
            }

            return $reservations->count();
        });
    }

    private function reservationMinutes(): int
    {
        return max(
            1,
            (int) config(
                'bakery.inventory.reservation_minutes',
                60
            )
        );
    }

    private function quantitiesByVariant(Order $order): array
    {
        $quantities = [];

        foreach ($order->items as $item) {

            if (
                $item->product_variant_id === null ||
                $item->quantity < 1
            ) {
                throw ValidationException::withMessages([
                    'items' => [
                        'Every order item must have a positive quantity and product variant.',
                    ],
                ]);
            }

            $quantities[$item->product_variant_id] =
                ($quantities[$item->product_variant_id] ?? 0)
                + $item->quantity;
        }

        ksort($quantities, SORT_NUMERIC);

        return $quantities;
    }

    private function lockReservationsForOrder(Order $order): Collection
    {
        return InventoryReservation::query()
            ->where(
                'order_id',
                $order->getKey()
            )
            ->orderBy('product_variant_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function lockStocks(array $variantIds): Collection
    {
        if ($variantIds === []) {
            return new Collection;
        }

        return InventoryStock::query()
            ->whereIn(
                'product_variant_id',
                $variantIds
            )
            ->orderBy('product_variant_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_variant_id');
    }

    private function recordReservationTransaction(
        InventoryReservation $reservation,
        Order $order,
        InventoryTransactionType $type,
        int $balanceAfter,
        string $reason,
    ): void {

        InventoryTransaction::query()->create([

            'product_variant_id' => $reservation->product_variant_id,

            'order_id' => $order->getKey(),

            'type' => $type,

            'quantity_delta' => 0,

            'balance_after' => $balanceAfter,

            'reason' => $reason,

            'metadata' => [

                'reservation_id' => $reservation->getKey(),

                'reserved_quantity_delta' => -$reservation->quantity,

            ],

        ]);
    }
}
