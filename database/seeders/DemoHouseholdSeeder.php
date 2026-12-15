<?php

namespace Database\Seeders;

use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoHouseholdSeeder extends Seeder
{
    public const FIRST_HOUSE_NUMBER = 9000;

    public const HOUSEHOLD_COUNT = 100;

    public const RESIDENT_COUNT = 300;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        DB::transaction(function (): void {
            $purokNames = array_map(fn (int $number): string => 'Purok '.$number, range(1, 8));
            $puroks = Purok::query()->whereIn('name', $purokNames)->orderBy('id')->lockForUpdate()->get();

            if ($puroks->count() !== count($purokNames)) {
                throw new RuntimeException('Register Puroks 1 through 8 before adding the demo households.');
            }

            $numberRange = [sprintf('HH-%04d', self::FIRST_HOUSE_NUMBER), sprintf('HH-%04d', self::FIRST_HOUSE_NUMBER + self::HOUSEHOLD_COUNT - 1)];
            if (Household::query()->whereBetween('household_no', $numberRange)->orWhereBetween('review_number', $numberRange)->exists()) {
                throw new RuntimeException('Demo household numbers HH-9000 through HH-9099 are already in use.');
            }

            $householdPuroks = $puroks->all();
            while (count($householdPuroks) < self::HOUSEHOLD_COUNT) {
                $householdPuroks[] = $puroks->random();
            }
            shuffle($householdPuroks);

            $residentCounts = array_fill(0, self::HOUSEHOLD_COUNT, 1);
            for ($remaining = self::RESIDENT_COUNT - self::HOUSEHOLD_COUNT; $remaining > 0; $remaining--) {
                $residentCounts[random_int(0, self::HOUSEHOLD_COUNT - 1)]++;
            }

            foreach ($householdPuroks as $index => $purok) {
                $household = Household::factory()->for($purok)->create([
                    'household_no' => sprintf('HH-%04d', self::FIRST_HOUSE_NUMBER + $index),
                ]);
                Resident::factory()->count($residentCounts[$index])->for($household)->create();
            }
        }, 3);
    }
}
