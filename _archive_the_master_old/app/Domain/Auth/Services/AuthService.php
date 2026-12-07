<?php

namespace App\Domain\Auth\Services;

use App\Domain\Cart\Models\Cart;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    /** @return array{user: User, token: string} */
    public function register(array $attributes): array
    {
        return DB::transaction(function () use ($attributes): array {
            $user = User::query()->create([
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'phone' => $attributes['phone'] ?? null,
                'password' => $attributes['password'],
                'is_active' => true,
            ]);

            $user->assignRole('customer');
            Cart::query()->create(['user_id' => $user->id]);

            return ['user' => $user->load('roles'), 'token' => $user->createToken('api')->plainTextToken];
        });
    }

    /** @return array{user: User, token: string} */
    public function login(string $email, string $password, ?string $deviceName = null): array
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($password, $user->password) || ! $user->is_active) {
            throw ValidationException::withMessages(['email' => ['The provided credentials are invalid.']]);
        }

        return [
            'user' => $user->load('roles'),
            'token' => $user->createToken($deviceName ?: 'api')->plainTextToken,
        ];
    }

    public function logout(User $user, ?string $tokenId = null): void
    {
        if ($tokenId !== null) {
            $user->tokens()->whereKey($tokenId)->delete();

            return;
        }

        $user->currentAccessToken()?->delete();
    }
}
