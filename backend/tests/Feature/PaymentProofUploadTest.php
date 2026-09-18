<?php

namespace Tests\Feature;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Models\Payment;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\OrderStatus;
use App\Domain\Shared\Enums\PaymentStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentProofUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_can_upload_a_payment_proof_with_server_generated_metadata(): void
    {
        Storage::fake('private');
        [$customer, $order] = $this->makeOrder();

        $response = $this->upload($customer, $order, $this->validPng());

        $response->assertCreated();
        $proof = $order->payments()->firstOrFail()->proofs()->firstOrFail();

        $this->assertSame('private', $proof->disk);
        $this->assertSame('image/png', $proof->mime_type);
        $this->assertSame((int) $proof->size_bytes, strlen(Storage::disk('private')->get($proof->path)));
        $this->assertSame(hash('sha256', Storage::disk('private')->get($proof->path)), $proof->checksum);
        Storage::disk('private')->assertExists($proof->path);
        $this->assertDatabaseHas('payments', [
            'id' => $order->payments()->firstOrFail()->id,
            'status' => PaymentStatus::Submitted->value,
        ]);
    }

    public function test_it_rejects_an_unsafe_file_type(): void
    {
        Storage::fake('private');
        [$customer, $order] = $this->makeOrder();

        $response = $this->upload($customer, $order, UploadedFile::fake()->create('receipt.exe', 10, 'application/x-msdownload'));

        $response->assertUnprocessable()->assertJsonValidationErrors('proof');
        $this->assertDatabaseCount('payment_proofs', 0);
        Storage::disk('private')->assertDirectoryEmpty('payment-proofs');
    }

    public function test_it_rejects_a_file_larger_than_five_megabytes(): void
    {
        Storage::fake('private');
        [$customer, $order] = $this->makeOrder();

        $response = $this->upload($customer, $order, UploadedFile::fake()->create('receipt.pdf', 5121, 'application/pdf'));

        $response->assertUnprocessable()->assertJsonValidationErrors('proof');
        $this->assertDatabaseCount('payment_proofs', 0);
    }

    public function test_a_customer_cannot_upload_to_another_customers_order(): void
    {
        Storage::fake('private');
        [$owner, $order] = $this->makeOrder();
        $foreignCustomer = User::factory()->create();

        $response = $this->upload($foreignCustomer, $order, $this->validPng());

        $response->assertForbidden();
        $this->assertDatabaseCount('payment_proofs', 0);
        $this->assertSame($owner->id, $order->user_id);
    }

    public function test_a_repeated_submission_is_idempotent(): void
    {
        Storage::fake('private');
        [$customer, $order] = $this->makeOrder();
        $file = $this->validPng('receipt.png');

        $first = $this->upload($customer, $order, $file);
        $second = $this->upload($customer, $order, $this->validPng('receipt-again.png'));

        $first->assertCreated();
        $second->assertCreated();
        $this->assertDatabaseCount('payment_proofs', 1);
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, count(Storage::disk('private')->allFiles('payment-proofs')));
    }

    /** @return array{User, Order} */
    private function makeOrder(): array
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

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'MANUAL',
            'method' => 'BANK_TRANSFER',
            'status' => PaymentStatus::Pending,
            'amount' => 100000,
            'currency' => 'IDR',
        ]);

        return [$customer, $order];
    }

    private function upload(User $customer, Order $order, UploadedFile $file): TestResponse
    {
        return $this->withToken($customer->createToken('payment-proof-test')->plainTextToken)
            ->withHeader('Accept', 'application/json')
            ->post("/api/v1/orders/{$order->id}/payment/proof", ['proof' => $file]);
    }

    private function validPng(string $name = 'receipt.png'): UploadedFile
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);

        return UploadedFile::fake()->createWithContent($name, $contents);
    }
}
