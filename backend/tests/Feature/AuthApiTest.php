<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_register(): void
    {
        $this->seed(RoleAndAdminSeeder::class);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test Customer',
            'email' => 'customer@example.test',
            'phone' => '08123456789',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('message', 'Registration successful.')
            ->assertJsonPath('data.user.name', 'Test Customer')
            ->assertJsonPath('data.user.email', 'customer@example.test')
            ->assertJsonPath('data.user.roles.0', 'customer')
            ->assertJsonStructure([
                'message',
                'data' => [
                    'user' => ['id', 'name', 'email', 'phone', 'is_active', 'roles'],
                    'token',
                ],
            ]);

        $user = User::query()->where('email', 'customer@example.test')->firstOrFail();

        $this->assertTrue($user->hasRole('customer'));
        $this->assertDatabaseHas('carts', ['user_id' => $user->id]);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_a_user_can_login(): void
    {
        $user = User::factory()->create([
            'email' => 'customer@example.test',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Password123!',
            'device_name' => 'feature-test',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Login successful.')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'user' => ['id', 'name', 'email', 'phone', 'is_active', 'roles'],
                    'token',
                ],
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_an_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('feature-test');

        $response = $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/auth/logout');

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Logout successful.')
            ->assertJsonPath('data', null);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
    }

    public function test_an_authenticated_user_can_view_their_current_profile(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('feature-test');

        $response = $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/auth/me');

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Authenticated user retrieved successfully.')
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonStructure([
                'message',
                'data' => ['id', 'name', 'email', 'phone', 'is_active', 'roles'],
            ]);
    }

    public function test_an_expired_token_is_rejected(): void
    {
        config(['sanctum.expiration' => 1]);
        $user = User::factory()->create();
        $token = $user->createToken('expired-token-test');
        $token->accessToken->forceFill(['created_at' => now()->subMinutes(2)])->save();

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_an_inactive_user_cannot_use_an_existing_token(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $token = $user->createToken('inactive-user-test');
        $user->update(['is_active' => false]);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertExactJson(['message' => 'Your account is inactive.']);
    }

    public function test_login_is_throttled_after_five_attempts_per_email_and_ip_address(): void
    {
        $user = User::factory()->create([
            'email' => 'throttle@example.test',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'incorrect-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Password123!',
        ])->assertTooManyRequests();
    }
}
