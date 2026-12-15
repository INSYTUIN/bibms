<?php

namespace Tests\Feature;

use App\Models\DataImport;
use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HouseholdSurveyDateTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_survey_dates_replace_addresses_in_the_register_profile_and_forms(): void
    {
        $household = Household::factory()->create(['survey_date' => '2026-01-15', 'address' => 'Legacy location']);
        $resident = Resident::factory()->for($household)->create();
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        foreach (['households.index', 'households.show'] as $route) {
            $this->get(route($route, $route === 'households.show' ? $household : []))
                ->assertOk()->assertSeeText('Date of survey')->assertSeeText('Jan 15, 2026')
                ->assertDontSeeText('Legacy location')->assertDontSeeText('Address');
        }
        $this->get(route('households.create'))->assertOk()
            ->assertSee('type="date"', false)->assertSee('name="survey_date"', false)
            ->assertDontSee('name="address"', false);
        $this->get(route('households.edit', $household))->assertOk()
            ->assertSee('value="2026-01-15"', false)->assertDontSee('name="address"', false);
        $this->get(route('residents.show', $resident))->assertOk()
            ->assertSeeText('Barangay')->assertSeeText('Balutakay')->assertDontSeeText('Legacy location');
    }

    public function test_older_households_have_no_invented_survey_date_and_can_be_updated(): void
    {
        $household = Household::factory()->create(['survey_date' => null, 'address' => 'Legacy location']);
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $this->get(route('households.index'))->assertOk()->assertSeeText('Not recorded');
        $this->get(route('households.show', $household))->assertOk()->assertSeeText('Not recorded');
        $this->get(route('households.edit', $household))->assertOk()->assertSee('name="survey_date"', false);

        $this->put(route('households.update', $household), [
            'household_no' => $household->household_no, 'purok_id' => $household->purok_id,
            'survey_date' => '2026-01-15', 'address' => 'Untrusted replacement',
        ])->assertRedirectToRoute('households.show', $household)->assertSessionHasNoErrors();

        $this->assertSame('2026-01-15', $household->fresh()->survey_date->format('Y-m-d'));
        $this->assertSame('Legacy location', $household->fresh()->address);
    }

    #[DataProvider('invalidSurveyDates')]
    public function test_invalid_survey_dates_cannot_create_or_change_households(mixed $date): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-28 00:30:00', 'Asia/Manila'));
        $household = Household::factory()->create(['survey_date' => '2026-01-15']);
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $payload = ['household_no' => 'HH-0045', 'purok_id' => Purok::factory()->create(['name' => 'Purok 1'])->id, 'survey_date' => $date];

        $this->post(route('households.store'), $payload)->assertSessionHasErrors('survey_date');
        $this->put(route('households.update', $household), $payload)->assertSessionHasErrors('survey_date');

        $this->assertDatabaseCount('households', 1);
        $this->assertSame('2026-01-15', $household->fresh()->survey_date->format('Y-m-d'));
        $this->assertSame($household->household_no, $household->fresh()->household_no);
    }

    public static function invalidSurveyDates(): array
    {
        return [
            'missing' => [null], 'empty' => [''], 'text' => ['not a date'],
            'impossible date' => ['2026-02-30'], 'ambiguous format' => ['01/15/2026'],
            'too early' => ['1899-12-31'], 'tomorrow in Manila' => ['2026-11-29'],
            'timestamp' => ['2026-01-15T12:30:00'], 'array' => [['2026-01-15']],
        ];
    }

    #[DataProvider('validSurveyDates')]
    public function test_survey_dates_accept_the_lower_boundary_and_today_in_manila(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-28 00:30:00', 'Asia/Manila'));
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        $this->post(route('households.store'), [
            'household_no' => 'HH-0046', 'purok_id' => Purok::factory()->create(['name' => 'Purok 1'])->id, 'survey_date' => $date,
            'address' => 'This removed field must be ignored',
        ])->assertRedirectToRoute('households.show', Household::sole())->assertSessionHasNoErrors();

        $household = Household::query()->sole();
        $this->assertSame($date, $household->survey_date->format('Y-m-d'));
        $this->assertNull($household->address);
    }

    public static function validSurveyDates(): array
    {
        return ['lower boundary' => ['1900-01-01'], 'today in Manila' => ['2026-11-28']];
    }

    public function test_household_imports_require_survey_dates_and_reject_old_address_templates(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('imports.template', ['type' => 'households', 'format' => 'csv']))->assertOk()
            ->assertStreamedContent("\xEF\xBB\xBFhousehold_no,purok,survey_date\n");

        $this->post(route('imports.store'), [
            'type' => 'households',
            'file' => UploadedFile::fake()->createWithContent('old.csv', "household_no,purok,address,contact_phone\nHH-OLD,One,Balutakay,\n"),
        ])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('households', 0);
        $this->assertDatabaseCount('data_imports', 0);
    }

    #[DataProvider('invalidImportSurveyDates')]
    public function test_invalid_import_survey_dates_prevent_the_entire_file_from_being_imported(string $invalidDate): void
    {
        Purok::factory()->create(['name' => 'One']);
        $this->travelTo(CarbonImmutable::parse('2026-11-28 00:30:00', 'Asia/Manila'));
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('imports.store'), [
            'type' => 'households',
            'file' => UploadedFile::fake()->createWithContent('dates.csv', "household_no,purok,survey_date,contact_phone\nHH-0009,One,2026-01-15,\nHH-0010,One,{$invalidDate},\n"),
        ])->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();

        $this->assertSame('invalid', $import->status);
        $this->assertNotEmpty($import->errors);
        $this->post(route('imports.confirm', $import))->assertRedirect();
        $this->assertDatabaseCount('households', 0);
    }

    public static function invalidImportSurveyDates(): array
    {
        return ['impossible date' => ['2026-02-30'], 'future date' => ['2026-11-29'], 'missing date' => ['']];
    }
}
