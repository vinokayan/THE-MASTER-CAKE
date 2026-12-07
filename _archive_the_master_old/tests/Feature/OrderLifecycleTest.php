<?php

namespace Tests\Feature;

use App\Domain\Order\Models\Order;
use App\Domain\Order\Services\OrderStatusTransitionService;
use App\Domain\Shared\Enums\DeliveryMethod;
use App\Domain\Shared\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_allows_the_approved_order_lifecycle(): void
    {
        $order = $this->makeOrder();
        $service = app(OrderStatusTransitionService::class);

        foreach ([
            OrderStatus::WaitingConfirmation,
            OrderStatus::Paid,
            OrderStatus::Processing,
            OrderStatus::Ready,
            OrderStatus::Completed,
        ] as $targetStatus) {
            $order = $service->transition($order, $targetStatus);
            $this->assertSame($targetStatus, $order->status);
        }

        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->completed_at);
    }

    public function test_it_rejects_an_invalid_order_transition(): void
    {
        $this->expectException(LogicException::class);

        app(OrderStatusTransitionService::class)->transition($this->makeOrder(), OrderStatus::Completed);
    }

    private function makeOrder(): Order
    {
        $user = User::factory()->create();

        return Order::query()->create([
            'user_id' => $user->id,
            'order_number' => 'TMB-20260907-0001',
            'status' => OrderStatus::PendingPayment,
            'delivery_method' => DeliveryMethod::Pickup,
            'currency' => 'IDR',
            'subtotal_amount' => 100000,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 100000,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone' => '08123456789',
        ]);
    }
}
