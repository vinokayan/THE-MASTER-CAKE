<?php

use App\Http\Controllers\Api\Admin\PaymentVerificationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CustomerAddressController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentInstructionController;
use App\Http\Controllers\Api\PaymentProofController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::get('/categories', [CatalogController::class, 'categories']);
    Route::get('/products', [CatalogController::class, 'index']);
    Route::get('/products/{slug}', [CatalogController::class, 'show']);

    Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        Route::get('/addresses', [CustomerAddressController::class, 'index']);
        Route::post('/addresses', [CustomerAddressController::class, 'store']);
        Route::get('/addresses/{address}', [CustomerAddressController::class, 'show']);
        Route::patch('/addresses/{address}', [CustomerAddressController::class, 'update']);
        Route::delete('/addresses/{address}', [CustomerAddressController::class, 'destroy']);
        Route::patch('/addresses/{address}/default', [CustomerAddressController::class, 'setDefault']);

        Route::get('/cart', [CartController::class, 'show']);
        Route::post('/cart/items', [CartController::class, 'store']);
        Route::patch('/cart/items/{cartItem}', [CartController::class, 'update']);
        Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy']);

        Route::post('/orders', [OrderController::class, 'store']);
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{order}/status', [OrderController::class, 'status']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);
        Route::get('/orders/{order}/payment/instructions', PaymentInstructionController::class);
        Route::post('/orders/{order}/payment/proof', [PaymentProofController::class, 'store'])
            ->middleware('throttle:payment-proof');

        Route::post('/admin/payments/{payment}/verify', PaymentVerificationController::class)
            ->middleware('permission:payments.verify');
    });
});
