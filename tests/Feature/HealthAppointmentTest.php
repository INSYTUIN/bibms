<?php

namespace Tests\Feature;

use App\Models\HealthAppointment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HealthAppointmentTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_residents_request_their_own_appointments_with_encrypted_reasons_and_no_forged_status(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01 08:00:00', 'Asia/Manila'));
        $resident = User::factory()->resident()->create();
        $this->actingAs($resident)->get(route('portal.appointments.create'))->assertOk();

        $this->post(route('portal.appointments.store'), $this->appointmentData() + [
            'user_id' => 99999, 'resident_id' => 99999, 'status' => 'confirmed', 'scheduled_at' => '2020-03-02 02:00:00',
        ])->assertRedirectToRoute('portal.appointments.show', HealthAppointment::query()->sole());

        $appointment = HealthAppointment::query()->sole();
        $this->assertSame($resident->id, $appointment->user_id);
        $this->assertSame($resident->resident_id, $appointment->resident_id);
        $this->assertSame('requested', $appointment->status);
        $this->assertNull($appointment->scheduled_at);
        $this->assertSame('PRIVATE REASON', $appointment->appointment_reason);
        $this->assertStringNotContainsString('PRIVATE REASON', DB::table('health_appointments')->value('appointment_reason'));
        $this->assertArrayNotHasKey('appointment_reason', $appointment->toArray());
        $this->assertDatabaseCount('health_appointment_updates', 1);
        $this->get(route('portal.appointments.show', $appointment))->assertOk()->assertSeeText('PRIVATE REASON');
    }

    public function test_invalid_appointment_requests_do_not_store_or_flash_private_reasons(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01', 'Asia/Manila'));
        $this->actingAs(User::factory()->resident()->create());

        $this->post(route('portal.appointments.store'), [
            'appointment_reason' => 'SECRET HEALTH DETAIL', 'service_type' => 'invalid',
            'preferred_date' => '2020-02-29', 'preferred_period' => 'night',
        ])->assertSessionHasErrors(['service_type', 'preferred_date', 'preferred_period', 'contact_phone'])
            ->assertSessionMissing('_old_input.appointment_reason');

        $this->assertDatabaseCount('health_appointments', 0);
    }

    public function test_appointment_requests_cannot_be_more_than_180_days_ahead(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01', 'Asia/Manila'));
        $this->actingAs(User::factory()->resident()->create());

        $this->post(route('portal.appointments.store'), array_replace($this->appointmentData(), ['preferred_date' => '2021-03-01']))
            ->assertSessionHasErrors('preferred_date');

        $this->assertDatabaseCount('health_appointments', 0);
    }

    public function test_repeated_requests_for_the_same_service_date_and_period_do_not_duplicate_appointments(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01', 'Asia/Manila'));
        $this->actingAs(User::factory()->resident()->create());
        $this->post(route('portal.appointments.store'), $this->appointmentData())->assertRedirect();

        $this->post(route('portal.appointments.store'), $this->appointmentData())->assertSessionHasErrors('preferred_date');

        $this->assertDatabaseCount('health_appointments', 1);
        $this->assertDatabaseCount('health_appointment_updates', 1);
    }

    public function test_cancelled_requests_can_be_requested_again(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01', 'Asia/Manila'));
        $resident = User::factory()->resident()->create();
        HealthAppointment::factory()->create(['user_id' => $resident->id, 'resident_id' => $resident->resident_id, 'preferred_date' => '2020-03-02', 'status' => 'cancelled']);
        $this->actingAs($resident);

        $this->post(route('portal.appointments.store'), $this->appointmentData())->assertRedirect();

        $this->assertDatabaseCount('health_appointments', 2);
    }

    public function test_other_residents_cannot_view_or_cancel_an_appointment_or_see_it_in_their_dashboard(): void
    {
        $appointment = HealthAppointment::factory()->create(['appointment_reason' => 'OTHER PRIVATE REASON']);
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('portal.appointments.show', $appointment))->assertNotFound();
        $this->put(route('portal.appointments.update', $appointment), ['version' => 1])->assertNotFound();
        $this->get(route('portal.appointments.index'))->assertOk()->assertDontSeeText($appointment->reference);
        $this->get(route('portal.index'))->assertOk()->assertViewHas('appointmentCount', 0)->assertDontSeeText('OTHER PRIVATE REASON');
        $this->assertSame('requested', $appointment->fresh()->status);
    }

    #[DataProvider('healthStaff')]
    public function test_health_staff_can_confirm_a_schedule_in_manila_and_residents_receive_the_reply(string $role): void
    {
        $this->travelTo(Carbon::parse('2020-03-01', 'Asia/Manila'));
        $appointment = HealthAppointment::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));
        $this->get(route('appointments.index'))->assertOk()->assertSeeText($appointment->reference);
        $this->get(route('appointments.show', $appointment))->assertOk()->assertSeeText('Appointment request details.');

        $this->put(route('appointments.update', $appointment), [
            'version' => 1, 'status' => 'confirmed', 'scheduled_at' => '2020-03-02T09:30',
            'resident_message' => 'Please come at 9:30 AM and bring your health card.',
        ])->assertRedirectToRoute('appointments.show', $appointment);

        $this->assertSame('confirmed', $appointment->fresh()->status);
        $this->assertSame('2020-03-02 01:30:00', $appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertSame(2, $appointment->fresh()->version);
        $this->assertDatabaseCount('health_appointment_updates', 1);
        $this->actingAs($appointment->user)->get(route('portal.appointments.show', $appointment))->assertOk()
            ->assertSeeText('Please come at 9:30 AM and bring your health card.');
    }

    public static function healthStaff(): array
    {
        return ['admin' => ['admin'], 'health' => ['health']];
    }

    #[DataProvider('nonHealthRoles')]
    public function test_other_roles_cannot_review_health_appointments(string $role): void
    {
        $appointment = HealthAppointment::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('appointments.index'))->assertForbidden();
        $this->get(route('appointments.show', $appointment))->assertForbidden();
        $this->put(route('appointments.update', $appointment), [])->assertForbidden();
        $this->assertSame('requested', $appointment->fresh()->status);
    }

    public static function nonHealthRoles(): array
    {
        return ['resident' => ['resident'], 'emergency' => ['emergency'], 'finance' => ['finance'], 'pending' => ['pending']];
    }

    public function test_guest_staff_appointment_routes_require_login(): void
    {
        $appointment = HealthAppointment::factory()->create();

        $this->get(route('appointments.index'))->assertRedirectToRoute('login');
        $this->get(route('appointments.show', $appointment))->assertRedirectToRoute('login');
        $this->put(route('appointments.update', $appointment), [])->assertRedirectToRoute('login');
    }

    public function test_confirmation_requires_a_future_schedule_and_a_resident_reply(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01', 'Asia/Manila'));
        $appointment = HealthAppointment::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'health']));

        $this->put(route('appointments.update', $appointment), ['version' => 1, 'status' => 'confirmed'])->assertSessionHasErrors(['scheduled_at', 'resident_message']);
        $this->put(route('appointments.update', $appointment), ['version' => 1, 'status' => 'confirmed', 'scheduled_at' => '2020-02-29T10:00', 'resident_message' => 'A reply.'])->assertSessionHasErrors('scheduled_at');
        $this->assertSame('requested', $appointment->fresh()->status);
        $this->assertDatabaseCount('health_appointment_updates', 0);
    }

    public function test_stale_staff_updates_cannot_overwrite_a_resident_cancellation(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01', 'Asia/Manila'));
        $appointment = HealthAppointment::factory()->create(['status' => 'cancelled', 'version' => 2]);
        $this->actingAs(User::factory()->create(['role' => 'health']));

        $this->put(route('appointments.update', $appointment), [
            'version' => 1, 'status' => 'confirmed', 'scheduled_at' => '2020-03-02T09:00', 'resident_message' => 'Confirmed.',
        ])->assertSessionHasErrors('version');

        $this->assertSame('cancelled', $appointment->fresh()->status);
        $this->assertDatabaseCount('health_appointment_updates', 0);
    }

    #[DataProvider('invalidTransitions')]
    public function test_invalid_status_transitions_preserve_the_appointment(string $current, string $next): void
    {
        $appointment = HealthAppointment::factory()->create(['status' => $current]);
        $this->actingAs(User::factory()->create(['role' => 'health']));

        $this->put(route('appointments.update', $appointment), ['version' => 1, 'status' => $next, 'resident_message' => 'Reply.'])->assertSessionHasErrors('status');

        $this->assertSame($current, $appointment->fresh()->status);
        $this->assertDatabaseCount('health_appointment_updates', 0);
    }

    public static function invalidTransitions(): array
    {
        return ['requested to completed' => ['requested', 'completed'], 'confirmed to declined' => ['confirmed', 'declined'],
            'completed' => ['completed', 'cancelled'], 'declined' => ['declined', 'cancelled'], 'cancelled' => ['cancelled', 'declined']];
    }

    public function test_a_future_confirmed_appointment_cannot_be_marked_completed_early(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01', 'Asia/Manila'));
        $appointment = HealthAppointment::factory()->create(['status' => 'confirmed', 'scheduled_at' => '2020-03-02 01:00:00']);
        $this->actingAs(User::factory()->create(['role' => 'health']));

        $this->put(route('appointments.update', $appointment), ['version' => 1, 'status' => 'completed', 'resident_message' => 'Completed.'])->assertSessionHasErrors('status');

        $this->assertSame('confirmed', $appointment->fresh()->status);
    }

    public function test_staff_can_complete_a_past_confirmed_appointment_and_preserve_its_schedule(): void
    {
        $this->travelTo(Carbon::parse('2020-03-03', 'Asia/Manila'));
        $appointment = HealthAppointment::factory()->create(['status' => 'confirmed', 'scheduled_at' => '2020-03-02 01:00:00']);
        $this->actingAs(User::factory()->create(['role' => 'health']));

        $this->put(route('appointments.update', $appointment), ['version' => 1, 'status' => 'completed', 'resident_message' => 'Visit completed.'])->assertRedirectToRoute('appointments.show', $appointment);

        $this->assertSame('completed', $appointment->fresh()->status);
        $this->assertSame('2020-03-02 01:00:00', $appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('health_appointment_updates', 1);
    }

    #[DataProvider('cancellableStatuses')]
    public function test_residents_can_cancel_their_active_requests(string $status): void
    {
        $appointment = HealthAppointment::factory()->create(['status' => $status]);
        $this->actingAs($appointment->user);

        $this->put(route('portal.appointments.update', $appointment), ['version' => 1, 'status' => 'completed'])->assertRedirectToRoute('portal.appointments.show', $appointment);

        $this->assertSame('cancelled', $appointment->fresh()->status);
        $this->assertSame(2, $appointment->fresh()->version);
        $this->assertDatabaseCount('health_appointment_updates', 1);
    }

    public static function cancellableStatuses(): array
    {
        return ['requested' => ['requested'], 'confirmed' => ['confirmed']];
    }

    public function test_stale_cancellation_cannot_overwrite_a_newer_schedule(): void
    {
        $appointment = HealthAppointment::factory()->create(['status' => 'confirmed', 'version' => 2]);

        $this->actingAs($appointment->user)->put(route('portal.appointments.update', $appointment), ['version' => 1])->assertSessionHasErrors('version');

        $this->assertSame('confirmed', $appointment->fresh()->status);
        $this->assertDatabaseCount('health_appointment_updates', 0);
    }

    public function test_appointment_messages_are_escaped_in_staff_and_resident_views(): void
    {
        $markup = '<script>alert("appointment")</script>';
        $appointment = HealthAppointment::factory()->create(['appointment_reason' => $markup, 'resident_message' => $markup]);
        $this->actingAs($appointment->user)->get(route('portal.appointments.show', $appointment))->assertOk()->assertSee($markup)->assertDontSee($markup, false);
        $this->actingAs(User::factory()->create(['role' => 'health']))->get(route('appointments.show', $appointment))->assertOk()->assertSee($markup)->assertDontSee($markup, false);
    }

    private function appointmentData(): array
    {
        return ['service_type' => 'consultation', 'preferred_date' => '2020-03-02', 'preferred_period' => 'morning', 'appointment_reason' => 'PRIVATE REASON', 'contact_phone' => '09171234567'];
    }
}
