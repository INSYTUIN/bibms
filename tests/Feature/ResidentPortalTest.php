<?php

namespace Tests\Feature;

use App\Models\EmergencyIncident;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResidentPortalTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('guestEndpoints')]
    public function test_portal_endpoints_require_login(string $method, string $path): void
    {
        $this->{$method}($path)->assertRedirectToRoute('login');
    }

    public static function guestEndpoints(): array
    {
        return [
            'home' => ['get', '/portal'], 'maps' => ['get', '/portal/maps'], 'alerts' => ['get', '/portal/emergencies'],
            'alert form' => ['get', '/portal/emergencies/create'], 'alert submit' => ['post', '/portal/emergencies'],
            'alert details' => ['get', '/portal/emergencies/1'],
            'appointments' => ['get', '/portal/appointments'], 'appointment form' => ['get', '/portal/appointments/create'],
            'appointment submit' => ['post', '/portal/appointments'], 'appointment details' => ['get', '/portal/appointments/1'],
            'appointment cancel' => ['put', '/portal/appointments/1'],
            'projects' => ['get', '/portal/projects'], 'project details' => ['get', '/portal/projects/1'],
            'account' => ['get', '/portal/account'], 'password' => ['put', '/portal/password'],
        ];
    }

    #[DataProvider('unlinkedRoles')]
    public function test_portal_requires_an_active_linked_resident_account(string $role): void
    {
        $this->actingAs(User::factory()->make(['role' => $role, 'resident_id' => null]));
        $this->get(route('portal.index'))->assertForbidden();
        $this->get(route('portal.maps'))->assertForbidden();
    }

    public static function unlinkedRoles(): array
    {
        return ['admin' => ['admin'], 'emergency' => ['emergency'], 'health' => ['health'], 'finance' => ['finance'], 'pending' => ['pending'], 'unlinked resident' => ['resident']];
    }

    public function test_residents_reach_their_own_dashboard_without_staff_navigation(): void
    {
        $resident = User::factory()->resident()->create();

        $this->actingAs($resident)->get(route('home'))->assertRedirectToRoute('portal.index');
        $this->get(route('portal.index'))->assertOk()->assertSeeText(['Report an emergency', 'Visit the health center', 'Barangay projects'])
            ->assertDontSee('href="'.route('residents.index').'"', false)
            ->assertDontSee('href="'.route('finance.index').'"', false)
            ->assertDontSee('href="'.route('reports.index').'"', false);
    }

    public function test_overview_shortcuts_lead_to_service_dashboards_and_omit_recent_record_lists(): void
    {
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('portal.index'))->assertOk()
            ->assertSee('href="'.route('portal.emergencies.index').'"><span class="portal-service-icon"', false)
            ->assertSee('href="'.route('portal.appointments.index').'"><span class="portal-service-icon"', false)
            ->assertSee('href="'.route('portal.evacuations.index').'"><span class="portal-service-icon"', false)
            ->assertDontSee('href="'.route('portal.emergencies.create').'"', false)
            ->assertDontSee('href="'.route('portal.appointments.create').'"', false)
            ->assertDontSee('href="'.route('portal.projects.index').'"', false)
            ->assertDontSeeText(['My recent reports', 'My appointments']);
        $this->get(route('portal.emergencies.index'))->assertOk()->assertSee('href="'.route('portal.emergencies.create').'"', false);
        $this->get(route('portal.appointments.index'))->assertOk()->assertSee('href="'.route('portal.appointments.create').'"', false);
    }

    public function test_maps_are_opened_from_the_sidebar_on_their_own_page(): void
    {
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('portal.index'))->assertOk()
            ->assertSee('href="'.route('portal.maps').'"', false)
            ->assertDontSeeText(['Geohazard maps', 'Evacuation map'])
            ->assertDontSee('bibms-geohazards.js');

        $this->get(route('portal.maps'))->assertOk()
            ->assertSee('href="'.route('portal.maps').'" aria-current="page"', false)
            ->assertSeeText(['Geohazard maps', 'Digos City', 'Hagonoy'])
            ->assertSee('href="'.route('portal.evacuations.index').'"', false)
            ->assertDontSeeText(['Evacuation map', 'Map not yet available.'])
            ->assertSee('href="'.asset('geohazards/RXI_Digos_Geohazard.jpg').'"', false)
            ->assertSee('href="'.asset('geohazards/RXI_Hagonoy_Geohazard.jpg').'"', false)
            ->assertSee('bibms-geohazards.js')
            ->assertDontSee('data-local-news=', false);
    }

    #[DataProvider('staffPaths')]
    public function test_residents_cannot_enter_staff_modules(string $path): void
    {
        $this->actingAs(User::factory()->resident()->create())->get($path)->assertForbidden();
    }

    public static function staffPaths(): array
    {
        return ['users' => ['/users'], 'residents' => ['/residents'], 'households' => ['/households'],
            'incidents' => ['/emergency'], 'health' => ['/health'], 'finance' => ['/finance'],
            'reports' => ['/reports'], 'appointments' => ['/appointments'], 'projects' => ['/projects'], 'account review' => ['/resident-access']];
    }

    public function test_admins_can_issue_linked_resident_logins_without_allowing_role_or_identity_forgery(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = Resident::factory()->create();

        $this->actingAs($admin)->get(route('residents.account.edit', $resident))->assertOk();
        $this->post(route('residents.account.store', $resident), [
            'email' => 'resident@example.com', 'password' => 'residentpassword', 'password_confirmation' => 'residentpassword',
            'role' => 'admin', 'resident_id' => 9999, 'name' => 'Forged identity',
        ])->assertRedirectToRoute('residents.account.edit', $resident);

        $account = $resident->account()->sole();
        $this->assertSame('resident', $account->role);
        $this->assertSame($resident->full_name, $account->name);
        $this->assertTrue(Hash::check('residentpassword', $account->password));
        $this->get(route('users.edit', $account))->assertNotFound();
        $this->put(route('users.update', $account), [])->assertNotFound();
        $this->get(route('residents.show', $resident))->assertOk()->assertSeeText('Manage resident login');
        $this->get(route('users.index'))->assertDontSeeText('resident@example.com');
    }

    public function test_a_resident_cannot_be_given_a_second_login(): void
    {
        $resident = Resident::factory()->create();
        User::factory()->resident($resident)->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('residents.account.store', $resident), [
            'email' => 'second@example.com', 'password' => 'residentpassword', 'password_confirmation' => 'residentpassword',
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, $resident->account()->count());
    }

    #[DataProvider('nonAdministrators')]
    public function test_only_administrators_can_issue_or_manage_resident_accounts(string $role): void
    {
        $resident = Resident::factory()->create();
        $actor = User::factory()->create(['role' => $role]);
        $this->actingAs($actor);

        $this->get(route('residents.account.edit', $resident))->assertForbidden();
        $this->post(route('residents.account.store', $resident), [])->assertForbidden();
        $this->put(route('residents.account.update', $resident), [])->assertForbidden();
        $this->assertNull($resident->account);
    }

    public static function nonAdministrators(): array
    {
        return ['emergency' => ['emergency'], 'health' => ['health'], 'finance' => ['finance'], 'resident' => ['resident'], 'pending' => ['pending']];
    }

    public function test_suspending_a_resident_revokes_portal_access_and_rotates_the_remember_token(): void
    {
        $resident = Resident::factory()->create();
        $account = User::factory()->resident($resident)->create();
        $token = $account->remember_token;
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->put(route('residents.account.update', $resident), ['email' => $account->email, 'access' => 'suspended'])
            ->assertRedirectToRoute('residents.account.edit', $resident);

        $this->assertSame('pending', $account->fresh()->role);
        $this->assertNotSame($token, $account->fresh()->remember_token);
        $this->actingAs($account->fresh())->get(route('portal.index'))->assertForbidden();
    }

    public function test_resident_emergency_reports_enter_the_staff_queue_with_server_owned_identity_and_status(): void
    {
        $this->freezeTime();
        $resident = User::factory()->resident()->create();
        $this->actingAs($resident);

        $this->post(route('portal.emergencies.store'), $this->alertData() + [
            'reporter_user_id' => 99999, 'recorded_by' => 99999, 'household_id' => 99999,
            'reported_at' => '2000-01-01', 'status' => 'resolved', 'priority' => 'low',
        ])->assertRedirectToRoute('portal.emergencies.show', EmergencyIncident::query()->sole());

        $incident = EmergencyIncident::query()->sole();
        $this->assertSame($resident->id, $incident->reporter_user_id);
        $this->assertSame($resident->resident->household_id, $incident->household_id);
        $this->assertSame('open', $incident->status);
        $this->assertSame('high', $incident->priority);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $incident->reported_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('emergency_incident_updates', 1);
        $this->actingAs(User::factory()->create(['role' => 'emergency']))->get(route('emergency.index'))->assertOk()->assertSeeText('Flood near the bridge');
        $this->get(route('emergency.show', $incident))->assertOk()->assertSeeText('Resident portal report');
    }

    public function test_residents_only_see_their_own_emergencies_and_public_response_messages(): void
    {
        $owner = User::factory()->resident()->create();
        $other = User::factory()->resident()->create();
        $incident = EmergencyIncident::factory()->create(['reporter_user_id' => $owner->id, 'title' => 'Owner alert']);
        $incident->updates()->create(['event_type' => 'response', 'status' => 'responding', 'notes' => 'PRIVATE STAFF NOTE', 'resident_message' => 'Responders are on the way.']);
        $foreign = EmergencyIncident::factory()->create(['reporter_user_id' => $other->id, 'title' => 'OTHER RESIDENT ALERT']);

        $this->actingAs($owner)->get(route('portal.emergencies.show', $incident))->assertOk()
            ->assertSeeText('Responders are on the way.')->assertDontSeeText('PRIVATE STAFF NOTE');
        $this->get(route('portal.emergencies.index'))->assertOk()->assertSeeText('Owner alert')->assertDontSeeText('OTHER RESIDENT ALERT');
        $this->get(route('portal.emergencies.show', $foreign))->assertNotFound();
        $this->get(route('portal.index'))->assertOk()->assertViewHas('alertCount', 1)->assertDontSeeText('OTHER RESIDENT ALERT');
    }

    public function test_staff_can_reply_to_a_resident_without_exposing_internal_response_notes(): void
    {
        $resident = User::factory()->resident()->create();
        $incident = EmergencyIncident::factory()->create(['reporter_user_id' => $resident->id]);
        $this->actingAs(User::factory()->create(['role' => 'emergency']));

        $this->post(route('emergency.updates.store', $incident), [
            'status' => 'responding', 'expected_status' => 'open', 'notes' => 'Internal operational detail',
            'resident_message' => 'Help is being coordinated.',
        ])->assertRedirectToRoute('emergency.show', $incident);

        $this->actingAs($resident)->get(route('portal.emergencies.show', $incident))->assertOk()
            ->assertSeeText('Help is being coordinated.')->assertDontSeeText('Internal operational detail');
    }

    public function test_invalid_emergency_reports_do_not_create_incidents(): void
    {
        $this->actingAs(User::factory()->resident()->create());

        $this->post(route('portal.emergencies.store'), ['category' => 'invalid', 'title' => str_repeat('x', 151)])
            ->assertSessionHasErrors(['title', 'category', 'description', 'location', 'contact_phone']);

        $this->assertDatabaseCount('emergency_incidents', 0);
    }

    public function test_emergency_report_submissions_are_rate_limited_per_resident(): void
    {
        $resident = User::factory()->resident()->create();
        $this->actingAs($resident);
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->post(route('portal.emergencies.store'), [])->assertSessionHasErrors('title');
        }

        $this->post(route('portal.emergencies.store'), [])->assertTooManyRequests();

        $this->actingAs(User::factory()->resident()->create())->post(route('portal.emergencies.store'), [])->assertSessionHasErrors('title');
    }

    public function test_residents_can_change_their_password_and_cannot_change_their_role_or_email(): void
    {
        $resident = User::factory()->resident()->create();
        $email = $resident->email;
        $this->actingAs($resident)->get(route('portal.account'))->assertOk();

        $this->put(route('portal.password.update'), [
            'current_password' => 'password', 'password' => 'a-new-resident-password', 'password_confirmation' => 'a-new-resident-password',
            'role' => 'admin', 'email' => 'forged@example.com',
        ])->assertRedirectToRoute('portal.account');

        $this->assertTrue(Hash::check('a-new-resident-password', $resident->fresh()->password));
        $this->assertSame($email, $resident->fresh()->email);
        $this->assertSame('resident', $resident->fresh()->role);
    }

    public function test_a_wrong_current_password_cannot_change_credentials(): void
    {
        $resident = User::factory()->resident()->create();
        $hash = $resident->password;

        $this->actingAs($resident)->put(route('portal.password.update'), [
            'current_password' => 'incorrect', 'password' => 'changedpassword', 'password_confirmation' => 'changedpassword',
        ])->assertSessionHasErrors('current_password');

        $this->assertSame($hash, $resident->fresh()->password);
    }

    public function test_resident_login_redirects_to_the_portal_even_after_attempting_a_staff_link(): void
    {
        $resident = User::factory()->resident()->create();
        $this->withSession(['url.intended' => route('finance.index')]);

        $this->post(route('login'), ['email' => $resident->email, 'password' => 'password'])
            ->assertRedirectToRoute('portal.index');

        $this->assertAuthenticatedAs($resident);
    }

    public function test_password_changes_preserve_the_current_session_and_reject_other_stale_sessions(): void
    {
        $resident = User::factory()->resident()->create();
        $oldHash = $resident->password;
        $this->actingAs($resident);
        $this->get(route('portal.account'))->assertOk();

        $this->put(route('portal.password.update'), [
            'current_password' => 'password', 'password' => 'changedpassword', 'password_confirmation' => 'changedpassword',
        ])->assertRedirectToRoute('portal.account');

        $this->get(route('portal.account'))->assertOk();
        $this->actingAs($resident->fresh())->withSession(['password_hash_web' => $oldHash])
            ->get(route('portal.account'))->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    private function alertData(): array
    {
        return ['title' => 'Flood near the bridge', 'category' => 'flood', 'location' => 'Balutakay bridge', 'description' => 'Water is rising near houses.', 'contact_phone' => '09171234567'];
    }
}
