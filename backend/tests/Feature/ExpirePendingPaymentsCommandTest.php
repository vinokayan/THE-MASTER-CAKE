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
use App\Domain\Shared\Enums\OrderStatus;
use App\Domain\Shared\Enums\PaymentStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class ExpirePendingPaymentsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_expires_an_overdue_pending_payment_and_releases_its_reservation(): void
    {
        [, $payment, $order, $variant, $reservation] = $this->makePendingPayment(now()->subMinute());

        $this->artisan('payments:expire-pending')
            ->expectsOutput('Expired 1 pending payment(s).')
            ->assertExitCode(0);

        $this->assertSame(PaymentStatus::Expired, $payment->refresh()->status);
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertSame(InventoryReservationStatus::Released, $reservation->refresh()->status);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 0,
        ]);
    }

    public function test_it_leaves_submitted_payments_and_their_reservations_unchanged(): void
    {
        [, $payment, $order, $variant, $reservation] = $this->makePendingPayment(now()->subMinute());
        $order->update(['status' => OrderStatus::WaitingConfirmation]);
        $payment->update(['status' => PaymentStatus::Submitted, 'submitted_at' => now()]);

        $this->artisan('payments:expire-pending')
            ->expectsOutput('Expired 0 pending payment(s).')
            ->assertExitCode(0);

        $this->assertSame(PaymentStatus::Submitted, $payment->refresh()->status);
        $this->assertSame(OrderStatus::WaitingConfirmation, $order->refresh()->status);
        $this->assertSame(InventoryReservationStatus::Active, $reservation->refresh()->status);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 5,
            'reserved_quantity' => 1,
        ]);
    }

    public function test_it_leaves_verified_payments_unchanged_after_the_deadline(): void
    {
        [$customer, $payment, $order, $variant, $reservation] = $this->makePendingPayment(now()->addHour());
        Storage::fake('private');
        $payments = app(PaymentLifecycleService::class);

        $payments->submitProof($payment, $customer, $this->validPng());
        $payments->verifyPayment($payment);
        $order->getConnection()->table('orders')->whereKey($order->id)->update(['payment_due_at' => now()->subMinute()]);

        $this->artisan('payments:expire-pending')
            ->expectsOutput('Expired 0 pending payment(s).')
            ->assertExitCode(0);

        $this->assertSame(PaymentStatus::Verified, $payment->refresh()->status);
        $this->assertSame(OrderStatus::Paid, $order->refresh()->status);
        $this->assertSame(InventoryReservationStatus::Consumed, $reservation->refresh()->status);
        $this->assertDatabaseHas('inventory_stocks', [
            'product_variant_id' => $variant->id,
            'on_hand_quantity' => 4,
            'reserved_quantity' => 0,
        ]);
    }

    public function test_an_expired_payment_cannot_receive_a_payment_proof(): void
    {
        [$customer, $payment] = $this->makePendingPayment(now()->subMinute());
        Storage::fake('private');

        $this->artisan('payments:expire-pending')->assertExitCode(0);

        $this->expectException(LogicException::class);
        app(PaymentLifecycleService::class)->submitProof($payment->refresh(), $customer, $this->validPng());
    }

    /** @return array{User, Payment, Order, ProductVariant, InventoryReservation} */
    private function makePendingPayment(Carbon $paymentDueAt): array
    {
        $customer = User::factory()->create();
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
        $order = Order::query()->create([
            'user_id' => $customer->id,
            'order_number' => 'TMB-'.uniqid(),
            'status' => OrderStatus::PendingPayment,
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 100000,
            'total_amount' => 100000,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => '08123456789',
            'payment_due_at' => $paymentDueAt,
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
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'MANUAL',
            'method' => 'BANK_TRANSFER',
            'status' => PaymentStatus::Pending,
            'amount' => 100000,
            'currency' => 'IDR',
        ]);

        app(InventoryReservationService::class)->reserveForOrder($order);

        return [$customer, $payment, $order, $variant, InventoryReservation::query()->where('order_id', $order->id)->firstOrFail()];
    }

    private function validPng(): UploadedFile
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);

        return UploadedFile::fake()->createWithContent('receipt.png', $contents);
    }
}
