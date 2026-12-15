<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\EmergencyIncident;
use App\Models\EvacuationCenter;
use App\Models\EvacuationStay;
use App\Models\FinanceTransaction;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('guestUrls')]
    public function test_reports_require_login(string $path): void
    {
        $this->get($path)->assertRedirectToRoute('login');
    }

    public static function guestUrls(): array
    {
        $cases = ['catalog' => ['/reports']];
        foreach (['puroks', 'households', 'residents', 'emergency', 'evacuations', 'health', 'finance'] as $type) {
            foreach (['', '/print', '/export'] as $suffix) {
                $cases[$type.$suffix] = ['/reports/'.$type.$suffix];
            }
        }

        return $cases;
    }

    #[DataProvider('catalogRoles')]
    public function test_the_catalog_lists_only_authorized_reports(string $role, array $visible, array $hidden): void
    {
        $staff = User::factory()->make(['role' => $role]);

        $response = $this->actingAs($staff)->get(route('reports.index'))->assertOk();

        foreach ($visible as $type) {
            $response->assertSee('href="'.route('reports.show', $type).'"', false);
        }
        foreach ($hidden as $type) {
            $response->assertDontSee('href="'.route('reports.show', $type).'"', false);
        }
        $this->assertTrue(Gate::forUser($staff)->allows('view-reports'));
        $this->actingAs($staff)->get(route('home'))->assertSee('href="'.route('reports.index').'"', false);
    }

    public static function catalogRoles(): array
    {
        return [
            'administrator' => ['admin', ['puroks', 'households', 'residents', 'emergency', 'evacuations', 'health', 'finance'], []],
            'emergency' => ['emergency', ['puroks', 'households', 'residents', 'emergency', 'evacuations'], ['health', 'finance']],
            'health' => ['health', ['puroks', 'households', 'residents', 'health'], ['emergency', 'evacuations', 'finance']],
            'finance' => ['finance', ['finance'], ['puroks', 'households', 'residents', 'emergency', 'evacuations', 'health']],
        ];
    }

    #[DataProvider('blockedRoles')]
    public function test_unassigned_roles_cannot_open_reports_or_receive_navigation(string $role): void
    {
        $staff = User::factory()->make(['role' => $role]);

        $this->actingAs($staff)->get(route('reports.index'))->assertForbidden();

        $this->assertFalse(Gate::forUser($staff)->allows('view-reports'));
        $this->get(route('home'))->assertDontSee('href="'.route('reports.index').'"', false);
    }

    public static function blockedRoles(): array
    {
        return ['pending' => ['pending'], 'unknown' => ['unknown']];
    }

    #[DataProvider('permittedReports')]
    public function test_authorized_staff_can_preview_print_and_export_their_reports(string $role, string $type): void
    {
        $this->actingAs(User::factory()->make(['role' => $role]));

        $this->get(route('reports.show', $type))->assertOk()->assertSeeText(in_array($type, ['puroks', 'evacuations'], true) ? 'No records registered yet.' : 'No records in this date range.');
        $this->get(route('reports.print', $type))->assertOk()->assertSeeText('Print / Save as PDF');
        $export = $this->get(route('reports.export', $type))->assertOk()->assertDownload();
        $this->assertCount(1, $this->csvRows($export));
    }

    public static function permittedReports(): array
    {
        return [
            'admin puroks' => ['admin', 'puroks'], 'admin evacuations' => ['admin', 'evacuations'],
            'emergency puroks' => ['emergency', 'puroks'], 'emergency evacuations' => ['emergency', 'evacuations'],
            'health puroks' => ['health', 'puroks'],
            'admin households' => ['admin', 'households'], 'admin residents' => ['admin', 'residents'],
            'admin emergency' => ['admin', 'emergency'], 'admin health' => ['admin', 'health'], 'admin finance' => ['admin', 'finance'],
            'emergency households' => ['emergency', 'households'], 'emergency residents' => ['emergency', 'residents'],
            'emergency incidents' => ['emergency', 'emergency'],
            'health households' => ['health', 'households'], 'health residents' => ['health', 'residents'], 'health visits' => ['health', 'health'],
            'finance ledger' => ['finance', 'finance'],
        ];
    }

    #[DataProvider('forbiddenReports')]
    public function test_each_report_checks_its_module_permission_for_all_formats(string $role, string $type): void
    {
        $this->actingAs(User::factory()->make(['role' => $role]));

        foreach (['reports.show', 'reports.print', 'reports.export'] as $route) {
            $this->get(route($route, ['report' => $type, 'from' => 'invalid']))->assertForbidden();
        }
    }

    public static function forbiddenReports(): array
    {
        $cases = [
            'emergency health' => ['emergency', 'health'], 'emergency finance' => ['emergency', 'finance'],
            'health emergency' => ['health', 'emergency'], 'health finance' => ['health', 'finance'],
            'finance puroks' => ['finance', 'puroks'], 'finance evacuations' => ['finance', 'evacuations'],
            'health evacuations' => ['health', 'evacuations'],
            'finance households' => ['finance', 'households'], 'finance residents' => ['finance', 'residents'],
            'finance emergency' => ['finance', 'emergency'], 'finance health' => ['finance', 'health'],
        ];
        foreach (['pending', 'unknown'] as $role) {
            foreach (['puroks', 'households', 'residents', 'emergency', 'evacuations', 'health', 'finance'] as $type) {
                $cases[$role.' '.$type] = [$role, $type];
            }
        }

        return $cases;
    }

    public function test_unrecognized_reports_are_not_found_in_any_format(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        foreach (['reports.show', 'reports.print', 'reports.export'] as $route) {
            $this->get(route($route, 'users'))->assertNotFound();
        }
    }

    public function test_the_default_period_uses_the_current_manila_month(): void
    {
        $this->travelTo(Carbon::parse('2020-02-29 16:30:00', 'UTC'));
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        $this->get(route('reports.show', 'households'))->assertOk()->assertViewHas('report', function ($report): bool {
            return $report->from->toDateString() === '2020-03-01' && $report->to->toDateString() === '2020-03-01';
        });
    }

    #[DataProvider('invalidDates')]
    public function test_invalid_date_ranges_are_rejected_before_reports_are_generated(array $dates, string $field, string $message): void
    {
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        foreach (['reports.show', 'reports.print', 'reports.export'] as $route) {
            $this->from(route('reports.show', 'households'))->get(route($route, array_merge([
                'report' => 'households', 'from' => '2020-03-01', 'to' => '2020-03-31',
            ], $dates)))->assertRedirectToRoute('reports.show', 'households')->assertSessionHasErrors([$field => $message]);
        }
    }

    public static function invalidDates(): array
    {
        return [
            'missing start' => [['from' => ''], 'from', 'The from field is required.'],
            'missing end' => [['to' => ''], 'to', 'The to field is required.'],
            'invalid calendar date' => [['from' => '2020-02-30'], 'from', 'The from field must match the format Y-m-d.'],
            'date with time' => [['to' => '2020-03-31 10:00:00'], 'to', 'The to field must match the format Y-m-d.'],
            'non scalar' => [['from' => ['2020-03-01']], 'from', 'The from field must match the format Y-m-d.'],
            'reversed range' => [['to' => '2020-02-29'], 'to', 'The to field must be a date after or equal to from.'],
            'before supported date' => [['from' => '1899-12-31'], 'from', 'The from field must be a date after or equal to 1900-01-01.'],
            'invalid year' => [['to' => '10000-01-01'], 'to', 'The to field must match the format Y-m-d.'],
        ];
    }

    public function test_purok_reports_separate_current_registration_totals_from_period_totals(): void
    {
        $purok = Purok::factory()->create(['name' => 'Purok 1']);
        $empty = Purok::factory()->create(['name' => 'Purok 2']);
        $old = Household::factory()->for($purok)->create(['created_at' => '2020-02-29 15:59:59']);
        $new = Household::factory()->for($purok)->create(['created_at' => '2020-02-29 16:00:00']);
        Resident::factory()->for($old)->create(['created_at' => '2020-03-01 15:59:59']);
        Resident::factory()->for($new)->create(['created_at' => '2020-03-01 16:00:00']);
        $this->actingAs(User::factory()->make(['role' => 'health']));
        $period = ['report' => 'puroks', 'from' => '2020-03-01', 'to' => '2020-03-01'];

        $this->get(route('reports.show', $period))->assertOk()->assertViewHas('summary', [
            'Registered puroks' => '2', 'Current households' => '2', 'Current residents' => '2',
            'Households registered in period' => '1', 'Residents registered in period' => '1',
        ]);
        $this->get(route('reports.print', $period))->assertOk()->assertSeeText($empty->reference);
        $rows = $this->csvRows($this->get(route('reports.export', $period))->assertOk());
        $this->assertSame([$purok->reference, 'Purok 1', '2', '2', '1', '1'], $rows[1]);
        $this->assertSame([$empty->reference, 'Purok 2', '0', '0', '0', '0'], $rows[2]);
    }

    public function test_evacuation_reports_count_arrivals_and_departures_independently_without_resident_details(): void
    {
        $center = EvacuationCenter::factory()->create(['name' => 'Barangay Gym', 'address' => 'Balutakay', 'capacity' => 35, 'is_open' => true]);
        $empty = EvacuationCenter::factory()->create(['name' => 'School']);
        $resident = Resident::factory()->create(['first_name' => 'Private', 'last_name' => 'Evacuee']);
        EvacuationStay::factory()->for($center, 'evacuationCenter')->for($resident)->create([
            'checked_in_at' => '2020-02-29 15:59:59', 'checked_out_at' => '2020-02-29 16:00:00',
        ]);
        EvacuationStay::factory()->for($center, 'evacuationCenter')->create(['checked_in_at' => '2020-03-01 15:59:59']);
        EvacuationStay::factory()->for($center, 'evacuationCenter')->create([
            'checked_in_at' => '2020-03-01 16:00:00', 'checked_out_at' => '2020-03-01 17:00:00',
        ]);
        $this->actingAs(User::factory()->make(['role' => 'emergency']));
        $period = ['report' => 'evacuations', 'from' => '2020-03-01', 'to' => '2020-03-01'];

        $this->get(route('reports.show', $period))->assertOk()->assertViewHas('summary', [
            'Registered centers' => '2', 'Arrivals in period' => '1', 'Departures in period' => '1', 'Currently inside' => '1',
        ])->assertDontSeeText($resident->full_name);
        $this->get(route('reports.print', $period))->assertOk()->assertSeeText($empty->reference)->assertDontSeeText($resident->full_name);
        $csv = $this->get(route('reports.export', $period))->assertOk();
        $rows = $this->csvRows($csv);
        $this->assertSame([$center->reference, 'Barangay Gym', 'Balutakay', 'Open for check-in', '35', '1', '1', '1'], $rows[1]);
        $this->assertSame(['0', '0', '0'], array_slice($rows[2], -3));
    }

    public function test_household_reports_use_inclusive_manila_registration_dates_and_current_member_counts(): void
    {
        Household::factory()->create(['created_at' => '2020-02-29 15:59:59']);
        $purok = Purok::factory()->create(['name' => 'Purok 1']);
        $start = Household::factory()->create(['created_at' => '2020-02-29 16:00:00', 'purok_id' => $purok->id]);
        $end = Household::factory()->create(['created_at' => '2020-03-01 15:59:59', 'purok_id' => $purok->id]);
        Household::factory()->create(['created_at' => '2020-03-01 16:00:00']);
        Resident::factory()->count(2)->for($start)->create();
        $this->actingAs(User::factory()->make(['role' => 'emergency']));

        $response = $this->get(route('reports.show', ['report' => 'households', 'from' => '2020-03-01', 'to' => '2020-03-01']));

        $response->assertOk()->assertViewHas('summary', ['Registered households' => '2', 'Puroks represented' => '1']);
        $this->assertSame([$start->id, $end->id], $response->viewData('records')->pluck('id')->all());
        $rows = $this->csvRows($this->get(route('reports.export', ['report' => 'households', 'from' => '2020-03-01', 'to' => '2020-03-01']))->assertOk());
        $this->assertCount(3, $rows);
        $this->assertSame('2', $rows[1][3]);
        $this->assertSame('2020-03-01 00:00', $rows[1][4]);
        $this->assertSame('2020-03-01 23:59', $rows[2][4]);
    }

    public function test_resident_reports_link_households_and_count_distinct_households_within_the_period(): void
    {
        $household = Household::factory()->create(['household_no' => 'HH-0101', 'purok_id' => Purok::factory()->create(['name' => 'Purok 2'])->id]);
        $resident = Resident::factory()->for($household)->create([
            'first_name' => 'Ana', 'middle_name' => 'Cruz', 'last_name' => 'Santos', 'suffix' => 'Jr.',
            'sex' => 'Female', 'created_at' => '2020-02-29 16:00:00',
        ]);
        Resident::factory()->for($household)->create(['created_at' => '2020-03-31 15:59:59']);
        Resident::factory()->create(['created_at' => '2020-03-31 16:00:00']);
        $this->actingAs(User::factory()->make(['role' => 'health']));

        $response = $this->get(route('reports.show', ['report' => 'residents', 'from' => '2020-03-01', 'to' => '2020-03-31']));

        $response->assertOk()->assertViewHas('summary', ['Registered residents' => '2', 'Households represented' => '1']);
        $rows = $this->csvRows($this->get(route('reports.export', ['report' => 'residents', 'from' => '2020-03-01', 'to' => '2020-03-31']))->assertOk());
        $this->assertSame(['Ana Cruz Santos Jr.', 'HH-0101', 'Purok 2', 'Female', '2020-03-01 00:00', $resident->reference, $household->purok->reference], $rows[1]);
        $this->assertSame($resident->id, $response->viewData('records')->first()->id);
    }

    public function test_emergency_reports_filter_reported_dates_and_show_current_statuses(): void
    {
        EmergencyIncident::factory()->create(['reported_at' => '2020-02-29 15:59:59']);
        $active = EmergencyIncident::factory()->create([
            'reported_at' => '2020-02-29 16:00:00', 'title' => 'Medical response', 'category' => 'medical', 'priority' => 'critical', 'status' => 'responding',
        ]);
        EmergencyIncident::factory()->create(['reported_at' => '2020-03-31 15:59:59', 'status' => 'resolved', 'resolved_at' => '2020-04-01 00:00:00']);
        EmergencyIncident::factory()->create(['reported_at' => '2020-03-31 16:00:00']);
        $this->actingAs(User::factory()->make(['role' => 'emergency']));

        $response = $this->get(route('reports.show', ['report' => 'emergency', 'from' => '2020-03-01', 'to' => '2020-03-31']));

        $response->assertOk()->assertViewHas('summary', ['Reported incidents' => '2', 'Currently active' => '1', 'Currently resolved' => '1']);
        $rows = $this->csvRows($this->get(route('reports.export', ['report' => 'emergency', 'from' => '2020-03-01', 'to' => '2020-03-31']))->assertOk());
        $this->assertCount(3, $rows);
        $this->assertSame($active->reference, $rows[1][0]);
        $this->assertSame('Medical assistance', $rows[1][2]);
        $this->assertSame('Responding', $rows[1][4]);
        $this->assertSame('2020-04-01 08:00', $rows[2][7]);
    }

    public function test_health_reports_filter_visit_dates_and_exclude_private_notes_from_every_format(): void
    {
        $resident = Resident::factory()->create();
        HealthRecord::factory()->for($resident)->create([
            'visited_on' => '2020-03-01', 'visit_notes' => 'PRIVATE CLINICAL NOTE',
            'follow_up_on' => '2020-04-04', 'follow_up_status' => 'pending',
        ]);
        HealthRecord::factory()->for($resident)->create(['visited_on' => '2020-03-31', 'service_type' => 'vaccination']);
        HealthRecord::factory()->create(['visited_on' => '2020-02-29']);
        HealthRecord::factory()->create(['visited_on' => '2020-04-01']);
        $this->actingAs(User::factory()->make(['role' => 'health']));
        $params = ['report' => 'health', 'from' => '2020-03-01', 'to' => '2020-03-31'];

        $response = $this->get(route('reports.show', $params));

        $response->assertOk()->assertDontSeeText('PRIVATE CLINICAL NOTE')
            ->assertViewHas('summary', ['Visits recorded' => '2', 'Residents served' => '1', 'Pending follow-ups' => '1']);
        $this->get(route('reports.print', $params))->assertOk()->assertDontSeeText('PRIVATE CLINICAL NOTE');
        $export = $this->get(route('reports.export', $params))->assertOk();
        $this->assertStringNotContainsString('PRIVATE CLINICAL NOTE', $export->streamedContent());
        $rows = $this->csvRows($export);
        $this->assertCount(3, $rows);
        $this->assertSame('2020-03-01', $rows[1][3]);
        $this->assertSame('2020-04-04', $rows[1][5]);
        $this->assertSame('Vaccination', $rows[2][4]);
    }

    public function test_finance_reports_keep_exact_totals_exclude_voided_amounts_and_include_ledger_references(): void
    {
        $budget = Budget::factory()->create(['fiscal_year' => 2020, 'name' => 'Community services']);
        FinanceTransaction::factory()->create(['transaction_date' => '2020-03-01', 'amount_cents' => 10010, 'reference_no' => 'OR-100']);
        FinanceTransaction::factory()->create(['transaction_date' => '2020-03-31', 'amount_cents' => 20]);
        FinanceTransaction::factory()->expense($budget)->create(['transaction_date' => '2020-03-31', 'amount_cents' => 9011]);
        FinanceTransaction::factory()->create(['transaction_date' => '2020-03-15', 'amount_cents' => 99999, 'status' => 'voided']);
        FinanceTransaction::factory()->expense($budget)->create(['transaction_date' => '2020-03-15', 'amount_cents' => 8888, 'status' => 'voided']);
        FinanceTransaction::factory()->create(['transaction_date' => '2020-02-29', 'amount_cents' => 1]);
        FinanceTransaction::factory()->create(['transaction_date' => '2020-04-01', 'amount_cents' => 1]);
        $this->actingAs(User::factory()->make(['role' => 'finance']));
        $params = ['report' => 'finance', 'from' => '2020-03-01', 'to' => '2020-03-31'];

        $response = $this->get(route('reports.show', $params));

        $response->assertOk()->assertViewHas('summary', ['Posted collections' => '₱100.30', 'Posted expenses' => '₱90.11', 'Voided entries' => '2']);
        $this->get(route('reports.print', $params))->assertOk()->assertViewHas('total', 5)->assertSeeText('₱100.30');
        $rows = $this->csvRows($this->get(route('reports.export', $params))->assertOk());
        $this->assertCount(6, $rows);
        $this->assertSame('OR-100', $rows[1][5]);
        $this->assertSame('100.10', $rows[1][7]);
        $this->assertSame('Voided', $rows[2][8]);
        $this->assertSame('Community services', $rows[5][6]);
        $this->assertSame('90.11', $rows[5][7]);
    }

    public function test_preview_paginates_print_caps_at_500_and_csv_contains_the_complete_filtered_dataset(): void
    {
        FinanceTransaction::factory()->count(501)->sequence(fn (Sequence $sequence): array => [
            'transaction_date' => '2020-03-01', 'description' => 'Ledger row '.$sequence->index,
        ])->create();
        FinanceTransaction::factory()->create(['transaction_date' => '2020-04-01', 'description' => 'OUTSIDE PERIOD']);
        $this->actingAs(User::factory()->make(['role' => 'finance']));
        $params = ['report' => 'finance', 'from' => '2020-03-01', 'to' => '2020-03-31'];

        $preview = $this->get(route('reports.show', $params))->assertOk();

        $this->assertSame(501, $preview->viewData('records')->total());
        $this->assertCount(20, $preview->viewData('records'));
        $preview->assertSee('from=2020-03-01')->assertSee('to=2020-03-31');
        $print = $this->get(route('reports.print', $params))->assertOk()->assertSeeText('Showing the first 500 records.');
        $this->assertCount(500, $print->viewData('records'));
        $export = $this->get(route('reports.export', $params))->assertOk()
            ->assertDownload('bibms-finance-2020-03-01-to-2020-03-31.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $rows = $this->csvRows($export);
        $this->assertCount(502, $rows);
        $this->assertSame('Ledger row 500', $rows[501][3]);
        $this->assertStringNotContainsString('OUTSIDE PERIOD', $export->streamedContent());
        foreach ([$preview, $print, $export] as $response) {
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    #[DataProvider('unsafeCells')]
    public function test_csv_neutralizes_spreadsheet_formulas_in_user_supplied_text(string $value): void
    {
        $household = Household::factory()->create(['created_at' => '2020-03-01']);
        Purok::query()->whereKey($household->purok_id)->update(['name' => $value]);
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        $rows = $this->csvRows($this->get(route('reports.export', ['report' => 'households', 'from' => '2020-03-01', 'to' => '2020-03-31']))->assertOk());

        $this->assertSame("'".$value, $rows[1][1]);
    }

    public static function unsafeCells(): array
    {
        return [
            'equals' => ['=1+1'], 'plus' => ['+SUM(1,2)'], 'minus' => ['-2+3'], 'at' => ['@SUM(1,2)'],
            'spaces before formula' => ['   =1+1'], 'tab before formula' => ["\t=1+1"],
            'newline before formula' => ["\n=1+1"], 'carriage return' => ["\rtext"],
            'unicode space' => ["\u{00A0}=1+1"], 'byte order mark' => ["\u{FEFF}=1+1"],
        ];
    }

    public function test_csv_preserves_unicode_commas_quotes_and_multiline_text(): void
    {
        $purok = "Sitio Niño, \"Balutakay\"\nSecond line";
        $household = Household::factory()->create(['created_at' => '2020-03-01']);
        Purok::query()->whereKey($household->purok_id)->update(['name' => $purok]);
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        $rows = $this->csvRows($this->get(route('reports.export', ['report' => 'households', 'from' => '2020-03-01', 'to' => '2020-03-31']))->assertOk());

        $this->assertCount(2, $rows);
        $this->assertSame($purok, $rows[1][1]);
    }

    public function test_preview_and_print_escape_user_supplied_values(): void
    {
        $markup = '<script>alert("report")</script>';
        Household::factory()->createQuietly(['household_no' => $markup, 'purok_id' => Purok::factory()->create(['name' => $markup])->id, 'created_at' => '2020-03-01']);
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        foreach (['reports.show', 'reports.print'] as $route) {
            $this->get(route($route, ['report' => 'households', 'from' => '2020-03-01', 'to' => '2020-03-31']))
                ->assertOk()->assertSee($markup)->assertDontSee($markup, false);
        }
    }

    public function test_household_reports_export_survey_dates_and_leave_unknown_dates_blank(): void
    {
        Household::factory()->create(['household_no' => 'HH-0102', 'survey_date' => '2020-02-29', 'address' => 'Legacy location', 'created_at' => '2020-03-01']);
        Household::factory()->create(['household_no' => 'HH-0103', 'survey_date' => null, 'created_at' => '2020-03-01']);
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $parameters = ['report' => 'households', 'from' => '2020-03-01', 'to' => '2020-03-31'];

        foreach (['reports.show', 'reports.print'] as $route) {
            $this->get(route($route, $parameters))->assertOk()
                ->assertSeeText('Date of survey')->assertSeeText('2020-02-29')->assertDontSeeText('Legacy location');
        }
        $rows = $this->csvRows($this->get(route('reports.export', $parameters))->assertOk());

        $this->assertSame('Date of survey', $rows[0][2]);
        $this->assertSame(['HH-0102' => '2020-02-29', 'HH-0103' => ''], array_column(array_slice($rows, 1), 2, 0));
    }

    /** @return list<list<string>> */
    private function csvRows(TestResponse $response): array
    {
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $input = fopen('php://temp', 'w+');
        try {
            fwrite($input, substr($content, 3));
            rewind($input);
            $rows = [];
            while (($row = fgetcsv($input, escape: '')) !== false) {
                $rows[] = $row;
            }

            return $rows;
        } finally {
            fclose($input);
        }
    }
}
