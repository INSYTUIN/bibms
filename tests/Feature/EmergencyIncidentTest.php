<?php

namespace Tests\Feature;

use App\Models\EmergencyIncident;
use App\Models\EmergencyIncidentUpdate;
use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EmergencyIncidentTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function incidentData(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Flood near Purok 1', 'category' => 'flood', 'priority' => 'high',
            'location' => 'Purok 1 bridge', 'description' => 'Water is blocking the access road.',
            'reported_at' => '2020-01-01T08:30',
        ], $overrides);
    }

    #[DataProvider('guestEndpoints')]
    public function test_incident_endpoints_require_login(string $method, string $action, array $parameters): void
    {
        $this->{$method}(route('emergency.'.$action, $parameters))->assertRedirectToRoute('login');
    }

    public static function guestEndpoints(): array
    {
        return [
            'list' => ['get', 'index', []], 'create' => ['get', 'create', []],
            'store' => ['post', 'store', []], 'show' => ['get', 'show', ['incident' => 1]],
            'edit' => ['get', 'edit', ['incident' => 1]], 'update' => ['put', 'update', ['incident' => 1]],
            'patch' => ['patch', 'update', ['incident' => 1]],
            'response' => ['post', 'updates.store', ['incident' => 1]],
        ];
    }

    #[DataProvider('forbiddenEndpoints')]
    public function test_other_roles_cannot_access_emergency_records(string $role, string $method, string $action): void
    {
        $staff = User::factory()->make(['role' => $role]);
        $incident = EmergencyIncident::factory()->create(['title' => 'Original']);

        $this->actingAs($staff)->{$method}(route('emergency.'.$action, $incident), $this->incidentData())
            ->assertForbidden();

        $this->assertSame('Original', $incident->fresh()->title);
        $this->assertDatabaseCount('emergency_incidents', 1);
        $this->assertDatabaseCount('emergency_incident_updates', 0);
    }

    public static function forbiddenEndpoints(): array
    {
        $cases = [];
        foreach (['health', 'finance', 'pending', 'unknown'] as $role) {
            foreach (['index' => 'get', 'create' => 'get', 'store' => 'post', 'show' => 'get', 'edit' => 'get', 'update' => 'put', 'updates.store' => 'post'] as $action => $method) {
                $cases[$role.' '.$action] = [$role, $method, $action];
            }
        }

        return $cases;
    }

    #[DataProvider('authorizedRoles')]
    public function test_admins_and_emergency_staff_can_record_incidents(string $role): void
    {
        $staff = User::factory()->create(['role' => $role]);

        $response = $this->actingAs($staff)->post(route('emergency.store'), $this->incidentData([
            'status' => 'resolved', 'recorded_by' => 9999, 'resolved_at' => '2020-01-01', 'id' => 9999,
        ]));

        $incident = EmergencyIncident::query()->sole();
        $response->assertRedirectToRoute('emergency.show', $incident)
            ->assertSessionHas('success', 'Incident recorded successfully.');
        $this->assertSame('open', $incident->status);
        $this->assertNull($incident->resolved_at);
        $this->assertNull($incident->household_id);
        $this->assertSame($staff->id, $incident->recorded_by);
        $this->assertNotSame(9999, $incident->id);
        $this->assertSame('2020-01-01 00:30:00', $incident->reported_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('emergency_incident_updates', [
            'emergency_incident_id' => $incident->id, 'event_type' => 'created',
            'previous_status' => null, 'status' => 'open', 'user_id' => $staff->id,
        ]);
    }

    public static function authorizedRoles(): array
    {
        return ['administrator' => ['admin'], 'emergency staff' => ['emergency']];
    }

    public function test_the_create_form_uses_manila_time(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 08:15:30', 'UTC'));
        $staff = User::factory()->make(['role' => 'emergency']);

        $this->actingAs($staff)->get(route('emergency.create'))
            ->assertOk()->assertSee('value="2026-11-13T16:15"', false)->assertDontSeeText('Asia/Manila');
    }

    public function test_incidents_can_link_to_households_and_contact_details(): void
    {
        $staff = User::factory()->create(['role' => 'emergency']);
        $household = Household::factory()->create();

        $this->actingAs($staff)->post(route('emergency.store'), $this->incidentData([
            'household_id' => $household->id, 'contact_name' => 'Maria Santos', 'contact_phone' => '09171234567',
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('emergency_incidents', [
            'household_id' => $household->id, 'contact_name' => 'Maria Santos', 'contact_phone' => '09171234567',
        ]);
    }

    public function test_required_incident_fields_are_validated(): void
    {
        $staff = User::factory()->create(['role' => 'emergency']);

        $this->actingAs($staff)->from(route('emergency.create'))->post(route('emergency.store'), [])
            ->assertRedirectToRoute('emergency.create')
            ->assertSessionHasErrors(['title', 'category', 'priority', 'location', 'description', 'reported_at']);

        $this->assertDatabaseCount('emergency_incidents', 0);
        $this->assertDatabaseCount('emergency_incident_updates', 0);
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_incident_details_are_rejected(string $field, mixed $value): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 08:00:00', 'UTC'));
        $staff = User::factory()->create(['role' => 'emergency']);

        $this->actingAs($staff)->from(route('emergency.create'))
            ->post(route('emergency.store'), $this->incidentData([$field => $value]))
            ->assertRedirectToRoute('emergency.create')->assertSessionHasErrors($field);

        $this->assertDatabaseCount('emergency_incidents', 0);
        $this->assertDatabaseCount('emergency_incident_updates', 0);
    }

    public static function invalidFields(): array
    {
        return [
            'long title' => ['title', str_repeat('a', 151)],
            'invalid category' => ['category', 'invalid'],
            'invalid priority' => ['priority', 'invalid'],
            'long location' => ['location', str_repeat('a', 256)],
            'long description' => ['description', str_repeat('a', 5001)],
            'invalid household' => ['household_id', 99999],
            'invalid household type' => ['household_id', 'invalid'],
            'long contact name' => ['contact_name', str_repeat('a', 101)],
            'long contact phone' => ['contact_phone', str_repeat('1', 31)],
            'future reported time in Manila' => ['reported_at', '2026-11-13T16:01'],
            'invalid reported date' => ['reported_at', '2026-02-30T08:00'],
            'invalid date format' => ['reported_at', 'yesterday'],
        ];
    }

    public function test_validation_errors_preserve_incident_input(): void
    {
        $staff = User::factory()->create(['role' => 'emergency']);

        $this->actingAs($staff)->followingRedirects()->from(route('emergency.create'))
            ->post(route('emergency.store'), $this->incidentData(['location' => '']))
            ->assertOk()->assertSee('value="Flood near Purok 1"', false)
            ->assertSeeText('The location field is required.')
            ->assertSee('id="location-error"', false);
    }

    public function test_details_can_be_corrected_without_changing_status_or_original_author(): void
    {
        $author = User::factory()->create(['role' => 'emergency']);
        $editor = User::factory()->create(['role' => 'admin']);
        $incident = EmergencyIncident::factory()->create([
            'status' => 'responding', 'recorded_by' => $author->id,
        ]);

        $this->actingAs($editor)->put(route('emergency.update', $incident), $this->incidentData([
            'title' => 'Corrected title', 'status' => 'resolved', 'recorded_by' => $editor->id,
        ]))->assertRedirectToRoute('emergency.show', $incident);

        $this->assertSame('Corrected title', $incident->fresh()->title);
        $this->assertSame('responding', $incident->fresh()->status);
        $this->assertSame($author->id, $incident->fresh()->recorded_by);
        $this->assertDatabaseHas('emergency_incident_updates', [
            'emergency_incident_id' => $incident->id, 'event_type' => 'details_updated',
            'previous_status' => 'responding', 'status' => 'responding', 'user_id' => $editor->id,
        ]);
    }

    public function test_editing_reloads_reported_time_in_manila(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create(['reported_at' => '2026-11-13 07:30:00']);

        $this->actingAs($staff)->get(route('emergency.edit', $incident))
            ->assertOk()->assertSee('value="2026-11-13T15:30"', false);
    }

    public function test_response_updates_record_status_and_the_authenticated_author(): void
    {
        $staff = User::factory()->create(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create();

        $this->actingAs($staff)->post(route('emergency.updates.store', $incident), [
            'expected_status' => 'open', 'status' => 'responding', 'notes' => 'Team assigned.',
            'user_id' => 9999, 'previous_status' => 'resolved', 'event_type' => 'created',
        ])->assertRedirectToRoute('emergency.show', $incident)
            ->assertSessionHas('success', 'Response update added successfully.');

        $this->assertSame('responding', $incident->fresh()->status);
        $this->assertNull($incident->fresh()->resolved_at);
        $this->assertDatabaseHas('emergency_incident_updates', [
            'emergency_incident_id' => $incident->id, 'event_type' => 'response',
            'previous_status' => 'open', 'status' => 'responding', 'notes' => 'Team assigned.', 'user_id' => $staff->id,
        ]);
    }

    public function test_resolving_an_incident_sets_the_resolution_time(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 08:00:00', 'UTC'));
        $staff = User::factory()->create(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create(['status' => 'responding']);

        $this->actingAs($staff)->post(route('emergency.updates.store', $incident), [
            'expected_status' => 'responding', 'status' => 'resolved', 'notes' => 'Access road reopened.',
        ])->assertRedirectToRoute('emergency.show', $incident);

        $this->assertSame('resolved', $incident->fresh()->status);
        $this->assertSame('2026-11-13 08:00:00', $incident->fresh()->resolved_at->format('Y-m-d H:i:s'));
    }

    public function test_further_notes_on_resolved_incidents_keep_the_original_resolution_time(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 09:00:00', 'UTC'));
        $staff = User::factory()->create(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create(['status' => 'resolved', 'resolved_at' => '2026-11-13 08:00:00']);

        $this->actingAs($staff)->post(route('emergency.updates.store', $incident), [
            'expected_status' => 'resolved', 'status' => 'resolved', 'notes' => 'Follow-up recorded.',
        ])->assertRedirectToRoute('emergency.show', $incident);

        $this->assertSame('2026-11-13 08:00:00', $incident->fresh()->resolved_at->format('Y-m-d H:i:s'));
    }

    public function test_reopening_a_resolved_incident_keeps_earlier_response_history(): void
    {
        $staff = User::factory()->create(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create(['status' => 'resolved', 'resolved_at' => now()->subHour()]);
        EmergencyIncidentUpdate::factory()->for($incident, 'incident')->create([
            'status' => 'resolved', 'notes' => 'Original resolution.',
        ]);

        $this->actingAs($staff)->post(route('emergency.updates.store', $incident), [
            'expected_status' => 'resolved', 'status' => 'open', 'notes' => 'Issue reported again.',
        ])->assertRedirectToRoute('emergency.show', $incident);

        $this->assertSame('open', $incident->fresh()->status);
        $this->assertNull($incident->fresh()->resolved_at);
        $this->assertSame(2, $incident->updates()->count());
        $this->assertDatabaseHas('emergency_incident_updates', ['notes' => 'Original resolution.']);
    }

    public function test_stale_status_forms_cannot_overwrite_a_newer_status(): void
    {
        $staff = User::factory()->create(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create(['status' => 'responding']);

        $this->actingAs($staff)->from(route('emergency.show', $incident))
            ->post(route('emergency.updates.store', $incident), [
                'expected_status' => 'open', 'status' => 'resolved', 'notes' => 'Stale form.',
            ])->assertRedirectToRoute('emergency.show', $incident)
            ->assertSessionHasErrors(['status' => 'The incident status changed. Review the latest status and submit again.']);

        $this->assertSame('responding', $incident->fresh()->status);
        $this->assertDatabaseCount('emergency_incident_updates', 0);
    }

    #[DataProvider('invalidResponses')]
    public function test_invalid_response_updates_do_not_change_incidents(string $field, mixed $value): void
    {
        $staff = User::factory()->create(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create();

        $this->actingAs($staff)->post(route('emergency.updates.store', $incident), [
            'expected_status' => 'open', 'status' => 'responding', 'notes' => 'Team assigned.', $field => $value,
        ])->assertSessionHasErrors($field);

        $this->assertSame('open', $incident->fresh()->status);
        $this->assertDatabaseCount('emergency_incident_updates', 0);
    }

    public static function invalidResponses(): array
    {
        return [
            'missing status' => ['status', ''],
            'invalid status' => ['status', 'invalid'],
            'missing notes' => ['notes', ''],
            'long notes' => ['notes', str_repeat('a', 5001)],
            'missing expected status' => ['expected_status', ''],
            'invalid expected status' => ['expected_status', 'invalid'],
        ];
    }

    public function test_incident_search_and_table_render_outside_the_statistics_grid(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create();

        $response = $this->actingAs($staff)->get(route('emergency.index', ['q' => $incident->reference]))
            ->assertOk()->assertSeeText('1 incident listed');
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $page = new \DOMXPath($document);

        $stats = '//section[@aria-label="Live incident totals across all records"]';
        $this->assertSame(3, $page->query($stats.'/article')->length);
        $form = $page->query($stats.'/following-sibling::form[@aria-label="Search incidents"][@method="GET"]')->item(0);
        $this->assertNotNull($form);
        $this->assertSame(route('emergency.index'), $form->getAttribute('action'));
        foreach (['q', 'status', 'priority', 'category', 'from', 'to', 'sort'] as $field) {
            $this->assertSame(1, $page->query('.//*[@name="'.$field.'"]', $form)->length, $field);
        }
        $this->assertSame(1, $page->query('following-sibling::section[@aria-label="Incident records"]//table', $form)->length);
    }

    public function test_search_filters_remain_combined_and_match_reference_numbers(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        $match = EmergencyIncident::factory()->create(['status' => 'open', 'priority' => 'high']);
        EmergencyIncident::factory()->create(['status' => 'resolved', 'priority' => 'high']);

        $this->actingAs($staff)->get(route('emergency.index', [
            'q' => $match->reference, 'status' => 'open', 'priority' => 'high',
        ]))->assertOk()->assertSeeText('1 incident listed')
            ->assertViewHas('incidents', fn ($incidents): bool => $incidents->getCollection()->modelKeys() === [$match->id]);
    }

    public function test_keyword_search_does_not_bypass_status_or_priority_filters(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        $match = EmergencyIncident::factory()->create(['title' => 'Flood report', 'status' => 'open', 'priority' => 'high']);
        EmergencyIncident::factory()->create(['title' => 'Flood resolved', 'status' => 'resolved', 'priority' => 'high']);
        EmergencyIncident::factory()->create(['title' => 'Flood low', 'status' => 'open', 'priority' => 'low']);

        $this->actingAs($staff)->get(route('emergency.index', ['q' => 'Flood', 'status' => 'open', 'priority' => 'high']))
            ->assertOk()->assertViewHas('incidents', fn ($incidents): bool => $incidents->getCollection()->modelKeys() === [$match->id])
            ->assertDontSeeText('Flood resolved')->assertDontSeeText('Flood low');
    }

    public function test_search_can_match_a_household_number(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        $household = Household::factory()->create(['household_no' => 'HH-1234']);
        $incident = EmergencyIncident::factory()->for($household)->create();
        EmergencyIncident::factory()->create();

        $this->actingAs($staff)->get(route('emergency.index', ['q' => 'HH-1234']))
            ->assertOk()->assertSeeText($incident->reference)->assertSeeText('1 incident listed');
    }

    public function test_newest_incidents_are_paginated_and_filters_are_preserved(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        EmergencyIncident::factory()->count(11)->create(['title' => 'Flood report', 'status' => 'open', 'priority' => 'high']);

        $this->actingAs($staff)->get(route('emergency.index', ['q' => 'Flood', 'status' => 'open', 'priority' => 'high']))
            ->assertOk()->assertSeeText('11 incidents listed')
            ->assertViewHas('incidents', fn ($incidents): bool => $incidents->count() === 10)
            ->assertSee('q=Flood&amp;status=open&amp;priority=high&amp;page=2', false);
    }

    public function test_response_history_is_paginated_with_latest_entries_first(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create();
        EmergencyIncidentUpdate::factory()->count(11)->for($incident, 'incident')->sequence(
            fn ($sequence) => ['notes' => 'Response '.str_pad((string) $sequence->index, 2, '0', STR_PAD_LEFT)]
        )->create();

        $this->actingAs($staff)->get(route('emergency.show', $incident))
            ->assertOk()->assertSeeTextInOrder(['Response 10', 'Response 01'])->assertDontSeeText('Response 00')
            ->assertSee(route('emergency.show', [$incident, 'page' => 2]));
    }

    public function test_incident_pages_escape_free_text_and_response_notes(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        $details = [
            'title' => '<script>alert(1)</script>', 'location' => '<b>Location</b>',
            'description' => '<img src=x onerror=alert(2)>', 'contact_name' => '<b>Contact</b>',
            'contact_phone' => '<b>0917</b>',
        ];
        $incident = EmergencyIncident::factory()->create($details);
        $notes = '<script>alert(3)</script>';
        EmergencyIncidentUpdate::factory()->for($incident, 'incident')->create(['notes' => $notes]);

        $response = $this->actingAs($staff)->get(route('emergency.show', $incident));

        $response->assertOk();
        foreach ([...array_values($details), $notes] as $value) {
            $response->assertSee($value)->assertDontSee($value, false);
        }
    }

    public function test_missing_incidents_return_not_found(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);

        $this->actingAs($staff)->get(route('emergency.show', 99999))->assertNotFound();
    }

    public function test_dashboard_shows_only_open_and_responding_incidents_as_active(): void
    {
        $staff = User::factory()->make(['role' => 'emergency']);
        EmergencyIncident::factory()->create(['status' => 'open']);
        EmergencyIncident::factory()->create(['status' => 'responding']);
        EmergencyIncident::factory()->create(['status' => 'resolved']);

        $this->actingAs($staff)->get(route('home'))->assertOk()->assertViewHas('activeIncidentCount', 2)
            ->assertSeeText('2 active')->assertSee('href="'.route('emergency.index').'"', false);
    }

    public function test_health_staff_do_not_receive_emergency_links_or_counts(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        EmergencyIncident::factory()->create();

        $this->actingAs($staff)->get(route('home'))->assertOk()->assertViewHas('activeIncidentCount', null)
            ->assertDontSee('href="'.route('emergency.index').'"', false);
    }
}
