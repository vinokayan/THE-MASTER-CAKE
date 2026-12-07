<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleAndAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() && config('bakery.initial_admin.password') === 'ChangeMe123!') {
            throw new LogicException('INITIAL_ADMIN_PASSWORD must be set to a unique secret in production.');
        }

        $permissions = [
            'dashboard.view',
            'catalog.manage',
            'inventory.manage',
            'orders.view',
            'orders.manage',
            'payments.verify',
            'production.manage',
            'deliveries.manage',
            'reports.view',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $rolePermissions = [
            'customer' => [],
            'admin' => $permissions,
            'catalog_manager' => ['catalog.manage'],
            'inventory_manager' => ['inventory.manage'],
            'order_manager' => ['dashboard.view', 'orders.view', 'orders.manage'],
            'payment_verifier' => ['orders.view', 'payments.verify'],
            'production_staff' => ['orders.view', 'production.manage'],
            'delivery_staff' => ['orders.view', 'deliveries.manage'],
            'report_viewer' => ['dashboard.view', 'reports.view'],
        ];

        foreach ($rolePermissions as $roleName => $assignedPermissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($assignedPermissions);
        }

        $admin = User::query()->firstOrCreate(
            ['email' => config('bakery.initial_admin.email')],
            [
                'name' => config('bakery.initial_admin.name'),
                'password' => Hash::make(config('bakery.initial_admin.password')),
                'is_active' => true,
            ],
        );

        $admin->syncRoles(['admin']);
    }
}
