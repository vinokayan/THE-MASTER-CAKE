<?php

namespace App\Domain\Shared\Enums;

enum InventoryReservationStatus: string
{
    case Active = 'ACTIVE';
    case Consumed = 'CONSUMED';
    case Released = 'RELEASED';
    case Expired = 'EXPIRED';
}
