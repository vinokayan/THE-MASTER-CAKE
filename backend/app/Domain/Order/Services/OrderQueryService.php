<?php

namespace App\Domain\Order\Services;

use App\Domain\Order\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class OrderQueryService
{
    private const RELATIONS = ['items.addons', 'payments', 'delivery'];

    public function historyForUser(User $user): LengthAwarePaginator
    {
        return $this->queryForUser($user)
            ->with(self::RELATIONS)
            ->latest()
            ->paginate(15);
    }

    public function detailForUser(User $user, int $orderId): Order
    {
        return $this->queryForUser($user)
            ->with(self::RELATIONS)
            ->findOrFail($orderId);
    }

    private function queryForUser(User $user): Builder
    {
        return Order::query()->where('user_id', $user->id);
    }
}
