<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'view tree map',
            'view validated tree',
            'view unvalidated tree',
            'create tree',
            'edit tree',
            'edit own unvalidated tree',
            'validate tree',
            'delete tree',
            'delete own unvalidated tree',
            'view validated measurement',
            'view unvalidated measurement',
            'create measurement',
            'edit measurement',
            'edit own unvalidated measurement',
            'validate measurement',
            'override measurement',
            'delete measurement',
            'delete own unvalidated measurement',
            'access user panel',
            'view user dashboard',
            'access admin panel',
            'view admin dashboard',
            'access expert panel',
            'view expert dashboard',
            'view users',
            'create user',
            'edit user',
            'delete user',
            'view trust levels',
            'create trust level',
            'edit trust level',
            'delete trust level',
            'view tree species',
            'create tree species',
            'edit tree species',
            'delete tree species',
            'view permissions',
            'create permission',
            'edit permission',
            'delete permission',
            'view roles',
            'create role',
            'edit role',
            'delete role',
        ];

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        // Refresh permission cache so role syncing picks up newly created permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Create or update system roles idempotently
        $guestRole = Role::firstOrCreate(['name' => 'Guest', 'guard_name' => 'web']);
        $guestRole->syncPermissions([
            'view tree map',
            'view validated tree',
            'view validated measurement',
        ]);

        // Citizens participate in community/peer reviews once their Winnow trust score qualifies (`validate measurement`),
        // while Winnow remains the Governance Authority for task-level eligibility.
        $userRole = Role::firstOrCreate(['name' => 'User', 'guard_name' => 'web']);
        $userRole->syncPermissions([
            'view tree map',
            'view validated tree',
            'view unvalidated tree',
            'create tree',
            'edit own unvalidated tree',
            'delete own unvalidated tree',
            'view validated measurement',
            'view unvalidated measurement',
            'create measurement',
            'edit own unvalidated measurement',
            'validate measurement',
            'delete own unvalidated measurement',
            'access user panel',
            'view user dashboard',
        ]);

        $expertRole = Role::firstOrCreate(['name' => 'Expert', 'guard_name' => 'web']);
        $expertRole->syncPermissions([
            'view tree map',
            'view validated tree',
            'view unvalidated tree',
            'create tree',
            'edit tree',
            'validate tree',
            'delete tree',
            'view validated measurement',
            'view unvalidated measurement',
            'create measurement',
            'edit measurement',
            'validate measurement',
            'delete measurement',
            'access user panel',
            'view user dashboard',
            'access expert panel',
            'view expert dashboard',
            'view tree species',
            'create tree species',
            'edit tree species',
            'delete tree species',
        ]);

        // Pure Admins use administrative overrides (`override measurement`) instead of regular community voting.
        $adminRole = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions([
            'view tree map',
            'view validated tree',
            'view unvalidated tree',
            'create tree',
            'edit own unvalidated tree',
            'delete own unvalidated tree',
            'view validated measurement',
            'view unvalidated measurement',
            'create measurement',
            'edit own unvalidated measurement',
            'override measurement',
            'delete own unvalidated measurement',
            'access user panel',
            'view user dashboard',
            'access admin panel',
            'view admin dashboard',
            'view users',
            'create user',
            'edit user',
            'delete user',
            'view roles',
            'create role',
            'edit role',
            'delete role',
            'view permissions',
            'create permission',
            'edit permission',
            'delete permission',
        ]);

        // Super Admin receives all permissions implicitly via Gate::before in AppServiceProvider
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
    }
}
