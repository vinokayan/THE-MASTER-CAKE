<?php

namespace App\Console\Commands;

use App\Domain\Inventory\Services\InventoryReservationService;
use Illuminate\Console\Command;

class ExpireInventoryReservations extends Command
{
    protected $signature = 'inventory:expire-reservations {--batch=100 : Maximum number of reservations to expire per transaction}';

    protected $description = 'Release expired active inventory reservations';

    public function handle(InventoryReservationService $reservations): int
    {
        $batchSize = (int) $this->option('batch');

        if ($batchSize < 1) {
            $this->error('The --batch option must be greater than zero.');

            return self::INVALID;
        }

        $expired = 0;
        $now = now();

        do {
            $batchExpired = $reservations->expireDueReservations($now, $batchSize);
            $expired += $batchExpired;
        } while ($batchExpired === $batchSize);

        $this->info("Expired {$expired} inventory reservation(s).");

        return self::SUCCESS;
    }
}
