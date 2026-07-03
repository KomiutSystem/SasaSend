<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Provider;
use App\Models\Till;
use App\Models\TillPayment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Seeds a branch network (branches → managers → M-Pesa tills) for tenants,
 * plus a few days of sample till payments so the dashboards show data locally.
 *
 * PLATFORM-GENERIC: the structure works for any courier. Client networks are
 * pure DATA below — add a tenant's real branches to NETWORKS when onboarding
 * them; nothing in the platform code is client-specific.
 *
 * Idempotent. Run standalone:  php artisan db:seed --class=BranchNetworkSeeder
 */
class BranchNetworkSeeder extends Seeder
{
    /**
     * provider slug → branch network.
     * Each branch: name, code, till number, manager name + phone.
     */
    private const NETWORKS = [
        // Demo tenant — exercises the feature for local development.
        'demo-courier' => [
            'manager_email_domain' => 'demo-courier.test',
            'branches' => [
                ['name' => 'Westlands', 'code' => 'WLD', 'till' => '5550101', 'manager' => 'Demo Manager One', 'phone' => '0700000001'],
                ['name' => 'CBD',       'code' => 'CBD', 'till' => '5550102', 'manager' => 'Demo Manager Two', 'phone' => '0700000002'],
            ],
        ],

        // Nicco Movers (tenant data) — their real Thika Road routes, from
        // their legacy vehicle-users list.
        'nicco-movers' => [
            'manager_email_domain' => 'niccomovers.co.ke',
            'branches' => [
                ['name' => 'Juja',     'code' => 'JUJA',  'till' => '3020901', 'manager' => 'Wairungu Wairimu', 'phone' => '0721315804'],
                ['name' => 'Nairobi',  'code' => 'NBO',   'till' => '3020897', 'manager' => 'Beth Wanjiku',     'phone' => '0716283467'],
                ['name' => 'Kimbo',    'code' => 'KIMBO', 'till' => '3020911', 'manager' => 'Esther Kariuki',   'phone' => '0721315805'],
                ['name' => 'Githurai', 'code' => 'GIT45', 'till' => '3020899', 'manager' => 'Hellen Mwangi',    'phone' => '0726500112'],
            ],
        ],
    ];

    public function run(): void
    {
        $this->call(RoleSeeder::class);

        foreach (self::NETWORKS as $slug => $network) {
            $provider = Provider::where('slug', $slug)->first();

            if ($provider === null) {
                $this->command?->warn("Provider '{$slug}' not found — skipping its branch network.");

                continue;
            }

            foreach ($network['branches'] as $spec) {
                $this->seedBranch($provider, $spec, $network['manager_email_domain']);
            }
        }

        $this->command?->info('Branch networks, managers, tills and sample payments seeded.');
    }

    /**
     * @param array{name: string, code: string, till: string, manager: string, phone: string} $spec
     */
    private function seedBranch(Provider $provider, array $spec, string $emailDomain): void
    {
        $branch = Branch::withoutGlobalScopes()->firstOrCreate(
            ['provider_id' => $provider->id, 'code' => $spec['code']],
            ['name' => $spec['name'], 'status' => Branch::STATUS_ACTIVE],
        );

        $till = Till::withoutGlobalScopes()->firstOrCreate(
            ['till_number' => $spec['till']],
            [
                'provider_id' => $provider->id,
                'branch_id'   => $branch->id,
                'name'        => "{$spec['name']} stage till",
                'status'      => Till::STATUS_ACTIVE,
            ],
        );

        $email = Str::slug(Str::before($spec['manager'], ' ')).'@'.$emailDomain;

        $manager = User::firstOrCreate(
            ['email' => $email],
            [
                'name'        => $spec['manager'],
                'phone'       => $spec['phone'],
                'provider_id' => $provider->id,
                'branch_id'   => $branch->id,
                'password'    => Hash::make('password'),
                'status'      => User::STATUS_ACTIVE,
            ],
        );

        if (! $manager->hasRole('manager')) {
            $manager->assignRole('manager');
        }

        $this->seedPayments($provider->id, $branch->id, $till);
    }

    /**
     * A few days of realistic C2B takings per till (only when none exist yet,
     * so re-running the seeder never piles up duplicates).
     */
    private function seedPayments(int $providerId, int $branchId, Till $till): void
    {
        $already = TillPayment::withoutGlobalScopes()->where('till_id', $till->id)->exists();

        if ($already) {
            return;
        }

        $names = ['JOHN', 'MARY', 'PETER', 'GRACE', 'SAMUEL', 'FAITH', 'DAVID', 'JANE'];

        // 3 days of takings, 2–4 payments a day, KES 100–450 each.
        for ($day = 0; $day < 3; $day++) {
            $count = random_int(2, 4);

            for ($i = 0; $i < $count; $i++) {
                TillPayment::create([
                    'provider_id'         => $providerId,
                    'till_id'             => $till->id,
                    'branch_id'           => $branchId,
                    'trans_id'            => 'TH'.Str::upper(Str::random(8)),
                    'business_short_code' => $till->till_number,
                    'amount'              => random_int(2, 9) * 5000, // KES 100–450 in minor units
                    'msisdn'              => '2547'.random_int(10000000, 99999999),
                    'payer_name'          => $names[array_rand($names)],
                    'bill_ref'            => null,
                    'paid_at'             => now()->subDays($day)->subMinutes(random_int(5, 600)),
                    'raw'                 => null,
                ]);
            }
        }
    }
}
