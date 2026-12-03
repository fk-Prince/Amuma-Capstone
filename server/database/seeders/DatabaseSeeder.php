<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PlatformAdminSeeder::class,
            ModuleSeeder::class,
            PlanSeeder::class,
            BranchSubscriptionSeeder::class,
            BranchSetupSeeder::class,
            DiagnosisCaseSeeder::class,
            ClientSeeder::class,
            // PatientSeeder::class,
        ]);
    }
}