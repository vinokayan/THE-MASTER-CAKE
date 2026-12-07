<?php

namespace App\Http\Controllers\Api;

use App\Domain\Cart\Models\CartItem;
use App\Domain\Cart\Services\CartService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cart\AddCartItemRequest;
use App\Http\Requests\Cart\UpdateCartItemRequest;
use App\Http\Resources\CartResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function show(Request $request, CartService $cartService): JsonResponse
    {
        return (new CartResource($cartService->getForUser($request->user())))->response()->setStatusCode(200);
    }

    public function store(AddCartItemRequest $request, CartService $cartService): CartResource
    {
        return new CartResource($cartService->addItem($request->user(), $request->validated()));
    }

    public function update(UpdateCartItemRequest $request, CartItem $cartItem, CartService $cartService): CartResource
    {
        return new CartResource($cartService->updateItem(
            $request->user(),
            $cartItem,
            (int) $request->validated('quantity'),
        ));
    }

    public function destroy(Request $request, CartItem $cartItem, CartService $cartService): CartResource
    {
        return new CartResource($cartService->removeItem($request->user(), $cartItem));
    }
}
