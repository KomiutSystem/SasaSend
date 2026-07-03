<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The SasaSend platform staff account (super-admin, provider_id = null).
 * This is who signs in at the platform console (/login) and provisions
 * each courier tenant's admin — tenants never self-register their admins.
 *
 * Local default password is 'password'; override via PLATFORM_ADMIN_EMAIL /
 * PLATFORM_ADMIN_PASSWORD env before seeding in any shared environment.
 *
 * Idempotent. Run standalone:  php artisan db:seed --class=PlatformAdminSeeder
 */
class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $email = env('PLATFORM_ADMIN_EMAIL', 'admin@sasasend.app');

        $admin = User::firstOrCreate(
            ['email' => $email],
            [
                'name'        => 'SasaSend Platform Admin',
                'provider_id' => null, // platform staff — no tenant
                'password'    => Hash::make(env('PLATFORM_ADMIN_PASSWORD', 'password')),
                'status'      => User::STATUS_ACTIVE,
            ],
        );

        if (! $admin->hasRole('super-admin')) {
            $admin->assignRole('super-admin');
        }

        $this->command?->info("Platform admin ready: {$email}");
    }
}
