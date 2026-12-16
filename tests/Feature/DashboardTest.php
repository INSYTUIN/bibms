<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\EmergencyIncident;
use App\Models\EvacuationStay;
use App\Models\FinanceTransaction;
use App\Models\HealthAppointment;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('home'))->assertRedirectToRoute('login');
    }

    #[DataProvider('dashboardRoles')]
    public function test_the_dashboard_shows_only_the_roles_permitted_panels(string $role, array $visible, array $hidden): void
    {
        $user = User::factory()->make(['role' => $role]);

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk()
            ->assertSeeText('Barangay overview')
            ->assertSeeText($visible)
            ->assertDontSeeText($hidden);
    }

    public static function dashboardRoles(): array
    {
        return [
            'administrator' => ['admin',
                ['Registered households', 'Health records', 'Allocated budget', 'Upcoming activities',
                    'Households by Purok', 'Residents by Purok', 'Incidents by Purok', 'Arrivals and departures', 'Visits by service', 'Appointments by status'],
                ['Your staff access is pending.']],
            'emergency staff' => ['emergency',
                ['Registered households', 'Emergency management', 'Upcoming activities'],
                ['Health records', 'Allocated budget', 'Health services', 'Your staff access is pending.', 'Visits by service', 'Appointments by status']],
            'health staff' => ['health',
                ['Registered households', 'Health records', 'Community health', 'Upcoming activities'],
                ['Allocated budget', 'Emergency management', 'Your staff access is pending.', 'Incidents by category', 'Arrivals and departures']],
            'finance staff' => ['finance',
                ['Allocated budget', 'Finance & budget', 'Upcoming activities'],
                ['Registered households', 'Health records', 'Emergency management', 'Your staff access is pending.', 'Households by Purok',
                    'Incidents by category', 'Arrivals and departures', 'Visits by service', 'Appointments by status']],
            'pending staff' => ['pending',
                ['Your staff access is pending.'],
                ['Registered households', 'Health records', 'Allocated budget', 'Upcoming activities']],
            'unrecognized role' => ['unknown',
                ['Your staff access is pending.'],
                ['Registered households', 'Health records', 'Allocated budget', 'Upcoming activities']],
        ];
    }

    public function test_overview_groups_live_statistics_under_their_operational_categories(): void
    {
        $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'Asia/Manila'));
        $purok = Purok::factory()->create(['name' => 'Purok 3']);
        $household = Household::factory()->for($purok)->create();
        $resident = Resident::factory()->for($household)->create();
        EmergencyIncident::factory()->for($household)->create(['category' => 'flood']);
        EvacuationStay::factory()->for($resident)->create();
        HealthRecord::factory()->count(2)->for($resident)->create(['service_type' => 'vaccination']);
        HealthAppointment::factory()->create();
        Budget::factory()->create(['fiscal_year' => 2026, 'allocated_cents' => 100000]);
        FinanceTransaction::factory()->create(['type' => 'income', 'amount_cents' => 50000]);
        FinanceTransaction::factory()->create(['type' => 'expense', 'amount_cents' => 30000]);
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        $response = $this->get(route('home'))->assertOk();

        $response->assertSeeInOrder([
            'Barangay announcements', 'id="overview-activities"', 'Upcoming activities',
            'id="overview-finance"', 'Allocated budget', 'Posted collections', 'Posted expenses', 'Available budget',
            'id="overview-puroks"', 'Households by Purok', 'Residents by Purok',
            'id="overview-emergency"', 'Incidents by Purok', 'Incidents by category',
            'id="overview-evacuations"', 'Arrivals and departures',
            'id="overview-health"', 'Visits by Purok', 'Visits by service', 'Appointments by status',
        ], false);
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $page = new \DOMXPath($document);
        foreach ([
            'puroks' => 'Purok totals',
            'emergency' => 'Emergency incident totals',
            'evacuations' => 'Evacuation statistics',
            'health' => 'Health service totals',
        ] as $category => $metrics) {
            $section = '//section[@id="overview-'.$category.'"]';
            $this->assertSame(1, $page->query($section.'/details[@open]/summary')->length, $category);
            $this->assertSame(1, $page->query($section.'/*[@aria-label="'.$metrics.'"]')->length, $category);
        }
        $response->assertDontSeeText(['Manila time', 'All dates and times are in Manila']);
        $this->assertSame(1, (int) $response->viewData('emergencyBreakdown')['purokCounts']->first()->total);
        $this->assertSame('Purok 3', $response->viewData('emergencyBreakdown')['purokCounts']->first()->label);
        $this->assertSame(2, (int) $response->viewData('healthBreakdown')['serviceCounts']->first()->total);
        $this->assertSame(1, $response->viewData('evacuationTotals')['Current evacuees']);
        $response->assertViewHasAll([
            'financeAllocatedCents' => 100000, 'financeCollectionCents' => 50000,
            'financeExpenseCents' => 30000, 'financeAvailableCents' => 70000,
        ]);
    }

    public function test_admins_can_navigate_to_household_creation(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        Purok::factory()->create();
        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('households.create').'"', false);
    }

    #[DataProvider('restrictedNavigationRoles')]
    public function test_staff_do_not_receive_household_creation_links(string $role): void
    {
        $user = User::factory()->make(['role' => $role]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertDontSee('href="'.route('households.create').'"', false);
    }

    public static function restrictedNavigationRoles(): array
    {
        return [
            'emergency' => ['emergency'],
            'health' => ['health'],
            'finance' => ['finance'],
            'pending' => ['pending'],
        ];
    }

    public function test_the_dashboard_escapes_the_account_name(): void
    {
        $name = '<script>alert(1)</script>';
        $user = User::factory()->make(['name' => $name, 'role' => 'admin']);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee($name)
            ->assertDontSee($name, false);
    }
}
