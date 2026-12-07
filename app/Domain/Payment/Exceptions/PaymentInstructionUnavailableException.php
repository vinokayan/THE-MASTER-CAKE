<?php

namespace App\Domain\Payment\Exceptions;

use RuntimeException;

final class PaymentInstructionUnavailableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Payment instructions are unavailable.');
    }
}
