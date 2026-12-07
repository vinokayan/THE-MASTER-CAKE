<?php

namespace App\Http\Controllers\Api;

use App\Domain\Order\Models\Order;
use App\Domain\Order\Services\OrderQueryService;
use App\Domain\Order\Services\OrderService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\OrderTrackingResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, OrderService $orderService): JsonResponse
    {
        Gate::authorize('create', Order::class);

        return (new OrderResource($orderService->createFromCart($request->user(), $request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function index(Request $request, OrderQueryService $orderQueries): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);

        return OrderResource::collection($orderQueries->historyForUser($request->user()));
    }

    public function show(Request $request, Order $order, OrderQueryService $orderQueries): OrderResource
    {
        $order = $orderQueries->detailForUser($request->user(), $order->getKey());
        Gate::authorize('view', $order);

        return new OrderResource($order);
    }

    public function status(Request $request, Order $order, OrderQueryService $orderQueries): OrderTrackingResource
    {
        $order = $orderQueries->detailForUser($request->user(), $order->getKey());
        Gate::authorize('view', $order);

        return new OrderTrackingResource($order);
    }
}
