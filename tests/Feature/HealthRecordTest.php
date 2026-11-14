<?php

namespace Tests\Feature;

use App\Models\HealthRecord;
use App\Models\HealthRecordUpdate;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HealthRecordTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function visitData(Resident $resident, array $overrides = []): array
    {
        return array_replace([
            'resident_id' => $resident->id, 'service_type' => 'consultation',
            'visited_on' => '2020-01-05', 'visit_notes' => 'Visit details documented.',
            'provider_name' => 'Barangay health worker',
        ], $overrides);
    }

    #[DataProvider('guestRoutes')]
    public function test_health_routes_require_login(string $method, string $action, array $parameters): void
    {
        $this->{$method}(route('health.'.$action, $parameters))->assertRedirectToRoute('login');
    }

    public static function guestRoutes(): array
    {
        return [
            'index' => ['get', 'index', []], 'create' => ['get', 'create', []],
            'store' => ['post', 'store', []], 'show' => ['get', 'show', ['record' => 1]],
            'edit' => ['get', 'edit', ['record' => 1]], 'update' => ['put', 'update', ['record' => 1]],
            'patch' => ['patch', 'update', ['record' => 1]],
        ];
    }

    #[DataProvider('forbiddenRoutes')]
    public function test_other_roles_cannot_read_or_change_health_records(string $role, string $method, string $action): void
    {
        $staff = User::factory()->make(['role' => $role]);
        $record = HealthRecord::factory()->create(['visit_notes' => 'Private original notes.']);

        $this->actingAs($staff)->{$method}(route('health.'.$action, $record), [
            'resident_id' => $record->resident_id, 'visit_notes' => 'Changed notes.',
        ])->assertForbidden()->assertDontSee('Private original notes.');

        $this->assertSame('Private original notes.', $record->fresh()->visit_notes);
        $this->assertDatabaseCount('health_records', 1);
        $this->assertDatabaseCount('health_record_updates', 0);
    }

    public static function forbiddenRoutes(): array
    {
        $cases = [];
        foreach (['emergency', 'finance', 'pending', 'unknown'] as $role) {
            foreach (['index' => 'get', 'create' => 'get', 'store' => 'post', 'show' => 'get', 'edit' => 'get', 'update' => 'put'] as $action => $method) {
                $cases[$role.' '.$action] = [$role, $method, $action];
            }
        }

        return $cases;
    }

    #[DataProvider('healthRoles')]
    public function test_authorized_staff_can_record_visits_with_encrypted_notes(string $role): void
    {
        $staff = User::factory()->create(['role' => $role]);
        $resident = Resident::factory()->create();

        $response = $this->actingAs($staff)->post(route('health.store'), $this->visitData($resident, [
            'recorded_by' => 99999, 'updated_by' => 99999, 'version' => 99, 'id' => 99999,
            'follow_up_status' => 'completed',
        ]));

        $record = HealthRecord::query()->sole();
        $response->assertRedirectToRoute('health.show', $record)
            ->assertSessionHas('success', 'Health visit recorded successfully.');
        $this->assertSame($staff->id, $record->recorded_by);
        $this->assertSame($staff->id, $record->updated_by);
        $this->assertSame(1, $record->version);
        $this->assertSame('none', $record->follow_up_status);
        $this->assertSame('2020-01-05', $record->visited_on->toDateString());
        $this->assertSame('Visit details documented.', $record->visit_notes);
        $this->assertStringNotContainsString('Visit details documented.', $record->getRawOriginal('visit_notes'));
        $this->assertArrayNotHasKey('visit_notes', $record->toArray());
        $revision = $record->updates()->sole();
        $this->assertSame('created', $revision->event_type);
        $this->assertSame($staff->id, $revision->user_id);
        $this->assertSame('Visit details documented.', $revision->snapshot['visit_notes']);
        $this->assertStringNotContainsString('Visit details documented.', $revision->getRawOriginal('snapshot'));
        $this->assertArrayNotHasKey('snapshot', $revision->toArray());
        $this->assertSame(1, $resident->healthRecords()->count());
    }

    public static function healthRoles(): array
    {
        return ['admin' => ['admin'], 'health' => ['health']];
    }

    public function test_a_follow_up_date_creates_a_pending_follow_up(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $resident = Resident::factory()->create();

        $this->actingAs($staff)->post(route('health.store'), $this->visitData($resident, [
            'follow_up_on' => '2020-01-10',
        ]))->assertSessionHasNoErrors();

        $record = HealthRecord::query()->sole();
        $this->assertSame('pending', $record->follow_up_status);
        $this->assertSame('2020-01-10', $record->follow_up_on->toDateString());
        $this->assertNull($record->follow_up_completed_at);
    }

    public function test_the_create_form_requires_a_registered_resident(): void
    {
        $staff = User::factory()->make(['role' => 'health']);

        $this->actingAs($staff)->get(route('health.create'))
            ->assertOk()->assertSeeText('A registered resident is needed first.')
            ->assertDontSee('href="'.route('residents.create').'"', false);
    }

    public function test_the_form_preselects_a_resident_and_uses_manila_today(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 16:30:00', 'UTC'));
        $staff = User::factory()->make(['role' => 'health']);
        $resident = Resident::factory()->create();

        $this->actingAs($staff)->get(route('health.create', ['resident_id' => $resident->id]))
            ->assertOk()->assertSee('value="'.$resident->id.'" selected', false)
            ->assertSee('value="2026-11-14"', false);
    }

    public function test_visit_dates_allow_today_in_manila(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 16:30:00', 'UTC'));
        $staff = User::factory()->create(['role' => 'health']);
        $resident = Resident::factory()->create();

        $this->actingAs($staff)->post(route('health.store'), $this->visitData($resident, [
            'visited_on' => '2026-11-14',
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('health_records', 1);
    }

    public function test_required_visit_fields_are_validated(): void
    {
        $staff = User::factory()->create(['role' => 'health']);

        $this->actingAs($staff)->from(route('health.create'))->post(route('health.store'), [])
            ->assertRedirectToRoute('health.create')
            ->assertSessionHasErrors(['resident_id', 'service_type', 'visited_on', 'visit_notes']);

        $this->assertDatabaseCount('health_records', 0);
        $this->assertDatabaseCount('health_record_updates', 0);
    }

    #[DataProvider('invalidVisitFields')]
    public function test_invalid_visit_details_are_rejected(string $field, mixed $value): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 16:30:00', 'UTC'));
        $staff = User::factory()->create(['role' => 'health']);
        $resident = Resident::factory()->create();

        $this->actingAs($staff)->post(route('health.store'), $this->visitData($resident, [$field => $value]))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('health_records', 0);
        $this->assertDatabaseCount('health_record_updates', 0);
    }

    public static function invalidVisitFields(): array
    {
        return [
            'unknown resident' => ['resident_id', 99999],
            'invalid resident type' => ['resident_id', 'invalid'],
            'unknown service' => ['service_type', 'invalid'],
            'future visit in Manila' => ['visited_on', '2026-11-15'],
            'nonexistent visit date' => ['visited_on', '2026-02-30'],
            'invalid visit format' => ['visited_on', 'yesterday'],
            'long provider name' => ['provider_name', str_repeat('a', 151)],
            'long visit notes' => ['visit_notes', str_repeat('a', 5001)],
            'follow up before visit' => ['follow_up_on', '2020-01-04'],
            'nonexistent follow up date' => ['follow_up_on', '2026-02-30'],
        ];
    }

    public function test_failed_validation_does_not_flash_private_notes_to_the_session(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $resident = Resident::factory()->create();

        $this->actingAs($staff)->from(route('health.create'))->post(route('health.store'), $this->visitData($resident, [
            'service_type' => 'invalid', 'visit_notes' => 'Private notes must not be stored as session input.',
        ]))->assertSessionHasErrors('service_type')
            ->assertSessionMissing('_old_input.visit_notes')
            ->assertSessionHas('_old_input.provider_name', 'Barangay health worker');
    }

    public function test_authorized_staff_can_view_visit_details_and_history(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->create(['visit_notes' => 'Visit details documented.']);
        $record->logUpdate($staff, 'created');

        $this->actingAs($staff)->get(route('health.show', $record))
            ->assertOk()->assertSeeText('Visit details documented.')->assertSeeText('Record history')
            ->assertSeeText($record->resident->full_name)->assertSeeText($staff->name)
            ->assertSee('href="'.route('residents.show', $record->resident).'"', false);
    }

    public function test_editing_shows_existing_notes_and_version(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        $record = HealthRecord::factory()->create(['visit_notes' => 'Existing visit notes.']);

        $this->actingAs($staff)->get(route('health.edit', $record))
            ->assertOk()->assertSeeText('Existing visit notes.')
            ->assertSee('name="expected_version" value="1"', false);
    }

    public function test_updates_keep_the_original_author_and_preserve_earlier_notes(): void
    {
        $author = User::factory()->create(['role' => 'health']);
        $editor = User::factory()->create(['role' => 'admin']);
        $record = HealthRecord::factory()->create(['recorded_by' => $author->id, 'visit_notes' => 'Original visit notes.']);
        $record->logUpdate($author, 'created');

        $this->actingAs($editor)->put(route('health.update', $record), $this->visitData($record->resident, [
            'expected_version' => 1, 'visit_notes' => 'Corrected visit notes.',
            'recorded_by' => $editor->id, 'follow_up_status' => 'completed',
        ]))->assertRedirectToRoute('health.show', $record);

        $updated = $record->fresh();
        $this->assertSame('Corrected visit notes.', $updated->visit_notes);
        $this->assertSame($author->id, $updated->recorded_by);
        $this->assertSame($editor->id, $updated->updated_by);
        $this->assertSame(2, $updated->version);
        $this->assertSame('none', $updated->follow_up_status);
        $this->assertSame('Original visit notes.', $record->updates()->oldest('id')->first()->snapshot['visit_notes']);
        $this->assertSame(2, $record->updates()->count());
    }

    public function test_stale_edit_forms_cannot_replace_newer_notes(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->create(['version' => 2, 'visit_notes' => 'Latest notes.']);

        $this->actingAs($staff)->put(route('health.update', $record), $this->visitData($record->resident, [
            'expected_version' => 1, 'visit_notes' => 'Stale notes.',
        ]))->assertSessionHasErrors(['expected_version' => 'This health record changed. Review the latest version before saving.'])
            ->assertSessionMissing('_old_input.visit_notes');

        $this->assertSame('Latest notes.', $record->fresh()->visit_notes);
        $this->assertDatabaseCount('health_record_updates', 0);
    }

    public function test_rescheduling_a_completed_follow_up_preserves_history_and_marks_it_pending(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->create([
            'follow_up_on' => '2020-01-06', 'follow_up_status' => 'completed', 'follow_up_completed_at' => '2020-01-06 00:00:00',
        ]);
        $record->logUpdate($staff, 'follow_up', 'Earlier follow-up completed.');

        $this->actingAs($staff)->put(route('health.update', $record), $this->visitData($record->resident, [
            'expected_version' => 1, 'follow_up_on' => '2020-02-01',
        ]))->assertRedirectToRoute('health.show', $record);

        $this->assertSame('pending', $record->fresh()->follow_up_status);
        $this->assertNull($record->fresh()->follow_up_completed_at);
        $this->assertSame('completed', $record->updates()->oldest('id')->first()->snapshot['follow_up_status']);
    }

    public function test_removing_a_follow_up_date_marks_it_not_scheduled(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->withFollowUp('2020-02-01')->create();

        $this->actingAs($staff)->put(route('health.update', $record), $this->visitData($record->resident, [
            'expected_version' => 1, 'follow_up_on' => '',
        ]))->assertRedirectToRoute('health.show', $record);

        $this->assertSame('none', $record->fresh()->follow_up_status);
        $this->assertNull($record->fresh()->follow_up_on);
    }

    public function test_name_search_resident_and_service_filters_stay_combined(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        $resident = Resident::factory()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        $match = HealthRecord::factory()->for($resident)->create(['service_type' => 'consultation']);
        HealthRecord::factory()->for($resident)->create(['service_type' => 'vaccination']);
        HealthRecord::factory()->create();

        $this->actingAs($staff)->get(route('health.index', [
            'q' => 'maria santos', 'resident_id' => $resident->id, 'service_type' => 'consultation',
        ]))->assertOk()->assertSeeText('1 visit listed')
            ->assertViewHas('records', fn ($records): bool => $records->getCollection()->modelKeys() === [$match->id]);
    }

    public function test_reference_search_finds_the_exact_record(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        $record = HealthRecord::factory()->create();
        HealthRecord::factory()->create();

        $this->actingAs($staff)->get(route('health.index', ['q' => $record->reference]))
            ->assertOk()->assertSeeText('1 visit listed')
            ->assertViewHas('records', fn ($records): bool => $records->getCollection()->modelKeys() === [$record->id]);
    }

    public function test_visit_lists_do_not_render_private_notes(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        HealthRecord::factory()->create(['visit_notes' => 'Private visit notes are not for the list.']);

        $this->actingAs($staff)->get(route('health.index'))->assertOk()
            ->assertDontSeeText('Private visit notes are not for the list.');
    }

    public function test_record_history_is_paginated(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        $record = HealthRecord::factory()->create();
        HealthRecordUpdate::factory()->count(11)->for($record, 'record')->create();

        $this->actingAs($staff)->get(route('health.show', $record))
            ->assertOk()->assertViewHas('updates', fn ($updates): bool => $updates->count() === 10)
            ->assertSee(route('health.show', [$record, 'page' => 2]));
    }

    public function test_health_text_is_escaped_in_details_and_history(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->create([
            'visit_notes' => '<script>alert(1)</script>', 'provider_name' => '<b>Provider</b>',
        ]);
        $record->logUpdate($staff, 'created');

        $this->actingAs($staff)->get(route('health.show', $record))
            ->assertOk()->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('<b>Provider</b>')->assertDontSee('<b>Provider</b>', false);
    }

    public function test_dashboard_health_totals_use_real_records(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        HealthRecord::factory()->create();
        HealthRecord::factory()->withFollowUp('2020-02-01')->create();

        $this->actingAs($staff)->get(route('home'))->assertOk()
            ->assertViewHas('healthRecordCount', 2)->assertViewHas('pendingHealthFollowUps', 1)
            ->assertSeeText('Health records')->assertSeeText('1 pending follow-up')
            ->assertSeeText('No upcoming activities scheduled.');
    }

    public function test_resident_profiles_link_to_health_records_for_health_staff(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        $resident = Resident::factory()->create();

        $this->actingAs($staff)->get(route('residents.show', $resident))->assertOk()
            ->assertSee('href="'.route('health.create', ['resident_id' => $resident->id]).'"', false)
            ->assertSee('href="'.route('health.index', ['resident_id' => $resident->id]).'"', false);
    }

    public function test_emergency_staff_receive_no_health_links_or_counts(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        HealthRecord::factory()->create();

        $this->actingAs($staff)->get(route('home'))->assertOk()
            ->assertViewHas('healthRecordCount', null)
            ->assertDontSee('href="'.route('health.index').'"', false);
    }

    public function test_missing_health_records_return_not_found(): void
    {
        $staff = User::factory()->make(['role' => 'health']);

        $this->actingAs($staff)->get(route('health.show', 99999))->assertNotFound();
    }
}
