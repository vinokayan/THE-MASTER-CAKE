<?php

namespace App\Http\Controllers\Api;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Services\PaymentLifecycleService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\SubmitPaymentProofRequest;
use Illuminate\Http\JsonResponse;

class PaymentProofController extends Controller
{
    public function store(
        SubmitPaymentProofRequest $request,
        Order $order,
        PaymentLifecycleService $paymentLifecycle,
    ): JsonResponse {
        abort_unless($request->user()->getKey() === $order->user_id, 403);

        $payment = $order->payments()->latest('id')->firstOrFail();
        $proof = $paymentLifecycle->submitProof($payment, $request->user(), $request->file('proof'));

        return response()->json([
            'data' => [
                'id' => $proof->getKey(),
                'payment_id' => $proof->payment_id,
                'disk' => $proof->disk,
                'mime_type' => $proof->mime_type,
                'size_bytes' => $proof->size_bytes,
                'checksum' => $proof->checksum,
                'created_at' => $proof->created_at?->toISOString(),
            ],
        ], 201);
    }
}
