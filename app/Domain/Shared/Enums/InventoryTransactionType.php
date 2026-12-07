<?php

namespace App\Domain\Shared\Enums;

enum InventoryTransactionType: string
{
    case InitialStock = 'INITIAL_STOCK';
    case Restock = 'RESTOCK';
    case Adjustment = 'ADJUSTMENT';
    case OrderCommitted = 'ORDER_COMMITTED';
    case OrderRestored = 'ORDER_RESTORED';
    case ReservationReleased = 'RESERVATION_RELEASED';
    case ReservationExpired = 'RESERVATION_EXPIRED';
}
