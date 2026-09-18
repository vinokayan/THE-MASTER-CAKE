<?php

namespace App\Http\Controllers\Api;

use App\Domain\Order\Models\Order;
use App\Domain\Order\Services\OrderQueryService;
use App\Domain\Payment\Exceptions\PaymentInstructionUnavailableException;
use App\Domain\Payment\Services\PaymentInstructionResolver;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentInstructionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentInstructionController extends Controller
{
    public function __invoke(
        Request $request,
        Order $order,
        OrderQueryService $orderQueries,
        PaymentInstructionResolver $instructionResolver,
    ): PaymentInstructionResource|JsonResponse {
        $order = $orderQueries->detailForUser($request->user(), $order->getKey());
        Gate::authorize('view', $order);

        $payment = $order->payments->sortByDesc('id')->first();
        abort_if($payment === null, 404);

        try {
            return new PaymentInstructionResource($instructionResolver->resolve($order, $payment));
        } catch (PaymentInstructionUnavailableException) {
            return response()->json([
                'message' => 'Payment instructions are unavailable.',
            ], 503);
        }
    }
}
