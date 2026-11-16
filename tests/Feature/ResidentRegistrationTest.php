<?php

namespace Tests\Feature;

use App\Models\Resident;
use App\Models\ResidentAccessRequest;
use App\Models\User;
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
        $this->get(route('resident-register'))->assertOk()->assertSeeText('Request resident access');
    }

    public function test_self_registration_creates_a_pending_account_without_accepting_privileged_fields(): void
    {
        $resident = Resident::factory()->create();

        $this->post(route('resident-register.store'), $this->registrationData() + [
            'role' => 'admin', 'resident_id' => $resident->id, 'email_verified_at' => '2020-01-01',
            'status' => 'approved', 'reviewed_by' => 99999,
        ])->assertRedirectToRoute('resident-access.status');

        $account = User::query()->sole();
        $this->assertAuthenticatedAs($account);
        $this->assertSame('pending', $account->role);
        $this->assertNull($account->resident_id);
        $this->assertNull($account->email_verified_at);
        $this->assertTrue(Hash::check('resident-password', $account->password));
        $this->assertSame('pending', $account->accessRequest->status);
        $this->assertNull($account->accessRequest->reviewed_by);
        $this->get(route('portal.index'))->assertForbidden();
        $this->get(route('home'))->assertRedirectToRoute('resident-access.status');
        $this->get(route('resident-access.status'))->assertOk()->assertSeeText('Awaiting verification');
    }

    public function test_an_administrator_can_verify_and_link_an_existing_resident_record(): void
    {
        $accessRequest = ResidentAccessRequest::factory()->create();
        $resident = Resident::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('resident-access.index'))->assertOk()->assertSeeText($accessRequest->user->name);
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

    public function test_invalid_registration_does_not_create_an_account_or_request(): void
    {
        $this->post(route('resident-register.store'), [
            'email' => 'invalid', 'password' => 'short', 'birth_date' => '2999-01-01',
        ])->assertSessionHasErrors(['name', 'email', 'password', 'birth_date', 'address', 'contact_phone']);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('resident_access_requests', 0);
        $this->assertGuest();
    }

    public function test_registration_cannot_reuse_an_existing_sign_in_email(): void
    {
        User::factory()->create(['email' => 'resident@example.com']);

        $this->post(route('resident-register.store'), $this->registrationData())->assertSessionHasErrors('email');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('resident_access_requests', 0);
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

    private function registrationData(): array
    {
        return ['name' => 'Ana Santos', 'email' => 'resident@example.com', 'password' => 'resident-password', 'password_confirmation' => 'resident-password', 'birth_date' => '1990-01-01', 'address' => 'Purok 1, Balutakay', 'contact_phone' => '09171234567'];
    }
}
