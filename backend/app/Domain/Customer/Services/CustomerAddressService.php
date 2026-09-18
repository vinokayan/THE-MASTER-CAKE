<?php

namespace App\Domain\Customer\Services;

use App\Domain\Customer\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CustomerAddressService
{
    /** @return Collection<int, CustomerAddress> */
    public function listForUser(User $user): Collection
    {
        return CustomerAddress::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
    }

    public function findForUser(User $user, CustomerAddress $address): CustomerAddress
    {
        return CustomerAddress::query()
            ->where('user_id', $user->getKey())
            ->findOrFail($address->getKey());
    }

    public function createForUser(User $user, array $attributes): CustomerAddress
    {
        return DB::transaction(function () use ($user, $attributes): CustomerAddress {
            $this->lockUser($user);

            $hasAddresses = CustomerAddress::query()
                ->where('user_id', $user->getKey())
                ->exists();
            $makeDefault = ! $hasAddresses || (bool) ($attributes['is_default'] ?? false);

            if ($makeDefault) {
                $this->clearDefaultForUser($user);
            }

            unset($attributes['user_id'], $attributes['is_default']);

            return CustomerAddress::query()->create([
                ...$attributes,
                'user_id' => $user->getKey(),
                'is_default' => $makeDefault,
            ]);
        });
    }

    public function updateForUser(User $user, CustomerAddress $address, array $attributes): CustomerAddress
    {
        return DB::transaction(function () use ($user, $address, $attributes): CustomerAddress {
            $this->lockUser($user);
            $ownedAddress = $this->lockOwnedAddress($user, $address);

            unset($attributes['user_id'], $attributes['is_default']);
            $ownedAddress->update($attributes);

            return $ownedAddress->refresh();
        });
    }

    public function deleteForUser(User $user, CustomerAddress $address): void
    {
        DB::transaction(function () use ($user, $address): void {
            $this->lockUser($user);
            $ownedAddress = $this->lockOwnedAddress($user, $address);
            $wasDefault = $ownedAddress->is_default;

            $ownedAddress->delete();

            if ($wasDefault) {
                $nextAddress = CustomerAddress::query()
                    ->where('user_id', $user->getKey())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                $nextAddress?->update(['is_default' => true]);
            }
        });
    }

    public function setDefaultForUser(User $user, CustomerAddress $address): CustomerAddress
    {
        return DB::transaction(function () use ($user, $address): CustomerAddress {
            $this->lockUser($user);
            $ownedAddress = $this->lockOwnedAddress($user, $address);

            $this->clearDefaultForUser($user, $ownedAddress->getKey());

            if (! $ownedAddress->is_default) {
                $ownedAddress->update(['is_default' => true]);
            }

            return $ownedAddress->refresh();
        });
    }

    private function lockUser(User $user): void
    {
        User::query()->lockForUpdate()->findOrFail($user->getKey());
    }

    private function lockOwnedAddress(User $user, CustomerAddress $address): CustomerAddress
    {
        return CustomerAddress::query()
            ->where('user_id', $user->getKey())
            ->lockForUpdate()
            ->findOrFail($address->getKey());
    }

    private function clearDefaultForUser(User $user, ?int $exceptAddressId = null): void
    {
        CustomerAddress::query()
            ->where('user_id', $user->getKey())
            ->when($exceptAddressId !== null, fn ($query) => $query->whereKeyNot($exceptAddressId))
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }
}
