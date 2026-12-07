<?php

namespace Tests\Feature;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Models\Payment;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\OrderStatus;
use App\Domain\Shared\Enums\PaymentStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentInstructionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_instructions_require_authentication_and_order_ownership(): void
    {
        $this->configureManualBankTransfer();
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        [$order] = $this->makePayment($owner);

        $this->getJson("/api/v1/orders/{$order->id}/payment/instructions")
            ->assertUnauthorized();

        $this->withToken($this->tokenFor($otherUser))
            ->getJson("/api/v1/orders/{$order->id}/payment/instructions")
            ->assertNotFound();
    }

    public function test_it_returns_frontend_ready_payment_data_without_sensitive_fields(): void
    {
        $this->configureManualBankTransfer();
        $customer = User::factory()->create();
        [$order, $payment] = $this->makePayment($customer);

        $response = $this->withToken($this->tokenFor($customer))
            ->getJson("/api/v1/orders/{$order->id}/payment/instructions");

        $response
            ->assertOk()
            ->assertJsonPath('data.payment_id', $payment->id)
            ->assertJsonPath('data.provider', 'MANUAL')
            ->assertJsonPath('data.method', 'BANK_TRANSFER')
            ->assertJsonPath('data.display_name', 'Bank Transfer')
            ->assertJsonPath('data.status', PaymentStatus::Pending->value)
            ->assertJsonPath('data.amount', 125000)
            ->assertJsonPath('data.currency', 'IDR')
            ->assertJsonPath('data.order_reference', $order->order_number)
            ->assertJsonPath('data.payment_due_at', $order->payment_due_at->toISOString())
            ->assertJsonPath('data.proof_required', true)
            ->assertJsonPath('data.destination.bank_name', 'Bank Test')
            ->assertJsonPath('data.destination.account_name', 'The Master Bakery')
            ->assertJsonPath('data.actions.can_transfer', true)
            ->assertJsonPath('data.actions.can_upload_proof', true)
            ->assertJsonMissingPath('data.gateway_payload')
            ->assertJsonMissingPath('data.provider_reference')
            ->assertJsonMissingPath('data.reviewed_by')
            ->assertJsonMissingPath('data.proofs')
            ->assertJsonMissingPath('data.disk')
            ->assertJsonMissingPath('data.path')
            ->assertJsonMissingPath('data.checksum');
    }

    public function test_actions_are_derived_from_payment_status(): void
    {
        $this->configureManualBankTransfer();
        $customer = User::factory()->create();
        $expectations = [
            PaymentStatus::Pending->value => [true, true, false, false, false],
            PaymentStatus::Submitted->value => [false, false, true, false, false],
            PaymentStatus::Rejected->value => [true, true, false, false, false],
            PaymentStatus::Verified->value => [false, false, false, true, false],
            PaymentStatus::Expired->value => [false, false, false, false, true],
        ];

        foreach ($expectations as $status => [$canTransfer, $canUpload, $awaiting, $completed, $expired]) {
            [$order] = $this->makePayment($customer, PaymentStatus::from($status));

            $this->withToken($this->tokenFor($customer))
                ->getJson("/api/v1/orders/{$order->id}/payment/instructions")
                ->assertOk()
                ->assertJsonPath('data.status', $status)
                ->assertJsonPath('data.actions.can_transfer', $canTransfer)
                ->assertJsonPath('data.actions.can_upload_proof', $canUpload)
                ->assertJsonPath('data.actions.awaiting_verification', $awaiting)
                ->assertJsonPath('data.actions.completed', $completed)
                ->assertJsonPath('data.actions.expired', $expired);
        }
    }

    public function test_missing_payment_configuration_fails_closed(): void
    {
        $this->configureManualBankTransfer(['account_number' => null]);
        $customer = User::factory()->create();
        [$order] = $this->makePayment($customer);

        $this->withToken($this->tokenFor($customer))
            ->getJson("/api/v1/orders/{$order->id}/payment/instructions")
            ->assertStatus(503)
            ->assertExactJson(['message' => 'Payment instructions are unavailable.']);
    }

    public function test_unknown_payment_method_is_rejected_without_instructions(): void
    {
        $this->configureManualBankTransfer();
        $customer = User::factory()->create();
        [$order] = $this->makePayment($customer, method: 'CRYPTO');

        $this->withToken($this->tokenFor($customer))
            ->getJson("/api/v1/orders/{$order->id}/payment/instructions")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_method')
            ->assertJsonMissingPath('data.destination');
    }

    public function test_account_number_is_preserved_as_a_string(): void
    {
        $this->configureManualBankTransfer(['account_number' => '001234500']);
        $customer = User::factory()->create();
        [$order] = $this->makePayment($customer);

        $response = $this->withToken($this->tokenFor($customer))
            ->getJson("/api/v1/orders/{$order->id}/payment/instructions")
            ->assertOk()
            ->assertJsonPath('data.destination.account_number', '001234500');

        $this->assertIsString($response->json('data.destination.account_number'));
    }

    /** @return array{Order, Payment} */
    private function makePayment(
        User $customer,
        PaymentStatus $status = PaymentStatus::Pending,
        string $method = 'BANK_TRANSFER',
    ): array {
        $orderStatus = match ($status) {
            PaymentStatus::Submitted, PaymentStatus::Rejected => OrderStatus::WaitingConfirmation,
            PaymentStatus::Verified => OrderStatus::Paid,
            default => OrderStatus::PendingPayment,
        };

        $order = Order::query()->create([
            'user_id' => $customer->id,
            'order_number' => 'TMB-'.uniqid(),
            'status' => $orderStatus,
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 125000,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 125000,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => '08123456789',
            'payment_due_at' => now()->addDay(),
        ]);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'MANUAL',
            'method' => $method,
            'status' => $status,
            'amount' => 125000,
            'currency' => 'IDR',
            'gateway_payload' => ['secret' => 'must-not-be-exposed'],
        ]);

        return [$order, $payment];
    }

    private function configureManualBankTransfer(array $overrides = []): void
    {
        config([
            'payment.manual_bank_transfer' => array_replace([
                'enabled' => true,
                'provider' => 'MANUAL',
                'method' => 'BANK_TRANSFER',
                'display_name' => 'Bank Transfer',
                'bank_name' => 'Bank Test',
                'account_name' => 'The Master Bakery',
                'account_number' => '0001234567',
                'instructions' => [
                    'Transfer the exact amount.',
                    'Use the order number as reference.',
                    'Upload proof before the deadline.',
                ],
            ], $overrides),
        ]);
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('payment-instruction-test')->plainTextToken;
    }
}
