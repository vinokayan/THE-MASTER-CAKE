<?php

namespace App\Domain\Payment\Services;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Exceptions\PaymentInstructionUnavailableException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Shared\Enums\PaymentStatus;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

final class PaymentInstructionResolver
{
    private const PROVIDER = 'MANUAL';

    private const METHOD = 'BANK_TRANSFER';

    /**
     * @return array{
     *     payment_id: int,
     *     provider: string,
     *     method: string,
     *     display_name: string,
     *     status: string,
     *     amount: int,
     *     currency: string,
     *     order_reference: string,
     *     payment_due_at: CarbonInterface,
     *     proof_required: bool,
     *     rejection_reason: ?string,
     *     destination: ?array{bank_name: string, account_name: string, account_number: string},
     *     instructions: list<string>,
     *     actions: array{
     *         can_transfer: bool,
     *         can_upload_proof: bool,
     *         awaiting_verification: bool,
     *         completed: bool,
     *         expired: bool
     *     }
     * }
     */
    public function resolve(Order $order, Payment $payment): array
    {
        $provider = strtoupper(trim((string) $payment->provider));
        $method = strtoupper(trim((string) $payment->method));

        if ($provider !== self::PROVIDER || $method !== self::METHOD) {
            throw ValidationException::withMessages([
                'payment_method' => ['Payment instructions are unavailable for this payment method.'],
            ]);
        }

        if (
            $payment->order_id !== $order->getKey()
            || (int) $payment->amount !== (int) $order->total_amount
            || strtoupper((string) $payment->currency) !== strtoupper((string) $order->currency)
            || $order->payment_due_at === null
        ) {
            throw new PaymentInstructionUnavailableException;
        }

        $configuration = $this->configuration();
        $status = $payment->status;
        $deadlineExpired = $order->payment_due_at->lte(now());
        $expired = $status === PaymentStatus::Expired || $deadlineExpired;
        $canSubmit = ! $expired && in_array($status, [PaymentStatus::Pending, PaymentStatus::Rejected], true);

        return [
            'payment_id' => (int) $payment->getKey(),
            'provider' => self::PROVIDER,
            'method' => self::METHOD,
            'display_name' => $configuration['display_name'],
            'status' => $status->value,
            'amount' => (int) $payment->amount,
            'currency' => strtoupper((string) $payment->currency),
            'order_reference' => (string) $order->order_number,
            'payment_due_at' => $order->payment_due_at,
            'proof_required' => true,
            'rejection_reason' => $status === PaymentStatus::Rejected ? $payment->rejection_reason : null,
            'destination' => $canSubmit ? [
                'bank_name' => $configuration['bank_name'],
                'account_name' => $configuration['account_name'],
                'account_number' => $configuration['account_number'],
            ] : null,
            'instructions' => $canSubmit ? $configuration['instructions'] : [],
            'actions' => [
                'can_transfer' => $canSubmit,
                'can_upload_proof' => $canSubmit,
                'awaiting_verification' => ! $expired && $status === PaymentStatus::Submitted,
                'completed' => $status === PaymentStatus::Verified,
                'expired' => $expired,
            ],
        ];
    }

    /**
     * @return array{
     *     display_name: string,
     *     bank_name: string,
     *     account_name: string,
     *     account_number: string,
     *     instructions: list<string>
     * }
     */
    private function configuration(): array
    {
        $configuration = config('payment.manual_bank_transfer');

        if (
            ! is_array($configuration)
            || ($configuration['enabled'] ?? false) !== true
            || ($configuration['provider'] ?? null) !== self::PROVIDER
            || ($configuration['method'] ?? null) !== self::METHOD
        ) {
            throw new PaymentInstructionUnavailableException;
        }

        $requiredFields = ['display_name', 'bank_name', 'account_name', 'account_number'];
        $validated = [];

        foreach ($requiredFields as $field) {
            $value = $configuration[$field] ?? null;

            if (! is_string($value) || trim($value) === '') {
                throw new PaymentInstructionUnavailableException;
            }

            $validated[$field] = trim($value);
        }

        $instructions = $configuration['instructions'] ?? null;

        if (! is_array($instructions) || $instructions === []) {
            throw new PaymentInstructionUnavailableException;
        }

        $validatedInstructions = [];

        foreach ($instructions as $instruction) {
            if (! is_string($instruction) || trim($instruction) === '') {
                throw new PaymentInstructionUnavailableException;
            }

            $validatedInstructions[] = trim($instruction);
        }

        return [
            ...$validated,
            'instructions' => $validatedInstructions,
        ];
    }
}
