<?php

namespace App\Console\Commands;

use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentLifecycleService;
use App\Domain\Shared\Enums\OrderStatus;
use App\Domain\Shared\Enums\PaymentStatus;
use Illuminate\Console\Command;
use LogicException;

class ExpirePendingPayments extends Command
{
    protected $signature = 'payments:expire-pending {--batch=100 : Maximum number of payments to expire per run}';

    protected $description = 'Expire overdue pending payments and cancel their orders';

    public function handle(PaymentLifecycleService $payments): int
    {
        $batchSize = (int) $this->option('batch');

        if ($batchSize < 1) {
            $this->error('The --batch option must be greater than zero.');

            return self::INVALID;
        }

        $expired = 0;
        $now = now();

        do {
            $candidates = Payment::query()
                ->where('status', PaymentStatus::Pending->value)
                ->whereHas('order', function ($query) use ($now): void {
                    $query
                        ->where('status', OrderStatus::PendingPayment->value)
                        ->whereNotNull('payment_due_at')
                        ->where('payment_due_at', '<=', $now);
                })
                ->orderBy('id')
                ->limit($batchSize)
                ->get();

            foreach ($candidates as $payment) {
                try {
                    $payments->expirePayment($payment, $now);
                    $expired++;
                } catch (LogicException $exception) {
                    $currentPayment = $payment->fresh();

                    if ($currentPayment !== null && $currentPayment->status !== PaymentStatus::Pending) {
                        continue;
                    }

                    throw $exception;
                }
            }
        } while ($candidates->count() === $batchSize);

        $this->info("Expired {$expired} pending payment(s).");

        return self::SUCCESS;
    }
}
