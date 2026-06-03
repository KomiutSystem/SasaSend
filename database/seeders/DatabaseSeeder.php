<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Foundation seeds the V1 roles. Feature modules add their own seeders
     * and chain them here via additional $this->call(...) entries.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            DemoSeeder::class,
        ]);
    }
}
