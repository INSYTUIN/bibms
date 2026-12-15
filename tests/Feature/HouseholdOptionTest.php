<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HouseholdOptionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_household_search_requires_login(): void
    {
        $this->getJson(route('households.options'))->assertUnauthorized();
        $this->get(route('households.options'))->assertRedirectToRoute('login');
    }

    #[DataProvider('restrictedRoles')]
    public function test_only_resident_registrars_can_search_household_options(string $role): void
    {
        $this->actingAs(User::factory()->make(['role' => $role]))
            ->getJson(route('households.options'))->assertForbidden();
    }

    public static function restrictedRoles(): array
    {
        return [
            'emergency' => ['emergency'], 'health' => ['health'], 'finance' => ['finance'],
            'resident' => ['resident'], 'pending' => ['pending'], 'unknown' => ['unknown'],
        ];
    }

    #[DataProvider('householdQueries')]
    public function test_households_can_be_found_by_number_purok_and_member_names(string $query): void
    {
        $household = Household::factory()->create(['household_no' => 'HH-0421', 'purok_id' => Purok::factory()->create(['name' => 'Upper Hillside'])->id]);
        Resident::factory()->count(2)->for($household)->create([
            'first_name' => 'Juanito', 'middle_name' => 'Dimaano', 'last_name' => 'Magsaysay', 'suffix' => 'Jr.',
        ]);
        $other = Household::factory()->create(['household_no' => 'HH-0422', 'purok_id' => Purok::factory()->create(['name' => 'Lower Valley'])->id]);
        Resident::factory()->for($other)->create(['first_name' => 'Different', 'middle_name' => null, 'last_name' => 'Person', 'suffix' => null]);

        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->getJson(route('households.options', ['q' => $query]))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['households' => [['id' => $household->id, 'label' => 'HH-0421 — Upper Hillside', 'purok' => 'Upper Hillside']], 'has_more' => false]);
    }

    public static function householdQueries(): array
    {
        return [
            'number' => ['hh-0421'], 'purok' => ['hillside'], 'first name' => ['juanito'],
            'middle name' => ['dimaano'], 'last name' => ['magsaysay'], 'suffix' => ['jr.'],
            'full name' => [' Juanito   Magsaysay '], 'number and purok' => ['HH-0421 Hillside'],
        ];
    }

    public function test_search_returns_only_twenty_results_and_can_find_households_beyond_the_initial_list(): void
    {
        $households = Household::factory()->count(40)->sequence(fn ($sequence): array => ['household_no' => sprintf('HH-%04d', $sequence->index + 1)])->create();
        $last = $households->last();
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        $this->getJson(route('households.options'))->assertOk()->assertJsonCount(20, 'households')
            ->assertJsonPath('households.0.id', $households->first()->id)
            ->assertJsonPath('households.19.id', $households[19]->id)->assertJsonPath('has_more', true);
        $this->getJson(route('households.options', ['q' => 'HH-0040']))->assertOk()
            ->assertJsonCount(1, 'households')->assertJsonPath('households.0.id', $last->id)->assertJsonPath('has_more', false);
        $this->getJson(route('households.options', ['q' => 'no matching household']))->assertOk()
            ->assertExactJson(['households' => [], 'has_more' => false]);
    }

    #[DataProvider('invalidQueries')]
    public function test_malformed_search_queries_are_rejected(mixed $query): void
    {
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->getJson(route('households.options', ['q' => $query]))->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public static function invalidQueries(): array
    {
        return ['array' => [['unexpected']], 'too long' => [str_repeat('a', 101)]];
    }

    public function test_search_inputs_are_bound_parameters(): void
    {
        Household::factory()->create();
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->getJson(route('households.options', ['q' => "' OR 1=1 --"]))
            ->assertOk()->assertExactJson(['households' => [], 'has_more' => false]);
    }

    public function test_forms_keep_large_lists_small_and_preserve_preselected_and_current_households(): void
    {
        Household::factory()->count(25)->sequence(fn ($sequence): array => ['household_no' => sprintf('HH-%04d', $sequence->index + 1)])->create();
        $selected = Household::factory()->create(['household_no' => 'HH-9900']);
        $resident = Resident::factory()->for($selected)->create();
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        $this->get(route('residents.create'))->assertOk()->assertSeeText('Search households')
            ->assertSee('bibms-household-selector.js')->assertViewHas('households', fn ($households): bool => $households->count() === 20);
        $this->get(route('residents.create', ['household_id' => $selected->id]))->assertOk()
            ->assertSee('value="'.$selected->id.'" selected', false)
            ->assertViewHas('households', fn ($households): bool => $households->count() === 21);
        $this->get(route('residents.edit', $resident))->assertOk()
            ->assertSee('value="'.$selected->id.'" selected', false)->assertSeeText('Search households');
    }

    public function test_edit_form_groups_households_by_purok_and_keeps_the_current_household_selected(): void
    {
        $purokTen = Purok::factory()->create(['name' => 'Purok 10']);
        $purokTwo = Purok::factory()->create(['name' => 'Purok 2']);
        Household::factory()->for($purokTen)->create(['household_no' => 'HH-0001']);
        $selected = Household::factory()->for($purokTwo)->create(['household_no' => 'HH-0003']);
        Household::factory()->for($purokTwo)->create(['household_no' => 'HH-0002']);
        $resident = Resident::factory()->for($selected)->create();

        $this->actingAs(User::factory()->make(['role' => 'admin']))->get(route('residents.edit', $resident))
            ->assertOk()->assertSeeInOrder([
                '<optgroup label="Purok 2">', '>HH-0002 — Purok 2</option>',
                'value="'.$selected->id.'" selected>HH-0003 — Purok 2</option>',
                '<optgroup label="Purok 10">', '>HH-0001 — Purok 10</option>',
            ], false);
    }

    public function test_failed_registration_keeps_a_household_selected_outside_the_initial_list(): void
    {
        Household::factory()->count(25)->sequence(fn ($sequence): array => ['household_no' => sprintf('HH-%04d', $sequence->index + 1)])->create();
        $household = Household::factory()->create(['household_no' => 'HH-9901']);
        $this->actingAs(User::factory()->make(['role' => 'admin']))->followingRedirects()
            ->from(route('residents.create'))->post(route('residents.store'), ['household_id' => $household->id, 'first_name' => 'Ana'])
            ->assertOk()->assertSee('value="'.$household->id.'" selected', false)->assertSee('value="Ana"', false);

        $this->assertDatabaseCount('residents', 0);
    }

    public function test_malformed_old_household_input_does_not_break_the_form(): void
    {
        Household::factory()->create();
        $this->actingAs(User::factory()->make(['role' => 'admin']))->followingRedirects()
            ->from(route('residents.create'))->post(route('residents.store'), ['household_id' => ['unexpected'], 'first_name' => 'Ana'])
            ->assertOk()->assertSeeText('The household field must be an integer.')->assertSee('value="Ana"', false);

        $this->assertDatabaseCount('residents', 0);
    }

    public function test_household_labels_are_escaped_on_the_form(): void
    {
        Household::factory()->createQuietly(['household_no' => '<script>number()</script>', 'purok_id' => Purok::factory()->create(['name' => '<script>purok()</script>'])->id]);
        $this->actingAs(User::factory()->make(['role' => 'admin']))->get(route('residents.create'))
            ->assertOk()->assertSee('<script>number()</script>')->assertDontSee('<script>number()</script>', false)
            ->assertSee('<script>purok()</script>')->assertDontSee('<script>purok()</script>', false);
    }

    public function test_excessive_household_searches_are_rate_limited(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        for ($attempt = 0; $attempt < 90; $attempt++) {
            $this->getJson(route('households.options'))->assertOk();
        }
        $this->getJson(route('households.options'))->assertTooManyRequests();
    }
}
