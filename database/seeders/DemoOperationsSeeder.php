<?php

namespace Database\Seeders;

use App\Models\EmergencyIncident;
use App\Models\EvacuationCenter;
use App\Models\HealthAppointment;
use App\Models\Resident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoOperationsSeeder extends Seeder
{
    use WithoutModelEvents;

    private const DEMO_EMAIL = 'resident.demo@example.com';

    private const TITLE_PREFIX = '[Demo operations] ';

    private const SAMPLE_PHONE = '00000000000';

    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        DB::transaction(function (): void {
            $center = EvacuationCenter::query()->orderBy('id')->lockForUpdate()->firstOrFail();
            if (EmergencyIncident::query()->whereLike('title', self::TITLE_PREFIX.'%')->exists()) {
                throw new RuntimeException('The demo operations batch has already been added.');
            }

            $demo = User::query()->where('email', self::DEMO_EMAIL)->where('role', 'resident')->whereNotNull('resident_id')
                ->with('resident.household.purok')->lockForUpdate()->firstOrFail();
            if ($demo->resident->household->household_no < 'HH-9000' || $demo->resident->household->household_no > 'HH-9099') {
                throw new RuntimeException('The demo login must be linked to a sample household.');
            }
            $emergencyStaff = User::query()->where('role', 'emergency')->oldest('id')->first()
                ?? User::query()->where('role', 'admin')->oldest('id')->firstOrFail();
            $healthStaff = User::query()->where('role', 'health')->oldest('id')->first()
                ?? User::query()->where('role', 'admin')->oldest('id')->firstOrFail();
            $sampleResidents = Resident::query()->whereKeyNot($demo->resident_id)->whereHas(
                'household',
                fn ($household) => $household->whereBetween('household_no', ['HH-9000', 'HH-9099'])
            )->with('household.purok')->inRandomOrder()->limit(9)->get();
            if ($sampleResidents->count() !== 9) {
                throw new RuntimeException('At least ten sample residents are required to add this batch.');
            }

            $today = CarbonImmutable::now('Asia/Manila')->startOfDay();
            $this->seedStays($center, collect([$demo->resident])->concat($sampleResidents), $emergencyStaff, $today);
            $this->seedIncidents($demo, $sampleResidents, $emergencyStaff, $today);
            $this->seedAppointments($demo, $healthStaff, $today);
        }, 3);
    }

    /** @param Collection<int, Resident> $residents */
    private function seedStays(EvacuationCenter $center, Collection $residents, User $staff, CarbonImmutable $today): void
    {
        foreach ($residents as $index => $resident) {
            $arrival = $today->subDays(1 + $index % 5)->setTime(8 + intdiv($index, 5) * 2, 0)->utc();
            $departure = $arrival->addHours(2 + $index % 3);
            $center->stays()->create([
                'resident_id' => $resident->id,
                'active_resident_id' => null,
                'checked_in_at' => $arrival,
                'checked_out_at' => $departure,
                'checked_in_by' => $staff->id,
                'checked_out_by' => $staff->id,
                'created_at' => $arrival,
                'updated_at' => $departure,
            ]);
        }
    }

    /** @param Collection<int, Resident> $sampleResidents */
    private function seedIncidents(User $demo, Collection $sampleResidents, User $staff, CarbonImmutable $today): void
    {
        $scenarios = [
            ['Water pooling on an access road', 'flood', 'high', 'open', 'Rainwater is covering the access road and slowing travel.'],
            ['Request for medical assistance', 'medical', 'high', 'responding', 'A resident requested staff assistance near their home.'],
            ['Kitchen fire reported', 'fire', 'high', 'resolved', 'Smoke was reported from a kitchen. The simulated response confirmed the fire was contained.'],
            ['Drainage channel overflow', 'flood', 'medium', 'resolved', 'Water from a blocked drain reached the walkway and later receded.'],
            ['Soil slip on a footpath', 'landslide', 'medium', 'responding', 'Loose soil is blocking part of the footpath after rainfall.'],
            ['Smoke near a storage shed', 'fire', 'high', 'responding', 'Residents reported smoke and requested a site check.'],
            ['Building check after shaking', 'earthquake', 'medium', 'resolved', 'A building inspection was requested after shaking. The simulated inspection is complete.'],
            ['Flooded walkway near houses', 'flood', 'medium', 'open', 'Standing water is preventing residents from using the walkway.'],
            ['Fallen branch on a neighborhood road', 'other', 'low', 'resolved', 'A branch blocked part of the roadway and was cleared during the exercise.'],
            ['Slope collapse beside a path', 'landslide', 'high', 'open', 'A section of the slope has slipped beside a path and needs assessment.'],
        ];

        foreach ($scenarios as $index => [$title, $category, $priority, $status, $description]) {
            $reporter = $index < 3 ? $demo : null;
            $resident = $reporter?->resident ?? $sampleResidents[$index - 3];
            $reportedAt = $today->subDays(1 + $index % 5)->setTime(8 + $index, 0)->utc();
            $responseAt = $reportedAt->addHours(2);
            $incident = EmergencyIncident::factory()->create([
                'title' => self::TITLE_PREFIX.$title,
                'category' => $category,
                'priority' => $priority,
                'status' => $status,
                'location' => $resident->household->purok->name.', Barangay Balutakay',
                'description' => 'Simulated report for the demo. '.$description,
                'reported_at' => $reportedAt,
                'resolved_at' => $status === 'resolved' ? $responseAt : null,
                'household_id' => $resident->household_id,
                'reporter_user_id' => $reporter?->id,
                'recorded_by' => $reporter?->id ?? $staff->id,
                'contact_name' => mb_substr($resident->full_name, 0, 100),
                'contact_phone' => $reporter ? self::SAMPLE_PHONE : null,
                'created_at' => $reportedAt,
                'updated_at' => $status === 'open' ? $reportedAt : $responseAt,
            ]);
            $incident->updates()->create([
                'event_type' => 'created',
                'status' => 'open',
                'user_id' => $incident->recorded_by,
                'created_at' => $reportedAt,
                'updated_at' => $reportedAt,
            ]);

            if ($status !== 'open') {
                $incident->updates()->create([
                    'event_type' => 'response',
                    'previous_status' => 'open',
                    'status' => $status,
                    'notes' => $status === 'resolved' ? 'Demo response completed.' : 'Demo response team assigned.',
                    'user_id' => $staff->id,
                    'created_at' => $responseAt,
                    'updated_at' => $responseAt,
                ]);
            }
        }
    }

    private function seedAppointments(User $demo, User $staff, CarbonImmutable $today): void
    {
        $scenarios = [
            ['consultation', 'Routine consultation', 'requested'],
            ['vaccination', 'Review vaccination schedule', 'confirmed'],
            ['wellness', 'General wellness visit', 'requested'],
            ['maternal_child', 'Child wellness services inquiry', 'confirmed'],
            ['other', 'Ask about available health services', 'requested'],
            ['consultation', 'Follow-up consultation', 'confirmed'],
            ['vaccination', 'Immunization eligibility review', 'requested'],
            ['wellness', 'Preventive health check', 'confirmed'],
            ['consultation', 'Routine consultation completed', 'completed'],
            ['wellness', 'General wellness visit completed', 'completed'],
        ];

        foreach ($scenarios as $index => [$service, $reason, $status]) {
            $completed = $status === 'completed';
            $morning = $index % 2 === 0;
            $day = $completed ? $today->subWeekdays(2 + $index % 2) : $today->addWeekdays($index + 2);
            $time = $day->setTime($morning ? 9 : 14, 0)->utc();
            $requestAt = ($completed ? $day->subDays(2) : $today->subDay())->setTime(8, 0)->utc();
            $confirmedAt = $requestAt->addHours(2);
            $completedAt = $time->addMinutes(30);
            $history = [['requested', $demo->id, null, null, $requestAt]];

            if ($status !== 'requested') {
                $history[] = ['confirmed', $staff->id, $time, 'Demo appointment confirmed.', $confirmedAt];
            }
            if ($completed) {
                $history[] = ['completed', $staff->id, $time, 'Demo visit completed.', $completedAt];
            }

            [, , $scheduledAt, $message, $updatedAt] = $history[array_key_last($history)];
            $appointment = HealthAppointment::factory()->for($demo)->create([
                'service_type' => $service,
                'appointment_reason' => 'Demo appointment. '.$reason.'.',
                'contact_phone' => self::SAMPLE_PHONE,
                'preferred_date' => $day->toDateString(),
                'preferred_period' => $morning ? 'morning' : 'afternoon',
                'status' => $status,
                'scheduled_at' => $scheduledAt,
                'resident_message' => $message,
                'version' => count($history),
                'created_at' => $requestAt,
                'updated_at' => $updatedAt,
            ]);
            foreach ($history as [$eventStatus, $actorId, $eventSchedule, $reply, $timestamp]) {
                $appointment->updates()->create([
                    'status' => $eventStatus,
                    'user_id' => $actorId,
                    'scheduled_at' => $eventSchedule,
                    'resident_message' => $reply,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);
            }
        }
    }
}
