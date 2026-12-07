<?php

namespace App\Domain\Shared\Enums;

enum OrderStatus: string
{
    case PendingPayment = 'PENDING_PAYMENT';
    case WaitingConfirmation = 'WAITING_CONFIRMATION';
    case Paid = 'PAID';
    case Processing = 'PROCESSING';
    case Ready = 'READY';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled], true);
    }
}
