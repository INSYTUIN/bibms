<?php

namespace Tests\Feature;

use App\EvacuationAttendance;
use App\Models\EvacuationCenter;
use App\Models\EvacuationStay;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EvacuationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_emergency_staff_can_register_and_edit_a_mapped_center_and_open_its_dashboard(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'emergency']));
        $this->get(route('evacuations.create'))->assertOk()->assertSee('data-map-picker', false);

        $details = [
            'name' => 'Test center', 'address' => 'Test address', 'is_open' => '1',
            'latitude' => '6.731522', 'longitude' => '125.361111', 'capacity' => '20',
        ];
        $response = $this->post(route('evacuations.store'), $details)->assertSessionHasNoErrors();
        $center = EvacuationCenter::sole();
        $response->assertRedirectToRoute('evacuations.show', $center);
        $this->assertSame('EV-0001', $center->reference);
        $this->assertSame('6.731522', $center->latitude);
        $this->assertSame('125.361111', $center->longitude);
        $this->get(route('evacuations.index'))->assertOk()
            ->assertSeeText(['Open centers', 'Current evacuees', 'Arrivals and departures']);
        $this->get(route('evacuations.show', $center))->assertOk()
            ->assertSeeText(['EV-0001', 'Check in QR', 'Sign out QR', 'Attendance log'])
            ->assertSee('data:image/svg+xml;base64,', false)
            ->assertSee('data-qr-title="Check in · Test center"', false)
            ->assertSee('data-qr-title="Sign out · Test center"', false)
            ->assertSee('bibms-qr-display.js')
            ->assertSee('data-evacuation-map', false)
            ->assertSee('https://www.openstreetmap.org/?mlat=6.731522&amp;mlon=125.361111#map=17/6.731522/125.361111', false);

        $this->put(route('evacuations.update', $center), array_replace($details, ['is_open' => '0', 'capacity' => null]))
            ->assertRedirectToRoute('evacuations.show', $center);
        $this->assertFalse($center->fresh()->is_open);
        $this->get(route('evacuations.show', $center))->assertOk()->assertSeeText('Closed to arrivals');
    }

    public function test_center_details_reject_out_of_range_locations_and_invalid_capacity(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->from(route('evacuations.create'))->followingRedirects()->post(route('evacuations.store'), [
            'name' => 'Test center', 'latitude' => ['invalid'], 'longitude' => 181, 'capacity' => -1, 'is_open' => 'other',
        ])->assertOk()->assertSeeText('The address field is required.');

        $this->assertDatabaseCount('evacuation_centers', 0);
    }

    #[DataProvider('staffPermissions')]
    public function test_staff_access_checks_on_center_writes_and_private_attendance(string $role, bool $allowed): void
    {
        $center = EvacuationCenter::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));

        if ($allowed) {
            $this->get(route('evacuations.index'))->assertOk();
            $this->get(route('evacuations.show', $center))->assertOk();
        } else {
            $this->get(route('evacuations.show', $center))->assertForbidden();
            $this->post(route('evacuations.store'), [])->assertForbidden();
            $this->put(route('evacuations.update', $center), [])->assertForbidden();
            $this->post(route('evacuations.record', $center), [])->assertForbidden();
            $this->post(route('evacuations.rotate', $center))->assertForbidden();
        }
        $this->assertDatabaseCount('evacuation_stays', 0);
    }

    public static function staffPermissions(): array
    {
        return [['admin', true], ['emergency', true], ['health', false], ['finance', false], ['pending', false], ['resident', false]];
    }

    public function test_scan_link_keeps_its_destination_through_login_and_requires_confirmation_before_writing(): void
    {
        $center = EvacuationCenter::factory()->create();
        $resident = User::factory()->resident()->create();
        $code = app(EvacuationAttendance::class)->code($center, 'in');
        $link = route('portal.evacuations.review', ['code' => $code]);
        $this->get($link)->assertRedirectToRoute('login');
        $this->post(route('login'), ['email' => $resident->email, 'password' => 'password'])->assertRedirect($link);
        $this->get($link)->assertOk()->assertSeeText(['Confirm check-in', $center->name]);
        $this->assertDatabaseCount('evacuation_stays', 0);

        $this->post(route('portal.evacuations.record'), ['code' => $code, 'resident_id' => 999, 'action' => 'out'])
            ->assertRedirectToRoute('portal.evacuations.index');
        $stay = EvacuationStay::sole();
        $this->assertSame($resident->resident_id, $stay->resident_id);
        $this->assertSame($center->id, $stay->evacuation_center_id);
        $this->assertNull($stay->checked_out_at);
    }

    public function test_count_tracks_arrivals_sign_outs_and_returns_without_duplicate_active_stays(): void
    {
        $center = EvacuationCenter::factory()->create();
        $second = EvacuationCenter::factory()->create();
        $resident = User::factory()->resident()->create();
        $attendance = app(EvacuationAttendance::class);
        $this->actingAs($resident);

        foreach (['in', 'in'] as $action) {
            $this->post(route('portal.evacuations.record'), ['code' => $attendance->code($center, $action)])->assertSessionHasNoErrors();
        }
        $this->post(route('portal.evacuations.record'), ['code' => $attendance->code($second, 'in')])->assertSessionHasErrors('attendance');
        $this->post(route('portal.evacuations.record'), ['code' => $attendance->code($second, 'out')])->assertSessionHasErrors('attendance');
        $this->assertDatabaseCount('evacuation_stays', 1);
        $this->assertSame(1, $center->occupants()->count());
        $this->get(route('portal.evacuations.index'))->assertOk()->assertSeeText('1 currently inside')->assertSeeText('Scan the center’s sign-out code');

        $this->post(route('portal.evacuations.record'), ['code' => $attendance->code($center, 'out')])->assertSessionHasNoErrors();
        $this->post(route('portal.evacuations.record'), ['code' => $attendance->code($center, 'out')])->assertSessionHasErrors('attendance');
        $this->assertNotNull(EvacuationStay::sole()->checked_out_at);
        $this->assertSame(0, $center->occupants()->count());

        $this->post(route('portal.evacuations.record'), ['code' => $attendance->code($second, 'in')])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('evacuation_stays', 2);
        $this->assertSame($second->id, EvacuationStay::whereNull('checked_out_at')->sole()->evacuation_center_id);
    }

    public function test_staff_can_assist_without_a_resident_login_and_closure_still_allows_departures(): void
    {
        $center = EvacuationCenter::factory()->create();
        $person = Resident::factory()->create();
        $operator = User::factory()->create(['role' => 'emergency']);
        $this->actingAs($operator);
        $url = route('evacuations.record', $center);
        $this->post($url, ['resident_reference' => 'RES-999999', 'action' => 'in'])->assertSessionHasErrors('resident_reference');
        $this->post($url, ['resident_reference' => $person->reference, 'action' => 'in'])->assertSessionHasNoErrors();

        $center->update(['is_open' => false]);
        $this->post($url, ['resident_reference' => $person->reference, 'action' => 'out'])->assertSessionHasNoErrors();
        $this->post($url, ['resident_reference' => $person->reference, 'action' => 'in'])->assertSessionHasErrors('attendance');

        $stay = EvacuationStay::sole();
        $this->assertSame($operator->id, $stay->checked_in_by);
        $this->assertSame($operator->id, $stay->checked_out_by);
        $this->assertSame(0, $center->occupants()->count());
    }

    public function test_replaced_and_tampered_codes_cannot_record_attendance(): void
    {
        $center = EvacuationCenter::factory()->create();
        $old = app(EvacuationAttendance::class)->code($center, 'in');
        $this->actingAs(User::factory()->create(['role' => 'emergency']))
            ->post(route('evacuations.rotate', $center))->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->resident()->create());

        $valid = app(EvacuationAttendance::class)->code($center->fresh(), 'in');
        foreach ([$old, str_replace('-IN-', '-OUT-', $valid), 'invalid'] as $code) {
            $this->get(route('portal.evacuations.review', ['code' => $code]))->assertRedirectToRoute('portal.evacuations.index')
                ->assertSessionHasErrors('code');
            $this->post(route('portal.evacuations.record'), ['code' => $code])->assertSessionHasErrors('code');
        }
        $this->assertDatabaseCount('evacuation_stays', 0);
    }

    public function test_daily_graph_counts_arrivals_and_departures_in_manila_and_scopes_center_totals(): void
    {
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 15)->setTime(12, 0));
        $center = EvacuationCenter::factory()->create();
        EvacuationStay::factory()->for($center)->create([
            'checked_in_at' => '2026-12-14 15:59:59',
            'checked_out_at' => '2026-12-14 16:01:00',
        ]);
        EvacuationStay::factory()->for($center)->create(['checked_in_at' => '2026-12-14 16:10:00']);
        EvacuationStay::factory()->create(['checked_in_at' => '2026-12-14 16:15:00']);

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $overview = $this->get(route('evacuations.index'))->assertOk()->viewData('daily');
        $detail = $this->get(route('evacuations.show', $center))->assertOk()->viewData('daily');
        $this->assertSame(['date' => 'Dec 15', 'arrivals' => 2, 'departures' => 1], $overview[6]);
        $this->assertSame(['date' => 'Dec 15', 'arrivals' => 1, 'departures' => 1], $detail[6]);
        $this->assertSame(['date' => 'Dec 14', 'arrivals' => 1, 'departures' => 0], $detail[5]);
    }

    public function test_resident_map_shows_locations_and_counts_without_other_evacuee_details(): void
    {
        $person = Resident::factory()->create(['first_name' => 'Private Evacuee']);
        $center = EvacuationCenter::factory()->create();
        EvacuationStay::factory()->for($person)->for($center)->create();

        $this->get(route('portal.evacuations.index'))->assertRedirectToRoute('login');
        $this->actingAs(User::factory()->resident()->create())->get(route('portal.evacuations.index'))->assertOk()
            ->assertSeeText([$center->name, '1 currently inside', 'Choose barcode photo', 'Enter code manually'])
            ->assertSee(['data-evacuation-map', 'data-evacuation-scanner'], false)
            ->assertDontSeeText($person->full_name);
    }
}
