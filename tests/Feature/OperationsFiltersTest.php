<?php

namespace Tests\Feature;

use App\Models\BarangayProject;
use App\Models\Budget;
use App\Models\EmergencyIncident;
use App\Models\EvacuationCenter;
use App\Models\EvacuationStay;
use App\Models\FinanceTransaction;
use App\Models\HealthAppointment;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OperationsFiltersTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_purok_rankings_use_live_totals_even_with_directory_filters(): void
    {
        $mostResidents = Purok::factory()->create(['name' => 'Purok 1']);
        $mostHouseholds = Purok::factory()->create(['name' => 'Purok 2']);
        $empty = Purok::factory()->create(['name' => 'Purok 3']);
        $household = Household::factory()->for($mostResidents)->create();
        Resident::factory()->count(3)->for($household)->create();
        Household::factory()->count(2)->for($mostHouseholds)->create();
        $this->actingAs(User::factory()->make(['role' => 'health']));

        $response = $this->get(route('puroks.index', ['q' => 'Purok', 'households' => 'without', 'sort' => 'most_households']))
            ->assertOk()->assertSeeText('Most registered residents')->assertSeeText('Most registered households');
        $this->assertSame([$empty->id], $response->viewData('puroks')->pluck('id')->all());
        $this->assertSame($mostResidents->id, $response->viewData('rankings')['residents']['puroks']->first()->id);
        $this->assertSame($mostHouseholds->id, $response->viewData('rankings')['households']['puroks']->first()->id);
        $this->assertSame(2, $response->viewData('emptyHouseholds'));

        $sorted = $this->get(route('puroks.index', ['sort' => 'most_households']))->assertOk()->viewData('puroks');
        $this->assertSame([$mostHouseholds->id, $mostResidents->id, $empty->id], $sorted->pluck('id')->all());
    }

    public function test_emergency_filters_keep_inclusive_manila_dates_and_applied_sort(): void
    {
        $before = EmergencyIncident::factory()->create(['category' => 'other', 'reported_at' => '2026-12-14 15:59:59']);
        $last = EmergencyIncident::factory()->create(['title' => 'A later report', 'category' => 'other', 'reported_at' => '2026-12-15 15:59:59']);
        $first = EmergencyIncident::factory()->create(['title' => 'Z midnight report', 'category' => 'other', 'reported_at' => '2026-12-14 16:00:00']);
        EmergencyIncident::factory()->create(['category' => 'other', 'reported_at' => '2026-12-15 16:00:00']);
        $this->actingAs(User::factory()->make(['role' => 'emergency']));

        $response = $this->get(route('emergency.index', ['category' => 'other', 'from' => '2026-12-15', 'to' => '2026-12-15', 'sort' => 'title']))
            ->assertOk()->assertDontSeeText($before->reference);
        $this->assertSame([$last->id, $first->id], $response->viewData('incidents')->pluck('id')->all());
    }

    public function test_operation_filters_reject_invalid_values_before_querying(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'emergency']));
        $base = route('emergency.index');

        $this->from($base)->get(route('emergency.index', [
            'from' => '2026-12-15', 'to' => '2026-12-14', 'sort' => 'password', 'category' => ['other'],
        ]))->assertRedirect($base)->assertSessionHasErrors(['to', 'sort', 'category']);
    }

    public function test_health_visits_and_appointments_combine_filters_with_sorting(): void
    {
        $resident = Resident::factory()->create(['first_name' => 'Ana', 'last_name' => 'Santos']);
        $account = User::factory()->resident()->create(['resident_id' => $resident->id]);
        $earlier = HealthRecord::factory()->for($resident)->create(['service_type' => 'wellness', 'visited_on' => '2026-12-02']);
        $later = HealthRecord::factory()->for($resident)->create(['service_type' => 'wellness', 'visited_on' => '2026-12-05']);
        HealthRecord::factory()->for($resident)->create(['service_type' => 'consultation', 'visited_on' => '2026-12-03']);
        $appointment = HealthAppointment::factory()->for($account)->create(['preferred_date' => '2026-12-16']);
        HealthAppointment::factory()->create(['preferred_date' => '2026-12-16']);
        $this->actingAs(User::factory()->make(['role' => 'health']));

        $visits = $this->get(route('health.index', [
            'q' => 'Ana Santos', 'service_type' => 'wellness', 'from' => '2026-12-02', 'to' => '2026-12-05', 'sort' => 'oldest',
        ]))->assertOk()->viewData('records');
        $this->assertSame([$earlier->id, $later->id], $visits->pluck('id')->all());

        $appointments = $this->get(route('appointments.index', [
            'q' => $appointment->reference, 'service_type' => 'consultation', 'to' => '2026-12-16', 'sort' => 'latest',
        ]))->assertOk()->viewData('appointments');
        $this->assertSame([$appointment->id], $appointments->pluck('id')->all());
    }

    public function test_evacuation_center_and_attendance_filters_keep_scope(): void
    {
        $first = EvacuationCenter::factory()->create(['name' => 'East shelter', 'address' => 'Balutakay', 'is_open' => true]);
        $second = EvacuationCenter::factory()->create(['name' => 'West shelter', 'address' => 'Balutakay', 'is_open' => true]);
        $outside = EvacuationCenter::factory()->create(['name' => 'Annex', 'address' => 'Balutakay', 'is_open' => false]);
        $resident = Resident::factory()->create(['first_name' => 'Ana', 'last_name' => 'Santos']);
        EvacuationStay::factory()->for($second, 'evacuationCenter')->create();
        EvacuationStay::factory()->for($outside, 'evacuationCenter')->create();
        $stay = EvacuationStay::factory()->for($first, 'evacuationCenter')->for($resident)->create([
            'checked_in_at' => '2026-12-14 16:00:00', 'checked_out_at' => '2026-12-15 01:00:00',
        ]);
        EvacuationStay::factory()->for($second, 'evacuationCenter')->for($resident)->create([
            'checked_in_at' => '2026-12-15 02:00:00', 'checked_out_at' => '2026-12-15 03:00:00',
        ]);
        $this->actingAs(User::factory()->make(['role' => 'emergency']));

        $centers = $this->get(route('evacuations.index', [
            'q' => 'Balutakay', 'status' => 'open', 'occupancy' => 'occupied', 'sort' => 'most_occupants',
        ]))->assertOk()->viewData('centers');
        $this->assertSame([$second->id], $centers->pluck('id')->all());
        $stays = $this->get(route('evacuations.show', [
            'evacuation' => $first, 'q' => $resident->reference, 'status' => 'departed',
            'from' => '2026-12-15', 'to' => '2026-12-15', 'sort' => 'oldest',
        ]))->assertOk()->viewData('stays');
        $this->assertSame([$stay->id], $stays->pluck('id')->all());
    }

    public function test_finance_filters_sort_ledger_and_budget_rows_and_find_published_projects(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15));
        $small = Budget::factory()->create(['name' => 'Training fund', 'fiscal_year' => 2026, 'allocated_cents' => 10000]);
        $large = Budget::factory()->create(['name' => 'Equipment fund', 'fiscal_year' => 2026, 'allocated_cents' => 30000]);
        $cheap = FinanceTransaction::factory()->for($large)->create(['amount_cents' => 200, 'transaction_date' => '2026-12-05']);
        $costly = FinanceTransaction::factory()->for($large)->create(['amount_cents' => 500, 'transaction_date' => '2026-12-01']);
        FinanceTransaction::factory()->for($small)->create(['amount_cents' => 1000, 'transaction_date' => '2026-12-05']);
        $published = BarangayProject::factory()->for($large)->create(['title' => 'Community hall', 'published_at' => now()->subDay()]);
        BarangayProject::factory()->for($small)->create(['title' => 'Community garden', 'published_at' => now()->addDay()]);
        $this->actingAs(User::factory()->make(['role' => 'finance']));

        $entries = $this->get(route('finance.transactions.index', [
            'budget_id' => $large->id, 'to' => '2026-12-05', 'sort' => 'highest_amount',
        ]))->assertOk()->viewData('entries');
        $this->assertSame([$costly->id, $cheap->id], $entries->pluck('id')->all());
        $budgets = $this->get(route('finance.budgets.index', ['year' => 2026, 'sort' => 'highest_allocation']))
            ->assertOk()->viewData('budgets');
        $this->assertSame([$large->id, $small->id], $budgets->pluck('id')->all());
        $overview = $this->get(route('finance.index', ['year' => 2026, 'budget_sort' => 'allocation', 'ledger_sort' => 'oldest']))
            ->assertOk();
        $this->assertSame($large->id, $overview->viewData('budgets')->first()->id);
        $this->assertSame($costly->id, $overview->viewData('entries')->first()->id);
        $projects = $this->get(route('projects.index', ['q' => 'Community', 'year' => 2026, 'visibility' => 'published', 'sort' => 'progress']))
            ->assertOk()->viewData('projects');
        $this->assertSame([$published->id], $projects->pluck('id')->all());
    }
}
