<?php

namespace Tests\Feature;

use App\Models\Resident;
use App\Models\ResidentAccessRequest;
use App\Models\User;
use App\RegistrationQrCode;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResidentRegistrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_login_offers_both_issued_account_login_and_resident_registration(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('href="'.route('resident-register').'"', false);
        $this->get(route('resident-register'))->assertOk()->assertSeeText('Check my record');
    }

    public function test_resident_confirms_their_record_and_gets_immediate_portal_access(): void
    {
        $resident = Resident::factory()->create(['first_name' => 'Ana', 'last_name' => 'Santos', 'contact_phone' => '09171110001']);
        $id = $this->issueRegistrationId($resident);
        $confirmation = $this->confirmRecord($resident, strtolower($id));
        $other = Resident::factory()->create();

        $this->post(route('resident-register.store'), $this->registrationData($confirmation) + [
            'role' => 'admin', 'resident_id' => $other->id, 'email_verified_at' => '2020-01-01',
            'name' => 'Unverified Name', 'status' => 'approved',
        ])->assertRedirectToRoute('portal.index');

        $account = $resident->account()->sole();
        $this->assertAuthenticatedAs($account);
        $this->assertSame('resident', $account->role);
        $this->assertSame($resident->full_name, $account->name);
        $this->assertNull($account->email_verified_at);
        $this->assertTrue(Hash::check('resident-password', $account->password));
        $this->assertNull($resident->fresh()->portal_registration_hash);
        $this->assertDatabaseCount('resident_access_requests', 0);
        $this->get(route('portal.index'))->assertOk();
        $this->post(route('logout'))->assertRedirect();
        $this->from(route('resident-register'))->post(route('resident-register.check'), ['registration_id' => $id])
            ->assertSessionHasErrors('registration_id');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 2);
        $this->post(route('login'), ['email' => $account->email, 'password' => 'resident-password'])
            ->assertRedirectToRoute('portal.index');
    }

    public function test_a_loopback_admin_session_issues_a_qr_for_the_configured_lan_address(): void
    {
        $this->issueRegistrationId(Resident::factory()->create(), registrationOrigin: 'http://192.168.100.11:8000');
    }

    public function test_a_scanned_id_opens_confirmation_and_requires_only_email_and_password(): void
    {
        $resident = Resident::factory()->create();
        $id = $this->issueRegistrationId($resident);
        $this->get(route('resident-register'))->assertOk()->assertSee('bibms-registration-scan.js');
        $this->from(route('resident-register'))->post(route('resident-register.scan'), ['registration_id' => $id])
            ->assertRedirectToRoute('resident-register.confirm');
        $preview = $this->get(route('resident-register.confirm'))->assertOk()
            ->assertSeeText($resident->full_name)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertDontSee('name="password_confirmation"', false)
            ->assertDontSee($id);
        $data = $this->registrationData($preview->viewData('confirmation'));
        unset($data['password_confirmation']);
        $this->post(route('resident-register.store'), $data)->assertRedirectToRoute('portal.index');
        $this->assertAuthenticatedAs($resident->account()->sole());
        $this->post(route('logout'))->assertRedirect();
        $this->from(route('resident-register'))->post(route('resident-register.scan'), ['registration_id' => $id])
            ->assertSessionHasErrors('registration_id');
    }

    public function test_a_regular_resident_id_or_an_incorrect_secret_cannot_reveal_the_record(): void
    {
        $resident = Resident::factory()->create();
        $this->issueRegistrationId($resident);

        foreach ([$resident->reference, $resident->reference.'-'.str_repeat('A', 24), ['unexpected']] as $id) {
            $this->from(route('resident-register'))->post(route('resident-register.check'), ['registration_id' => $id])
                ->assertSessionHasErrors('registration_id')->assertSessionMissing('_old_input.registration_id');
            $this->get(route('resident-register'))->assertOk()->assertDontSeeText($resident->full_name);
            $this->get(route('resident-register.confirm'))->assertRedirectToRoute('resident-register');
        }
        $this->assertNull($resident->account);
    }

    public function test_replacing_an_id_invalidates_the_previous_confirmation(): void
    {
        $resident = Resident::factory()->create();
        $oldId = $this->issueRegistrationId($resident);
        $confirmation = $this->confirmRecord($resident, $oldId);

        $this->issueRegistrationId($resident, keepPreview: true);
        $this->post(route('resident-register.store'), $this->registrationData($confirmation))
            ->assertRedirectToRoute('resident-register');
        $this->post(route('resident-register.check'), ['registration_id' => $oldId])->assertSessionHasErrors('registration_id');
        $this->assertNull($resident->account);
    }

    public function test_an_expired_registration_id_or_preview_cannot_activate_an_account(): void
    {
        $resident = Resident::factory()->create();
        $id = $this->issueRegistrationId($resident);
        $confirmation = $this->confirmRecord($resident, $id);
        $this->travel(11)->minutes();

        $this->post(route('resident-register.store'), $this->registrationData($confirmation))->assertRedirectToRoute('resident-register');
        $this->travel(30)->days();
        $this->post(route('resident-register.scan'), ['registration_id' => $id])->assertSessionHasErrors('registration_id');
        $this->assertNull($resident->account);
    }

    public function test_registration_cannot_override_an_account_linked_after_preview(): void
    {
        $resident = Resident::factory()->create();
        $confirmation = $this->confirmRecord($resident, $this->issueRegistrationId($resident));
        $existing = User::factory()->resident($resident)->create(['role' => 'pending']);

        $this->post(route('resident-register.store'), $this->registrationData($confirmation))->assertRedirectToRoute('resident-register');

        $this->assertSame('pending', $existing->fresh()->role);
        $this->assertSame($existing->id, $resident->account()->sole()->id);
        $this->assertGuest();
    }

    public function test_a_resident_with_a_login_cannot_receive_a_registration_id(): void
    {
        $existing = User::factory()->resident(Resident::factory()->create())->create();
        $resident = $existing->resident;
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('residents.account.edit', $resident))->assertOk()->assertDontSeeText('Issue registration ID');
        $this->post(route('residents.account.issue-registration', $resident))->assertSessionHasErrors('registration_id');
        $this->assertNull($resident->fresh()->portal_registration_hash);
        $this->assertSame($existing->id, $resident->account()->sole()->id);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_administrators_can_issue_registration_ids(string $role): void
    {
        $resident = Resident::factory()->create();
        $url = route('residents.account.issue-registration', $resident);
        $this->post($url)->assertRedirectToRoute('login');
        $this->actingAs(User::factory()->create(['role' => $role]))->post($url)->assertForbidden();

        $this->assertNull($resident->fresh()->portal_registration_hash);
    }

    public function test_an_administrator_can_verify_and_link_an_existing_resident_record(): void
    {
        $accessRequest = ResidentAccessRequest::factory()->create();
        $resident = Resident::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('resident-access.index'))
            ->assertRedirect(route('residents.index', ['legacy' => 1]).'#legacy-resident-requests');
        $this->get(route('residents.index', ['legacy' => 1]))->assertOk()
            ->assertSeeText('Earlier resident account requests')->assertSeeText($accessRequest->user->name);
        $this->get(route('resident-access.show', $accessRequest))->assertOk()->assertSeeText($resident->full_name);

        $this->put(route('resident-access.update', $accessRequest), [
            'decision' => 'approved', 'resident_id' => $resident->id, 'review_message' => 'Verified at the barangay office.',
        ])->assertRedirectToRoute('resident-access.show', $accessRequest);

        $this->assertSame('approved', $accessRequest->fresh()->status);
        $this->assertSame($admin->id, $accessRequest->fresh()->reviewed_by);
        $this->assertSame('resident', $accessRequest->user->fresh()->role);
        $this->assertSame($resident->id, $accessRequest->user->fresh()->resident_id);
        $this->actingAs($accessRequest->user->fresh())->get(route('portal.index'))->assertOk();
    }

    public function test_approval_cannot_take_over_an_existing_resident_account(): void
    {
        $resident = Resident::factory()->create();
        $existing = User::factory()->resident($resident)->create();
        $accessRequest = ResidentAccessRequest::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->put(route('resident-access.update', $accessRequest), [
            'decision' => 'approved', 'resident_id' => $resident->id, 'review_message' => 'Attempted link.',
        ])->assertSessionHasErrors('resident_id');

        $this->assertSame('pending', $accessRequest->fresh()->status);
        $this->assertNull($accessRequest->user->fresh()->resident_id);
        $this->assertSame($existing->id, $resident->account()->sole()->id);
    }

    public function test_declining_a_request_keeps_access_blocked_and_shows_the_review_reply_to_the_applicant(): void
    {
        $accessRequest = ResidentAccessRequest::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->put(route('resident-access.update', $accessRequest), [
            'decision' => 'declined', 'review_message' => 'Please visit the barangay office to verify your address.',
        ])->assertRedirectToRoute('resident-access.show', $accessRequest);

        $this->assertSame('declined', $accessRequest->fresh()->status);
        $this->assertSame('pending', $accessRequest->user->fresh()->role);
        $this->actingAs($accessRequest->user->fresh())->get(route('resident-access.status'))->assertOk()->assertSeeText('Please visit the barangay office to verify your address.');
        $this->get(route('portal.index'))->assertForbidden();
    }

    public function test_reviewed_requests_cannot_be_processed_twice(): void
    {
        $accessRequest = ResidentAccessRequest::factory()->create(['status' => 'declined']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->put(route('resident-access.update', $accessRequest), ['decision' => 'declined', 'review_message' => 'A second review.'])->assertSessionHasErrors('decision');

        $this->assertNull($accessRequest->fresh()->reviewed_at);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_account_request_review_is_restricted_to_administrators(string $role): void
    {
        $accessRequest = ResidentAccessRequest::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('resident-access.index'))->assertForbidden();
        $this->get(route('resident-access.show', $accessRequest))->assertForbidden();
        $this->put(route('resident-access.update', $accessRequest), ['decision' => 'approved'])->assertForbidden();
        $this->assertSame('pending', $accessRequest->fresh()->status);
    }

    public static function nonAdminRoles(): array
    {
        return ['resident' => ['resident'], 'health' => ['health'], 'finance' => ['finance'], 'emergency' => ['emergency'], 'pending' => ['pending']];
    }

    public function test_pending_resident_applicants_are_excluded_from_staff_account_management(): void
    {
        $accessRequest = ResidentAccessRequest::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('users.index'))->assertOk()->assertDontSeeText($accessRequest->user->email);
        $this->get(route('users.edit', $accessRequest->user))->assertNotFound();
        $this->put(route('users.update', $accessRequest->user), [])->assertNotFound();
    }

    public function test_request_status_cannot_be_used_to_read_another_applicants_reply(): void
    {
        $own = ResidentAccessRequest::factory()->create(['review_message' => 'OWN REPLY']);
        $other = ResidentAccessRequest::factory()->create(['review_message' => 'OTHER PRIVATE REPLY']);

        $this->actingAs($own->user)->get(route('resident-access.status', ['user_id' => $other->user_id]))
            ->assertOk()->assertSeeText('OWN REPLY')->assertDontSeeText('OTHER PRIVATE REPLY');
    }

    public function test_registration_requires_a_session_confirmation_and_valid_credentials(): void
    {
        $this->post(route('resident-register.store'), $this->registrationData('forged'))->assertRedirectToRoute('resident-register');
        $resident = Resident::factory()->create();
        $confirmation = $this->confirmRecord($resident, $this->issueRegistrationId($resident));

        $this->post(route('resident-register.store'), $this->registrationData('forged'))
            ->assertRedirectToRoute('resident-register.confirm')->assertSessionHasErrors('registration_confirmation');
        $this->from(route('resident-register.confirm'))->post(route('resident-register.store'), [
            'registration_confirmation' => $confirmation, 'email' => 'invalid', 'password' => 'short',
        ])->assertSessionHasErrors(['email', 'password'])->assertSessionMissing('_old_input.password');
        $this->assertNull($resident->account);
        $this->assertGuest();

        $this->followingRedirects()->from(route('resident-register.confirm'))->post(route('resident-register.store'), [
            'registration_confirmation' => $confirmation, 'email' => ['invalid'], 'password' => 'short',
        ])->assertOk()->assertSeeText('The email field must be a string.');
    }

    public function test_registration_cannot_reuse_an_existing_sign_in_email(): void
    {
        $resident = Resident::factory()->create();
        $confirmation = $this->confirmRecord($resident, $this->issueRegistrationId($resident));
        User::factory()->create(['email' => 'resident@example.com']);

        $this->from(route('resident-register.confirm'))->post(route('resident-register.store'), $this->registrationData($confirmation))
            ->assertSessionHasErrors('email');
        $this->assertNull($resident->account);
        $this->get(route('resident-register.confirm'))->assertOk()->assertSeeText($resident->full_name);
    }

    public function test_review_requires_a_decision_reply_and_linked_resident_on_approval(): void
    {
        $accessRequest = ResidentAccessRequest::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->put(route('resident-access.update', $accessRequest), ['decision' => 'approved'])
            ->assertSessionHasErrors(['resident_id', 'review_message']);

        $this->assertSame('pending', $accessRequest->fresh()->status);
    }

    public function test_staff_creation_cannot_assign_an_unlinked_resident_role(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $confirmation = $this->post(route('users.confirm.store', ['action' => 'create']), ['current_password' => 'password'])->assertRedirect();
        parse_str(parse_url($confirmation->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->post(route('users.store'), [
            'access_token' => $query['access'],
            'name' => 'Unlinked resident', 'email' => 'resident@example.com', 'role' => 'resident',
            'password' => 'residentpassword', 'password_confirmation' => 'residentpassword',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_pending_applicant_login_returns_to_the_verification_page(): void
    {
        $accessRequest = ResidentAccessRequest::factory()->create();

        $this->post(route('login'), ['email' => $accessRequest->user->email, 'password' => 'password'])
            ->assertRedirectToRoute('resident-access.status');

        $this->assertAuthenticatedAs($accessRequest->user);
    }

    private function issueRegistrationId(Resident $resident, bool $keepPreview = false, ?string $registrationOrigin = null): string
    {
        config(['app.portal_registration_origin' => $registrationOrigin]);
        $admin = User::query()->where('role', 'admin')->first() ?? User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('residents.account.issue-registration', $resident))
            ->assertRedirectToRoute('residents.account.edit', $resident);
        $id = session('issued_registration.id');
        $issued = $this->get(route('residents.account.edit', $resident))->assertOk()
            ->assertSee($id)->assertSeeText('Download QR code')
            ->assertSee('data-qr-title="Resident account registration"', false)
            ->assertSeeText('Open QR display');
        $this->assertStringContainsString('no-store', $issued->headers->get('Cache-Control'));
        $registrationUrl = $registrationOrigin === null
            ? route('resident-register')
            : $registrationOrigin.route('resident-register', absolute: false);
        $this->assertSame(RegistrationQrCode::image($registrationUrl.'#register='.$id), $issued->viewData('registrationQr'));
        if ($registrationOrigin !== null) {
            $issued->assertDontSeeText('This QR points to the address on this computer.');
        }
        $this->get(route('residents.account.edit', $resident))->assertOk()
            ->assertDontSee($id)->assertDontSee('Private portal registration QR code');
        $this->assertSame(hash('sha256', $id), $resident->fresh()->portal_registration_hash);
        if ($keepPreview) {
            auth()->guard()->logoutCurrentDevice();
        } else {
            $this->post(route('logout'))->assertRedirect();
        }

        return $id;
    }

    private function confirmRecord(Resident $resident, string $registrationId): string
    {
        $this->from(route('resident-register'))->post(route('resident-register.check'), ['registration_id' => $registrationId])
            ->assertRedirectToRoute('resident-register.confirm');
        $preview = $this->get(route('resident-register.confirm'))->assertOk()
            ->assertSeeText($resident->full_name)->assertDontSee($registrationId)
            ->assertDontSeeText($resident->contact_phone ?? 'Unused contact value');
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));

        return $preview->viewData('confirmation');
    }

    private function registrationData(string $confirmation): array
    {
        return [
            'registration_confirmation' => $confirmation,
            'email' => 'resident@example.com',
            'password' => 'resident-password',
            'password_confirmation' => 'resident-password',
        ];
    }
}
