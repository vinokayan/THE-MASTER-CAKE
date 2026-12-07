<?php

namespace Tests\Feature;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\InventoryReservation;
use App\Domain\Inventory\Models\InventoryStock;
use App\Domain\Inventory\Services\InventoryReservationService;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentLifecycleService;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\InventoryReservationStatus;
use App\Domain\Shared\Enums\InventoryTransactionType;
use App\Domain\Shared\Enums\OrderStatus;
use App\Domain\Shared\Enums\PaymentStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class PaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_supports_submission_proof_and_verification(): void
    {
        [$payment, $order] = $this->makePayment();
        $customer = User::query()->findOrFail($order->user_id);
        $reviewer = User::factory()->create();
        $service = app(PaymentLifecycleService::class);

        $submitted = $service->submitPayment($payment, 100000, 'idr');
        Storage::fake('private');
        $proof = $service->submitProof($submitted, $customer, $this->validPng());
        $verified = $service->verifyPayment($submitted, $reviewer);

        $this->assertSame(PaymentStatus::Submitted, $submitted->status);
        $this->assertSame($payment->id, $proof->payment_id);
        $this->assertSame(PaymentStatus::Verified, $verified->status);
        $this->assertSame($reviewer->id, $verified->reviewed_by);
        $this->assertNotNull($verified->verified_at);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }

    public function test_it_rejects_invalid_transitions_and_payment_values(): void
    {
        [$payment] = $this->makePayment();
        $service = app(PaymentLifecycleService::class);

        $this->expectException(ValidationException::class);
        $service->submitPayment($payment, 99999, 'IDR');
    }

    public function test_it_rejects_verification_before_submission(): void
    {
        [$payment] = $this->makePayment();

        $this->expectException(LogicException::class);
        app(PaymentLifecycleService::class)->verifyPayment($payment);
    }

    public function test_duplicate_verification_is_idempotent(): void
    {
        [$payment, $order, $variant] = $this->makePaymentWithReservation();
        $service = app(PaymentLifecycleService::class);

        $service->submitPayment($payment, 100000, 'IDR');
        $this->addProof($service, $payment);
        $firstVerification = $service->verifyPayment($payment);
        $secondVerification = $service->verifyPayment($payment);

        $this->assertSame(PaymentStatus::Verified, $secondVerification->status);
        $this->assertSame($firstVerification->verified_at->timestamp, $secondVerification->verified_at->timestamp);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 4,
            'reserved_quantity' => 0,
        ]);
        $this->assertDatabaseCount('inventory_transactions', 1);
    }

    public function test_verification_marks_the_order_paid_and_consumes_inventory(): void
    {
        [$payment, $order, $variant] = $this->makePaymentWithReservation();
        $service = app(PaymentLifecycleService::class);

        $service->submitPayment($payment, 100000, 'IDR');
        $this->addProof($service, $payment);
        $verified = $service->verifyPayment($payment);

        $this->assertSame(PaymentStatus::Verified, $verified->status);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $order->id,
            'status' => InventoryReservationStatus::Consumed->value,
        ]);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 4,
            'reserved_quantity' => 0,
        ]);
        $this->assertDatabaseHas('inventory_transactions', [
            'order_id' => $order->id,
            'type' => InventoryTransactionType::OrderCommitted->value,
            'quantity_delta' => -1,
        ]);
    }

    public function test_only_one_payment_per_order_can_be_verified(): void
    {
        [$payment, $order] = $this->makePayment();
        $secondPayment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'MANUAL',
            'method' => 'BANK_TRANSFER',
            'status' => PaymentStatus::Pending,
            'amount' => 100000,
            'currency' => 'IDR',
        ]);
        $service = app(PaymentLifecycleService::class);

        $service->submitPayment($payment, 100000, 'IDR');
        $service->submitPayment($secondPayment, 100000, 'IDR');
        $this->addProof($service, $payment);
        $service->verifyPayment($payment);

        $this->expectException(LogicException::class);
        $service->verifyPayment($secondPayment);
    }

    public function test_settlement_rolls_back_when_inventory_consumption_fails(): void
    {
        [$payment, $order, $variant] = $this->makePaymentWithReservation();
        InventoryStock::query()->where('product_variant_id', $variant->id)->update(['reserved_quantity' => 0]);
        $service = app(PaymentLifecycleService::class);

        $service->submitPayment($payment, 100000, 'IDR');
        $this->addProof($service, $payment);

        try {
            $service->verifyPayment($payment);
            $this->fail('Expected inventory consumption to fail.');
        } catch (LogicException $exception) {
            $this->assertSame('Inventory stock is inconsistent with the reservation.', $exception->getMessage());
        }

        $this->assertSame(PaymentStatus::Submitted, $payment->refresh()->status);
        $this->assertSame(OrderStatus::WaitingConfirmation, $order->refresh()->status);
        $this->assertSame(InventoryReservationStatus::Active, InventoryReservation::query()->firstOrFail()->status);
        $this->assertDatabaseCount('inventory_transactions', 0);
    }

    public function test_rejection_can_be_resubmitted(): void
    {
        [$payment] = $this->makePayment();
        $service = app(PaymentLifecycleService::class);

        $service->submitPayment($payment, 100000, 'IDR');
        $rejected = $service->rejectPayment($payment, 'The transfer proof is not readable.');
        $resubmitted = $service->submitPayment($rejected, 100000, 'IDR');

        $this->assertSame(PaymentStatus::Rejected, $rejected->status);
        $this->assertSame(PaymentStatus::Submitted, $resubmitted->status);
        $this->assertNull($resubmitted->rejection_reason);
    }

    public function test_it_expires_due_payments_and_is_idempotent(): void
    {
        [$payment, $order] = $this->makePayment(now()->subMinute());
        $service = app(PaymentLifecycleService::class);

        $expired = $service->expirePayment($payment);
        $repeated = $service->expirePayment($expired);

        $this->assertSame(PaymentStatus::Expired, $repeated->status);
        $this->assertSame($order->id, $repeated->order_id);
    }

    public function test_it_does_not_expire_a_verified_payment(): void
    {
        [$payment] = $this->makePayment(now()->addHour());
        $service = app(PaymentLifecycleService::class);

        $service->submitPayment($payment, 100000, 'IDR');
        $this->addProof($service, $payment);
        $service->verifyPayment($payment);
        $payment->getConnection()->table('orders')->where('id', $payment->order_id)->update(['payment_due_at' => now()->subMinute()]);
        $payment->refresh();

        $this->expectException(LogicException::class);
        $service->expirePayment($payment);
    }

    public function test_verified_payments_cannot_be_mutated(): void
    {
        [$payment] = $this->makePayment();
        $service = app(PaymentLifecycleService::class);
  
        $service->submitPayment($payment, 100000, 'IDR');
        $this->addProof($service, $payment);
        $verified = $service->verifyPayment($payment);

        $this->expectException(LogicException::class);
        $verified->update(['rejection_reason' => 'Must not change']);
    }

    public function test_submitting_the_same_proof_twice_does_not_create_a_duplicate(): void
    {
        [$payment, $order] = $this->makePayment();
        $customer = User::query()->findOrFail($order->user_id);
        $service = app(PaymentLifecycleService::class);
        Storage::fake('private');

        $service->submitPayment($payment, 100000, 'IDR');
        $firstProof = $service->submitProof($payment, $customer, $this->validPng());
        $secondProof = $service->submitProof($payment, $customer, $this->validPng('proof-duplicate-again.png'));

        $this->assertSame($firstProof->id, $secondProof->id);
        $this->assertDatabaseCount('payment_proofs', 1);
    }

    /** @return array{Payment, Order} */
    private function makePayment(?Carbon $paymentDueAt = null): array
    {
        $user = User::factory()->create();
        $order = Order::query()->create([
            'user_id' => $user->id,
            'order_number' => 'TMB-'.uniqid(),
            'status' => OrderStatus::PendingPayment,
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 100000,
            'total_amount' => 100000,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone' => '08123456789',
            'payment_due_at' => $paymentDueAt ?? now()->addHours(24),
        ]);
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'MANUAL',
            'method' => 'BANK_TRANSFER',
            'status' => PaymentStatus::Pending,
            'amount' => 100000,
            'currency' => 'IDR',
        ]);

        return [$payment, $order];
    }

    /** @return array{Payment, Order, ProductVariant} */
    private function makePaymentWithReservation(): array
    {
        [$payment, $order] = $this->makePayment();
        $product = Product::query()->create([
            'name' => 'Chocolate Cake',
            'slug' => 'chocolate-cake-'.uniqid(),
            'status' => 'ACTIVE',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '20 cm',
            'sku' => 'CC-'.uniqid(),
            'price_amount' => 100000,
            'is_default' => true,
            'is_active' => true,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->name,
            'sku' => $variant->sku,
            'unit_price_amount' => 100000,
            'quantity' => 1,
            'line_total_amount' => 100000,
        ]);
        InventoryStock::query()->create([
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        app(InventoryReservationService::class)->reserveForOrder($order);

        return [$payment, $order, $variant];
    }

    private function validPng(string $name = 'proof.png'): UploadedFile
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);

        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function addProof(PaymentLifecycleService $service, Payment $payment): void
    {
        Storage::fake('private');
        $customer = User::query()->findOrFail($payment->order()->value('user_id'));

        $service->submitProof($payment, $customer, $this->validPng());
    }
}
