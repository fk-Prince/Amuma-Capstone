<?php

namespace Database\Seeders;

use App\Models\Bed;
use App\Models\Branch;
use App\Models\BranchContract;
use App\Models\Category;
use App\Models\Plan;
use App\Models\Room;
use App\Models\Service;
use App\Service\BranchSetupService;
use Illuminate\Database\Seeder;

class BranchSetupSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoomSeeder::class,
            BedSeeder::class,
            BranchContractSeeder::class,
            ServiceSeeder::class,
            EmployeeSeeder::class,
            NurseSeeder::class,
        ]);

        $visitedAt = now()->toDateTimeString();

        foreach (Branch::with('subscriptionLink.subscription')->get() as $branch) {
            $planCode = $branch->subscriptionLink?->effectivePlan()?->plan_code;
            $hasHomecare = Plan::covers($planCode, Plan::CODE_HOMECARE);
            $hasFacility = Plan::covers($planCode, Plan::CODE_FACILITY);

            $this->ensureService($branch, $hasHomecare, $hasFacility);
            $this->ensureRoomAndBed($branch, $hasFacility);
            $this->ensureCarePlans($branch, $hasHomecare, $hasFacility);
            $this->markSetupPagesVisited($branch, $visitedAt);

            app(BranchSetupService::class)->status($branch);
        }
    }

    private function ensureService(Branch $branch, bool $hasHomecare, bool $hasFacility): void
    {
        if ((!$hasHomecare && !$hasFacility) || $branch->services()->exists()) {
            return;
        }

        $isHomecare = $hasHomecare;
        $category = Category::firstOrCreate([
            'branch_id' => $branch->branch_id,
            'category_name' => $isHomecare ? 'Homecare Services' : 'Facility Care',
        ]);

        Service::updateOrCreate(
            [
                'branch_id' => $branch->branch_id,
                'service_name' => $isHomecare ? 'Personal Care Support' : 'In-Facility Nursing Care',
            ],
            [
                'category_id' => $category->category_id,
                'description' => $isHomecare
                    ? 'Personal care and daily living support provided by a qualified caregiver.'
                    : 'Routine nursing support and patient monitoring during a facility stay.',
                'price' => $isHomecare ? 350.00 : 750.00,
                'maximum_duration' => '01:00:00',
                'is_available' => true,
                'performed_by' => $isHomecare ? 'caregiver' : 'nurse',
                'type' => $isHomecare ? 'online' : 'facility',
            ]
        );
    }

    private function ensureRoomAndBed(Branch $branch, bool $hasFacility): void
    {
        if (!$hasFacility || $branch->rooms()->whereHas('beds')->exists()) {
            return;
        }

        $room = $branch->rooms()->first();

        if (!$room) {
            $room = Room::create([
                'branch_id' => $branch->branch_id,
                'room_no' => 'C101',
                'floor' => '1st',
                'room_type' => 'Common',
                'capacity' => 1,
                'status' => 'Available',
            ]);
        }

        if (!$room->beds()->exists()) {
            Bed::create([
                'room_id' => $room->room_id,
                'bed_no' => 'B1',
                'status' => Bed::STATUS_AVAILABLE,
            ]);
        }
    }

    private function ensureCarePlans(Branch $branch, bool $hasHomecare, bool $hasFacility): void
    {
        if ($hasHomecare && !$branch->contracts()
            ->where('category', BranchContract::CAREGORY_HOMECARE)
            ->where('is_active', true)
            ->exists()) {
            BranchContract::create([
                'branch_id' => $branch->branch_id,
                'category' => BranchContract::CAREGORY_HOMECARE,
                'accommodation_type' => BranchContract::ACCOMMODATION_TYPE_ADL,
                'price' => 350.00,
                'billing_cycle' => BranchContract::BILLING_CYCLE_HOURLY,
                'description' => 'Hourly support with personal care and daily living activities.',
                'activities' => BranchContract::ADL_ACTIVITIES,
                'is_active' => true,
            ]);
        }

        if ($hasFacility && !$branch->contracts()
            ->where('category', BranchContract::CAREGORY_FACILITY)
            ->where('is_active', true)
            ->exists()) {
            BranchContract::create([
                'branch_id' => $branch->branch_id,
                'category' => BranchContract::CAREGORY_FACILITY,
                'accommodation_type' => BranchContract::ACCOMMODATION_TYPE_COMMON,
                'price' => 1500.00,
                'billing_cycle' => BranchContract::BILLING_CYCLE_MONTHLY,
                'description' => 'Shared accommodation with routine care and nursing monitoring.',
                'is_active' => true,
            ]);
        }
    }

    private function markSetupPagesVisited(Branch $branch, string $visitedAt): void
    {
        $settings = $branch->settings ?? [];
        $visits = $settings['setup_visits'] ?? [];

        foreach (['details', 'operations', 'subscription'] as $step) {
            if (empty($visits[$step])) {
                $visits[$step] = $visitedAt;
            }
        }

        $settings['setup_visits'] = $visits;
        $branch->settings = $settings;
        $branch->save();
    }
}