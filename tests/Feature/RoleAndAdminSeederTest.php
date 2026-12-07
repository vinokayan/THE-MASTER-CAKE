<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAndAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_provisions_the_admin_role_permissions_and_initial_admin(): void
    {
        $this->seed(RoleAndAdminSeeder::class);

        $admin = User::query()->where('email', config('bakery.initial_admin.email'))->firstOrFail();

        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue($admin->hasPermissionTo('payments.verify'));
        $this->assertDatabaseCount('roles', 9);
        $this->assertDatabaseCount('permissions', 9);
    }
}
