<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the V1 roles (web guard). Authorization is ROLE-BASED for V1 —
 * there are no granular permissions; policies check roles directly.
 */
class RoleSeeder extends Seeder
{
    public const ROLES = [
        'super-admin',    // platform staff; provider_id = null
        'provider-admin', // manages their provider (sees all branches/tills)
        'manager',        // runs one branch/route; sees only that branch's till payments
        'agent',          // staffs a pickup point
        'rider',          // last-mile delivery
    ];

    public function run(): void
    {
        // Ensure spatie's cached roles/permissions are fresh.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
