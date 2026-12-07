<?php

namespace App\Domain\Shared\Enums;

enum ProductionStatus: string
{
    case Queued = 'QUEUED';
    case InProgress = 'IN_PROGRESS';
    case Ready = 'READY';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';
}
