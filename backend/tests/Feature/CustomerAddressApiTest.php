<?php

namespace Tests\Feature;

use App\Domain\Customer\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CustomerAddressApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_users_cannot_access_addresses(): void
    {
        $this->getJson('/api/v1/addresses')->assertUnauthorized();
    }

    public function test_a_customer_can_create_list_view_update_and_delete_an_address(): void
    {
        $customer = User::factory()->create();
        $foreignUser = User::factory()->create();

        $created = $this->asUser($customer)->postJson('/api/v1/addresses', [
            ...$this->validAddress(),
            'user_id' => $foreignUser->id,
            'is_default' => false,
        ]);

        $created
            ->assertCreated()
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonPath('data.label', 'Home')
            ->assertJsonPath('data.is_default', true);

        $address = CustomerAddress::query()->firstOrFail();
        $this->assertSame($customer->id, $address->user_id);

        $this->asUser($customer)->getJson('/api/v1/addresses')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $address->id);

        $this->asUser($customer)->getJson("/api/v1/addresses/{$address->id}")
            ->assertOk()
            ->assertJsonPath('data.address_line', 'Jl. Mawar No. 1');

        $this->asUser($customer)->patchJson("/api/v1/addresses/{$address->id}", [
            'label' => 'Main Home',
            'address_line' => 'Jl. Mawar No. 2',
        ])->assertOk()
            ->assertJsonPath('data.label', 'Main Home')
            ->assertJsonPath('data.address_line', 'Jl. Mawar No. 2');

        $this->asUser($customer)->deleteJson("/api/v1/addresses/{$address->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('customer_addresses', ['id' => $address->id]);
    }

    public function test_default_address_switching_and_promotion_are_deterministic(): void
    {
        $customer = User::factory()->create();

        $firstId = $this->createAddress($customer, $this->validAddress(['label' => 'First']))
            ->json('data.id');
        $secondId = $this->createAddress($customer, $this->validAddress(['label' => 'Second']))
            ->json('data.id');

        $this->assertDatabaseHas('customer_addresses', ['id' => $firstId, 'is_default' => true]);
        $this->assertDatabaseHas('customer_addresses', ['id' => $secondId, 'is_default' => false]);

        $this->asUser($customer)->patchJson("/api/v1/addresses/{$secondId}/default")
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('customer_addresses', ['id' => $firstId, 'is_default' => false]);
        $this->assertDatabaseHas('customer_addresses', ['id' => $secondId, 'is_default' => true]);
        $this->assertSame(1, CustomerAddress::query()->where('user_id', $customer->id)->where('is_default', true)->count());

        $thirdId = $this->createAddress($customer, $this->validAddress([
            'label' => 'Third',
            'is_default' => true,
        ]))->json('data.id');

        $this->assertDatabaseHas('customer_addresses', ['id' => $thirdId, 'is_default' => true]);
        $this->assertSame(1, CustomerAddress::query()->where('user_id', $customer->id)->where('is_default', true)->count());

        $this->asUser($customer)->deleteJson("/api/v1/addresses/{$thirdId}")->assertNoContent();

        $this->assertDatabaseHas('customer_addresses', ['id' => $firstId, 'is_default' => true]);
        $this->assertDatabaseHas('customer_addresses', ['id' => $secondId, 'is_default' => false]);
    }

    public function test_foreign_addresses_are_hidden_from_all_owner_scoped_operations(): void
    {
        $owner = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $ownedAddress = CustomerAddress::query()->create([
            ...$this->validAddress(),
            'user_id' => $owner->id,
            'is_default' => true,
        ]);

        $this->asUser($otherCustomer)->getJson('/api/v1/addresses')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->asUser($otherCustomer)->getJson("/api/v1/addresses/{$ownedAddress->id}")
            ->assertNotFound();
        $this->asUser($otherCustomer)->patchJson("/api/v1/addresses/{$ownedAddress->id}", ['label' => 'Stolen'])
            ->assertNotFound();
        $this->asUser($otherCustomer)->patchJson("/api/v1/addresses/{$ownedAddress->id}/default")
            ->assertNotFound();
        $this->asUser($otherCustomer)->deleteJson("/api/v1/addresses/{$ownedAddress->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $ownedAddress->id,
            'user_id' => $owner->id,
            'label' => 'Home',
            'is_default' => true,
        ]);
    }

    public function test_address_validation_rejects_invalid_coordinates_and_missing_pairs(): void
    {
        $customer = User::factory()->create();

        $this->asUser($customer)->postJson('/api/v1/addresses', [
            ...$this->validAddress(),
            'latitude' => 91,
            'longitude' => 181,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);

        $missingLongitude = $this->validAddress(['latitude' => -6.2000000]);
        unset($missingLongitude['longitude']);

        $this->asUser($customer)->postJson('/api/v1/addresses', $missingLongitude)->assertUnprocessable()
            ->assertJsonValidationErrors('longitude');

        $this->assertDatabaseCount('customer_addresses', 0);
    }

    private function createAddress(User $user, array $attributes): TestResponse
    {
        return $this->asUser($user)->postJson('/api/v1/addresses', $attributes)->assertCreated();
    }

    private function asUser(User $user): static
    {
        return $this->withToken($user->createToken('customer-address-test')->plainTextToken);
    }

    private function validAddress(array $overrides = []): array
    {
        return [
            'label' => 'Home',
            'recipient_name' => 'Customer Test',
            'phone' => '08123456789',
            'address_line' => 'Jl. Mawar No. 1',
            'district' => 'Menteng',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'postal_code' => '10310',
            'latitude' => -6.1944000,
            'longitude' => 106.8229000,
            ...$overrides,
        ];
    }
}
