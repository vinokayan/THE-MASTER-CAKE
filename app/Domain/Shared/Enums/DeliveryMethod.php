<?php

namespace App\Domain\Shared\Enums;

enum DeliveryMethod: string
{
    case Delivery = 'DELIVERY';
    case Pickup = 'PICKUP';
}
