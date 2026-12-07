<?php

namespace App\Domain\Shared\Enums;

enum PaymentStatus: string
{
    case Pending = 'PENDING';
    case Submitted = 'SUBMITTED';
    case Verified = 'VERIFIED';
    case Rejected = 'REJECTED';
    case Expired = 'EXPIRED';
}
