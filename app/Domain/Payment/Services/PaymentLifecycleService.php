<?php

namespace App\Domain\Payment\Services;

use App\Domain\Order\Models\Order;
use App\Domain\Order\Services\OrderStatusTransitionService;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\PaymentProof;
use App\Domain\Shared\Enums\OrderStatus;
use App\Domain\Shared\Enums\PaymentStatus;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Throwable;

class PaymentLifecycleService
{
    private const PRIVATE_DISK = 'private';

    private const MAX_PROOF_SIZE = 5 * 1024 * 1024;

    /** @var array<string, string> */
    private const ALLOWED_PROOF_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(private readonly OrderStatusTransitionService $orderTransitions) {}

    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'PENDING' => [PaymentStatus::Submitted->value, PaymentStatus::Expired->value],
        'SUBMITTED' => [PaymentStatus::Verified->value, PaymentStatus::Rejected->value],
        'REJECTED' => [PaymentStatus::Submitted->value],
        'VERIFIED' => [],
        'EXPIRED' => [],
    ];

    public function submitPayment(Payment $payment, int $amount, string $currency): Payment
    {
        return DB::transaction(function () use ($payment, $amount, $currency): Payment {
            [$order, $lockedPayment] = $this->lockPaymentContext($payment);
            $normalizedCurrency = strtoupper(trim($currency));

            $this->assertAmountAndCurrency($order, $amount, $normalizedCurrency);

            if ($lockedPayment->status === PaymentStatus::Submitted) {
                return $lockedPayment->refresh();
            }

            if ($lockedPayment->status === PaymentStatus::Verified) {
                throw new LogicException('Verified payments cannot be submitted again.');
            }

            $this->assertTransition($lockedPayment->status, PaymentStatus::Submitted);
            $this->assertOrderPayable($order);

            $lockedPayment->update([
                'amount' => $amount,
                'currency' => $normalizedCurrency,
                'status' => PaymentStatus::Submitted,
                'submitted_at' => now(),
                'verified_at' => null,
                'reviewed_by' => null,
                'rejection_reason' => null,
            ]);

            $this->moveOrderToWaitingConfirmation($order);

            return $lockedPayment->refresh();
        });
    }

    public function submitProof(Payment $payment, User $submittedBy, UploadedFile $proofFile): PaymentProof
    {
        $storedPath = null;

        try {
            return DB::transaction(function () use ($payment, $submittedBy, $proofFile, &$storedPath): PaymentProof {
                [$order, $lockedPayment] = $this->lockPaymentContext($payment);
                $this->assertProofSubmitterOwnsOrder($order, $submittedBy);
                $this->assertAmountAndCurrency($order, $lockedPayment->amount, $lockedPayment->currency);

                if ($lockedPayment->status === PaymentStatus::Verified) {
                    throw new LogicException('Verified payments cannot receive new proofs.');
                }

                if ($lockedPayment->status === PaymentStatus::Expired) {
                    throw new LogicException('Expired payments cannot receive new proofs.');
                }

                if ($lockedPayment->status === PaymentStatus::Submitted) {
                    $existingProof = PaymentProof::query()
                        ->where('payment_id', $lockedPayment->getKey())
                        ->latest('id')
                        ->first();

                    if ($existingProof !== null) {
                        return $existingProof;
                    }
                } else {
                    $this->assertTransition($lockedPayment->status, PaymentStatus::Submitted);
                    $this->assertOrderPayable($order);
                }

                $attributes = $this->storeUploadedProof($proofFile, $order->getKey(), $lockedPayment->getKey(), $storedPath);

                $proof = PaymentProof::query()->create([
                    'payment_id' => $lockedPayment->getKey(),
                    'submitted_by' => $submittedBy->getKey(),
                    ...$attributes,
                ]);

                $lockedPayment->update([
                    'status' => PaymentStatus::Submitted,
                    'submitted_at' => now(),
                    'verified_at' => null,
                    'reviewed_by' => null,
                    'rejection_reason' => null,
                ]);

                $this->moveOrderToWaitingConfirmation($order);

                return $proof;
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk(self::PRIVATE_DISK)->delete($storedPath);
            }

            throw $exception;
        }
    }

    public function verifyPayment(Payment $payment, ?User $reviewer = null): Payment
    {
        return DB::transaction(function () use ($payment, $reviewer): Payment {
            [$order, $lockedPayment] = $this->lockPaymentContext($payment);

            if ($lockedPayment->status === PaymentStatus::Verified) {
                return $lockedPayment->refresh();
            }

            $otherVerifiedPayment = Payment::query()
                ->where('order_id', $order->getKey())
                ->where('id', '!=', $lockedPayment->getKey())
                ->where('status', PaymentStatus::Verified->value)
                ->lockForUpdate()
                ->first();

            if ($otherVerifiedPayment !== null) {
                throw new LogicException('Only one payment may be verified for an order.');
            }

            $this->assertTransition($lockedPayment->status, PaymentStatus::Verified);
            $this->assertOrderAwaitingReview($order, $lockedPayment);

            if ($order->status !== OrderStatus::WaitingConfirmation) {
                throw new LogicException('The order must be awaiting payment confirmation.');
            }

            $this->assertAmountAndCurrency($order, $lockedPayment->amount, $lockedPayment->currency);
            $this->assertRequiredProofExists($lockedPayment);

            $lockedPayment->update([
                'status' => PaymentStatus::Verified,
                'verified_at' => now(),
                'reviewed_by' => $reviewer?->getKey(),
                'rejection_reason' => null,
            ]);

            $this->orderTransitions->transition($order, OrderStatus::Paid);

            return $lockedPayment->refresh();
        });
    }

    public function rejectPayment(Payment $payment, string $reason, ?User $reviewer = null): Payment
    {
        return DB::transaction(function () use ($payment, $reason, $reviewer): Payment {
            [$order, $lockedPayment] = $this->lockPaymentContext($payment);

            if ($lockedPayment->status === PaymentStatus::Rejected) {
                return $lockedPayment->refresh();
            }

            if ($lockedPayment->status === PaymentStatus::Verified) {
                throw new LogicException('Verified payments cannot be rejected.');
            }

            $this->assertTransition($lockedPayment->status, PaymentStatus::Rejected);
            $this->assertOrderAwaitingReview($order, $lockedPayment);

            $reason = trim($reason);

            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages([
                    'rejection_reason' => ['A rejection reason is required and must not exceed 500 characters.'],
                ]);
            }

            $lockedPayment->update([
                'status' => PaymentStatus::Rejected,
                'verified_at' => null,
                'reviewed_by' => $reviewer?->getKey(),
                'rejection_reason' => $reason,
            ]);

            if ($order->payment_due_at !== null && $order->payment_due_at->lte(now())) {
                $this->orderTransitions->transition(
                    $order,
                    OrderStatus::Cancelled,
                    'Payment proof was rejected after the payment deadline.',
                );
            }

            return $lockedPayment->refresh();
        });
    }

    public function expirePayment(Payment $payment, ?CarbonInterface $now = null): Payment
    {
        $now ??= now();

        return DB::transaction(function () use ($payment, $now): Payment {
            [$order, $lockedPayment] = $this->lockPaymentContext($payment);

            if ($lockedPayment->status === PaymentStatus::Expired) {
                return $lockedPayment->refresh();
            }

            if ($lockedPayment->status === PaymentStatus::Verified) {
                throw new LogicException('Verified payments cannot expire.');
            }

            if ($lockedPayment->status !== PaymentStatus::Pending) {
                throw new LogicException('Only pending payments can expire.');
            }

            $this->assertTransition($lockedPayment->status, PaymentStatus::Expired);

            if ($order->status !== OrderStatus::PendingPayment) {
                throw new LogicException('Only orders pending payment can expire.');
            }

            if ($order->payment_due_at === null || $order->payment_due_at->gt($now)) {
                throw ValidationException::withMessages([
                    'payment_due_at' => ['The payment deadline has not passed.'],
                ]);
            }

            $lockedPayment->update([
                'status' => PaymentStatus::Expired,
                'verified_at' => null,
            ]);

            $this->orderTransitions->transition($order, OrderStatus::Cancelled, 'Payment deadline expired.');

            return $lockedPayment->refresh();
        });
    }

    /** @return array{0: Order, 1: Payment} */
    private function lockPaymentContext(Payment $payment): array
    {
        $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
        $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

        if ($lockedPayment->order_id !== $order->getKey()) {
            throw new LogicException('The payment does not belong to the requested order.');
        }

        return [$order, $lockedPayment];
    }

    private function assertTransition(PaymentStatus $current, PaymentStatus $target): void
    {
        if (! in_array($target->value, self::TRANSITIONS[$current->value] ?? [], true)) {
            throw new LogicException("Payment cannot transition from {$current->value} to {$target->value}.");
        }
    }

    private function assertOrderPayable(Order $order): void
    {
        if (! in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::WaitingConfirmation], true)) {
            throw new LogicException('The order is not payable in its current state.');
        }

        if ($order->payment_due_at !== null && $order->payment_due_at->lte(now())) {
            throw ValidationException::withMessages([
                'payment_due_at' => ['The payment deadline has passed.'],
            ]);
        }
    }

    private function assertOrderAwaitingReview(Order $order, Payment $payment): void
    {
        if ($order->status !== OrderStatus::WaitingConfirmation) {
            throw new LogicException('The order must be awaiting payment confirmation.');
        }

        if (
            $order->payment_due_at !== null
            && ($payment->submitted_at === null || $payment->submitted_at->gt($order->payment_due_at))
        ) {
            throw ValidationException::withMessages([
                'submitted_at' => ['The payment proof was submitted after the payment deadline.'],
            ]);
        }
    }

    private function moveOrderToWaitingConfirmation(Order $order): void
    {
        if ($order->status === OrderStatus::PendingPayment) {
            $this->orderTransitions->transition($order, OrderStatus::WaitingConfirmation);

            return;
        }

        if ($order->status !== OrderStatus::WaitingConfirmation) {
            throw new LogicException('The order cannot accept a payment submission in its current state.');
        }
    }

    private function assertAmountAndCurrency(Order $order, int $amount, string $currency): void
    {
        if ($amount !== $order->total_amount) {
            throw ValidationException::withMessages([
                'amount' => ['The payment amount must match the order total.'],
            ]);
        }

        if ($currency !== $order->currency) {
            throw ValidationException::withMessages([
                'currency' => ['The payment currency must match the order currency.'],
            ]);
        }
    }

    private function assertProofSubmitterOwnsOrder(Order $order, User $submittedBy): void
    {
        if ($order->user_id !== $submittedBy->getKey()) {
            throw new LogicException('The payment proof submitter does not own the order.');
        }
    }

    private function assertRequiredProofExists(Payment $payment): void
    {
        $requiresProof = strtoupper((string) $payment->provider) === 'MANUAL'
            && strtoupper((string) $payment->method) === 'BANK_TRANSFER';

        if (! $requiresProof) {
            return;
        }

        $proof = PaymentProof::query()
            ->where('payment_id', $payment->getKey())
            ->lockForUpdate()
            ->first();

        if ($proof === null) {
            throw ValidationException::withMessages([
                'proof' => ['A payment proof is required before verifying a manual bank transfer.'],
            ]);
        }
    }

    /** @return array{disk: string, path: string, mime_type: string, size_bytes: int, checksum: string} */
    private function storeUploadedProof(
        UploadedFile $file,
        int $orderId,
        int $paymentId,
        ?string &$storedPath,
    ): array {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'proof' => ['The payment proof upload is invalid.'],
            ]);
        }

        $sizeBytes = $file->getSize();

        if (! is_int($sizeBytes) || $sizeBytes < 1 || $sizeBytes > self::MAX_PROOF_SIZE) {
            throw ValidationException::withMessages([
                'proof' => ['The payment proof must be between 1 byte and 5 MB.'],
            ]);
        }

        $mimeType = $file->getMimeType();
        $extension = self::ALLOWED_PROOF_MIME_TYPES[$mimeType] ?? null;

        if ($extension === null) {
            throw ValidationException::withMessages([
                'proof' => ['The payment proof must be a JPEG, PNG, WEBP, or PDF file.'],
            ]);
        }

        $realPath = $file->getRealPath() ?: $file->getPathname();

        if ($mimeType === 'application/pdf') {
            $header = file_get_contents($realPath, false, null, 0, 5);

            if ($header !== '%PDF-') {
                throw ValidationException::withMessages([
                    'proof' => ['The payment proof PDF content is invalid.'],
                ]);
            }
        } elseif (@getimagesize($realPath) === false) {
            throw ValidationException::withMessages([
                'proof' => ['The payment proof image content is invalid.'],
            ]);
        }

        $checksum = hash_file('sha256', $realPath);

        if ($checksum === false) {
            throw new RuntimeException('The payment proof checksum could not be generated.');
        }

        $storedPath = sprintf(
            'payment-proofs/%d/%d/%s.%s',
            $orderId,
            $paymentId,
            (string) Str::uuid(),
            $extension,
        );

        $stored = Storage::disk(self::PRIVATE_DISK)->putFileAs(
            dirname($storedPath),
            $file,
            basename($storedPath),
        );

        if ($stored === false) {
            throw new RuntimeException('The payment proof could not be stored.');
        }

        return [
            'disk' => self::PRIVATE_DISK,
            'path' => $storedPath,
            'mime_type' => $mimeType,
            'size_bytes' => $sizeBytes,
            'checksum' => $checksum,
        ];
    }
}
