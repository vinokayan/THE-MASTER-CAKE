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
use Database\Seeders\RoleAndAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

class AdminPaymentVerificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndAdminSeeder::class);
        Storage::fake('private');
    }

    public function test_unauthenticated_verification_is_denied(): void
    {
        [$customer, $order, $payment] = $this->makePaymentWithReservation();
        $this->submitProof($payment, $customer);

        $this->postJson("/api/v1/admin/payments/{$payment->id}/verify")
            ->assertUnauthorized();

        $this->assertSame(PaymentStatus::Submitted, $payment->refresh()->status);
        $this->assertSame(OrderStatus::WaitingConfirmation, $order->refresh()->status);
    }

    public function test_a_user_without_payment_verification_permission_is_denied(): void
    {
        [$customer, $order, $payment] = $this->makePaymentWithReservation();
        $customer->assignRole('customer');
        $this->submitProof($payment, $customer);

        $this->postAs($customer, $payment)->assertForbidden();

        $this->assertSame(PaymentStatus::Submitted, $payment->refresh()->status);
        $this->assertSame(OrderStatus::WaitingConfirmation, $order->refresh()->status);
    }

    public function test_a_payment_verifier_can_verify_and_settle_a_payment(): void
    {
        [$customer, $order, $payment, $variant] = $this->makePaymentWithReservation();
        $this->submitProof($payment, $customer);
        $reviewer = User::factory()->create();
        $reviewer->assignRole('payment_verifier');

        $this->postAs($reviewer, $payment)
            ->assertOk()
            ->assertJsonPath('data.status', PaymentStatus::Verified->value);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Verified->value,
            'reviewed_by' => $reviewer->id,
        ]);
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

    public function test_an_admin_can_verify_a_payment(): void
    {
        [$customer, $order, $payment] = $this->makePaymentWithReservation();
        $this->submitProof($payment, $customer);
        $admin = User::query()->where('email', config('bakery.initial_admin.email'))->firstOrFail();

        $this->postAs($admin, $payment)
            ->assertOk()
            ->assertJsonPath('data.status', PaymentStatus::Verified->value);

        $this->assertSame($admin->id, $payment->refresh()->reviewed_by);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
    }

    public function test_manual_bank_transfer_cannot_be_verified_without_a_proof(): void
    {
        [$customer, $order, $payment] = $this->makePaymentWithReservation();
        app(PaymentLifecycleService::class)->submitPayment($payment, $payment->amount, $payment->currency);
        $reviewer = User::factory()->create();
        $reviewer->assignRole('payment_verifier');

        $this->postAs($reviewer, $payment)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('proof');

        $this->assertSame(PaymentStatus::Submitted, $payment->refresh()->status);
        $this->assertNull($payment->reviewed_by);
        $this->assertSame(OrderStatus::WaitingConfirmation, $order->refresh()->status);
        $this->assertSame(InventoryReservationStatus::Active, InventoryReservation::query()->firstOrFail()->status);
    }

    public function test_duplicate_verification_is_idempotent(): void
    {
        [$customer, $order, $payment] = $this->makePaymentWithReservation();
        $this->submitProof($payment, $customer);
        $reviewer = User::factory()->create();
        $reviewer->assignRole('payment_verifier');

        $first = $this->postAs($reviewer, $payment)->assertOk();
        $verifiedAt = $payment->refresh()->verified_at;
        $second = $this->postAs($reviewer, $payment)->assertOk();

        $this->assertSame($first->json('data.status'), $second->json('data.status'));
        $this->assertSame($verifiedAt->timestamp, $payment->refresh()->verified_at->timestamp);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $this->assertDatabaseCount('inventory_transactions', 1);
    }

    public function test_verification_rolls_back_when_inventory_consumption_fails(): void
    {
        [$customer, $order, $payment, $variant] = $this->makePaymentWithReservation();
        $this->submitProof($payment, $customer);
        InventoryStock::query()->where('product_variant_id', $variant->id)->update(['reserved_quantity' => 0]);
        $reviewer = User::factory()->create();
        $reviewer->assignRole('payment_verifier');

        $this->withoutExceptionHandling();

        try {
            $this->postAs($reviewer, $payment);
            $this->fail('Expected inventory consumption to fail.');
        } catch (LogicException $exception) {
            $this->assertSame('Inventory stock is inconsistent with the reservation.', $exception->getMessage());
        }

        $this->assertSame(PaymentStatus::Submitted, $payment->refresh()->status);
        $this->assertNull($payment->reviewed_by);
        $this->assertSame(OrderStatus::WaitingConfirmation, $order->refresh()->status);
        $this->assertSame(InventoryReservationStatus::Active, InventoryReservation::query()->firstOrFail()->status);
        $this->assertDatabaseCount('inventory_transactions', 0);
    }

    /** @return array{User, Order, Payment, ProductVariant} */
    private function makePaymentWithReservation(): array
    {
        $customer = User::factory()->create();
        $order = Order::query()->create([
            'user_id' => $customer->id,
            'order_number' => 'TMB-'.uniqid(),
            'status' => OrderStatus::PendingPayment,
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 100000,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100000,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => '08123456789',
            'payment_due_at' => now()->addDay(),
        ]);
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'MANUAL',
            'method' => 'BANK_TRANSFER',
            'status' => PaymentStatus::Pending,
            'amount' => 100000,
            'currency' => 'IDR',
        ]);
        $product = Product::query()->create([
            'name' => 'Admin Verification Cake',
            'slug' => 'admin-verification-cake-'.uniqid(),
            'status' => 'ACTIVE',
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '20 cm',
            'sku' => 'AVC-'.uniqid(),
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
        app(InventoryReservationService::class)->reserveForOrder($order->load('items'));

        return [$customer, $order, $payment, $variant];
    }

    private function submitProof(Payment $payment, User $customer): void
    {
        app(PaymentLifecycleService::class)->submitProof($payment, $customer, $this->validPng());
    }

    private function postAs(User $user, Payment $payment): TestResponse
    {
        return $this->withToken($user->createToken('admin-payment-verification-test')->plainTextToken)
            ->postJson("/api/v1/admin/payments/{$payment->id}/verify");
    }

    private function validPng(): UploadedFile
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);

        return UploadedFile::fake()->createWithContent('proof.png', $contents);
    }
}
