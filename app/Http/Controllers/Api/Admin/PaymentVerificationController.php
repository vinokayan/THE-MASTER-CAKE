<?php

namespace App\Http\Controllers\Api\Admin;

use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentLifecycleService;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use Illuminate\Http\Request;

class PaymentVerificationController extends Controller
{
    public function __invoke(
        Request $request,
        Payment $payment,
        PaymentLifecycleService $paymentLifecycle,
    ): PaymentResource {
        return new PaymentResource(
            $paymentLifecycle->verifyPayment($payment, $request->user()),
        );
    }
}
