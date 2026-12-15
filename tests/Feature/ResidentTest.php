<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResidentTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('permissionRoles')]
    public function test_resident_gates_follow_staff_roles(string $role, bool $view, bool $manage): void
    {
        $user = User::factory()->make(['role' => $role]);

        $this->assertSame($view, Gate::forUser($user)->allows('view-residents'));
        $this->assertSame($manage, Gate::forUser($user)->allows('manage-residents'));
    }

    public static function permissionRoles(): array
    {
        return [
            'admin' => ['admin', true, true],
            'emergency' => ['emergency', true, false],
            'health' => ['health', true, false],
            'finance' => ['finance', false, false],
            'pending' => ['pending', false, false],
            'unknown' => ['unknown', false, false],
        ];
    }

    #[DataProvider('guestEndpoints')]
    public function test_resident_routes_require_login(string $method, string $name, array $parameters): void
    {
        $this->{$method}(route($name, $parameters))->assertRedirectToRoute('login');
    }

    public static function guestEndpoints(): array
    {
        return [
            'list' => ['get', 'residents.index', []],
            'create' => ['get', 'residents.create', []],
            'store' => ['post', 'residents.store', []],
            'profile' => ['get', 'residents.show', ['resident' => 1]],
            'edit' => ['get', 'residents.edit', ['resident' => 1]],
            'update' => ['put', 'residents.update', ['resident' => 1]],
            'patch' => ['patch', 'residents.update', ['resident' => 1]],
        ];
    }

    #[DataProvider('writeDenials')]
    public function test_only_admins_can_reach_resident_write_actions(string $role, string $method, string $action): void
    {
        $user = User::factory()->make(['role' => $role]);
        $resident = Resident::factory()->create(['first_name' => 'Original']);
        $payload = [
            'household_id' => $resident->household_id, 'first_name' => 'Changed', 'last_name' => 'Name',
        ];

        $this->actingAs($user)->{$method}(route('residents.'.$action, $resident), $payload)->assertForbidden();

        $this->assertDatabaseCount('residents', 1);
        $this->assertSame('Original', $resident->fresh()->first_name);
    }

    public static function writeDenials(): array
    {
        $cases = [];
        foreach (['emergency', 'health', 'finance', 'pending'] as $role) {
            foreach (['create' => 'get', 'store' => 'post', 'edit' => 'get', 'update' => 'put'] as $action => $method) {
                $cases[$role.' '.$action] = [$role, $method, $action];
            }
        }

        return $cases;
    }

    #[DataProvider('readDenials')]
    public function test_finance_and_pending_staff_cannot_read_resident_records(string $role, string $action): void
    {
        $user = User::factory()->make(['role' => $role]);
        $resident = Resident::factory()->create();

        $this->actingAs($user)->get(route('residents.'.$action, $resident))->assertForbidden();
    }

    public static function readDenials(): array
    {
        return [
            'finance list' => ['finance', 'index'], 'finance profile' => ['finance', 'show'],
            'pending list' => ['pending', 'index'], 'pending profile' => ['pending', 'show'],
        ];
    }

    #[DataProvider('readRoles')]
    public function test_authorized_staff_can_view_profiles_without_receiving_edit_access(string $role): void
    {
        $user = User::factory()->make(['role' => $role]);
        $resident = Resident::factory()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);

        $this->actingAs($user)->get(route('residents.show', $resident))
            ->assertOk()->assertSeeText('Maria Santos')
            ->assertSeeText($resident->household->household_no)
            ->assertDontSee('href="'.route('residents.edit', $resident).'"', false);
    }

    public static function readRoles(): array
    {
        return ['emergency' => ['emergency'], 'health' => ['health']];
    }

    public function test_registration_requires_an_existing_household(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        $this->actingAs($user)->get(route('residents.create'))
            ->assertOk()->assertSeeText('Add a household first.')
            ->assertSee('href="'.route('households.create').'"', false);
    }

    public function test_the_form_preselects_a_household_from_the_register(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create();

        $this->actingAs($user)->get(route('residents.create', ['household_id' => $household->id]))
            ->assertOk()->assertSeeText($household->household_no)
            ->assertSee('value="'.$household->id.'" selected', false);
    }

    public function test_admins_can_register_a_resident_with_optional_fields_left_blank(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create();
        $payload = ['household_id' => $household->id, 'first_name' => 'Maria', 'last_name' => 'Santos'];

        $response = $this->actingAs($user)->post(route('residents.store'), [
            ...$payload, 'role' => 'admin', 'id' => 9999,
        ]);

        $resident = Resident::query()->sole();
        $response->assertRedirectToRoute('residents.show', $resident)
            ->assertSessionHas('success', 'Resident registered successfully.');
        $this->assertDatabaseHas('residents', [...$payload, 'birth_date' => null, 'contact_phone' => null]);
        $this->assertNotSame(9999, $resident->id);
        $this->assertSame($household->id, $resident->household->id);
        $this->assertSame(1, $household->residents()->count());
    }

    public function test_full_registration_keeps_all_personal_details(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create();
        $payload = [
            'household_id' => $household->id, 'first_name' => 'Juan', 'middle_name' => 'Dela',
            'last_name' => 'Cruz', 'suffix' => 'Jr.', 'birth_date' => '1998-04-15',
            'sex' => 'Male', 'civil_status' => 'Married', 'contact_phone' => '09171234567',
        ];

        $this->actingAs($user)->post(route('residents.store'), $payload)->assertSessionHasNoErrors();

        $resident = Resident::query()->sole();
        $this->assertDatabaseHas('residents', array_diff_key($payload, ['birth_date' => true]));
        $this->assertSame('Juan Dela Cruz Jr.', $resident->full_name);
        $this->assertSame('1998-04-15', $resident->birth_date->toDateString());
    }

    public function test_required_fields_are_validated_without_creating_a_resident(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        $this->actingAs($user)->from(route('residents.create'))->post(route('residents.store'), [])
            ->assertRedirectToRoute('residents.create')
            ->assertSessionHasErrors([
                'household_id' => 'The household field is required.',
                'first_name' => 'The first name field is required.',
                'last_name' => 'The last name field is required.',
            ]);

        $this->assertDatabaseCount('residents', 0);
    }

    #[DataProvider('invalidDetails')]
    public function test_invalid_resident_details_are_rejected(string $field, mixed $value): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 16:30:00', 'UTC'));
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create();
        $payload = ['household_id' => $household->id, 'first_name' => 'Ana', 'last_name' => 'Santos'];

        $this->actingAs($user)->from(route('residents.create'))->post(route('residents.store'), [
            ...$payload, $field => $value,
        ])->assertRedirectToRoute('residents.create')->assertSessionHasErrors($field);

        $this->assertDatabaseCount('residents', 0);
    }

    public static function invalidDetails(): array
    {
        return [
            'missing household' => ['household_id', 999999],
            'invalid household type' => ['household_id', 'invalid'],
            'long first name' => ['first_name', str_repeat('a', 101)],
            'long middle name' => ['middle_name', str_repeat('a', 101)],
            'long last name' => ['last_name', str_repeat('a', 101)],
            'long suffix' => ['suffix', str_repeat('a', 21)],
            'long phone' => ['contact_phone', str_repeat('1', 31)],
            'future birth date in Manila' => ['birth_date', '2026-11-15'],
            'nonexistent date' => ['birth_date', '2026-02-30'],
            'invalid date format' => ['birth_date', 'yesterday'],
            'invalid sex' => ['sex', 'invalid'],
            'invalid civil status' => ['civil_status', 'invalid'],
        ];
    }

    public function test_a_birth_date_of_today_is_accepted_in_the_manila_timezone(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 16:30:00', 'UTC'));
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create();

        $this->actingAs($user)->post(route('residents.store'), [
            'household_id' => $household->id, 'first_name' => 'Ana',
            'last_name' => 'Santos', 'birth_date' => '2026-11-14',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('residents', 1);
    }

    public function test_errors_preserve_input_and_show_field_messages(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create();

        $this->actingAs($user)->followingRedirects()->from(route('residents.create'))
            ->post(route('residents.store'), ['first_name' => 'Maria', 'household_id' => $household->id])
            ->assertOk()->assertSee('value="Maria"', false)
            ->assertSeeText('The last name field is required.')
            ->assertSee('id="last_name-error"', false);
    }

    public function test_admins_can_edit_existing_residents(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $resident = Resident::factory()->create(['first_name' => 'Ana', 'birth_date' => '2000-01-01']);

        $this->actingAs($user)->get(route('residents.edit', $resident))
            ->assertOk()->assertSee('value="Ana"', false)->assertSee('value="2000-01-01"', false);
    }

    public function test_updates_keep_the_same_record_and_can_move_it_to_another_household(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $resident = Resident::factory()->create(['first_name' => 'Ana']);
        $originalHousehold = $resident->household;
        $newHousehold = Household::factory()->create();

        $this->actingAs($user)->put(route('residents.update', $resident), [
            'household_id' => $newHousehold->id, 'first_name' => 'Maria',
            'last_name' => 'Santos', 'contact_phone' => '09171234567',
        ])->assertRedirectToRoute('residents.show', $resident)
            ->assertSessionHas('success', 'Resident updated successfully.');

        $this->assertDatabaseHas('residents', [
            'id' => $resident->id, 'household_id' => $newHousehold->id, 'first_name' => 'Maria',
        ]);
        $this->assertDatabaseCount('residents', 1);
        $this->assertSame(0, $originalHousehold->residents()->count());
        $this->assertSame(1, $newHousehold->residents()->count());
    }

    public function test_invalid_updates_preserve_the_original_record(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $resident = Resident::factory()->create(['first_name' => 'Ana']);

        $this->actingAs($user)->from(route('residents.edit', $resident))
            ->put(route('residents.update', $resident), [
                'household_id' => 99999, 'first_name' => 'Changed', 'last_name' => 'Santos',
            ])->assertSessionHasErrors('household_id');

        $this->assertSame('Ana', $resident->fresh()->first_name);
        $this->assertDatabaseCount('residents', 1);
    }

    public function test_search_matches_full_names_and_retains_household_filtering(): void
    {
        $user = User::factory()->make(['role' => 'health']);
        $household = Household::factory()->create();
        $match = Resident::factory()->for($household)->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        Resident::factory()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        Resident::factory()->for($household)->create(['first_name' => 'Unrelated', 'last_name' => 'Name']);

        $this->actingAs($user)->get(route('residents.index', ['q' => 'maria santos', 'household_id' => $household->id]))
            ->assertOk()->assertSeeText('1 resident found')
            ->assertViewHas('residents', fn ($residents): bool => $residents->getCollection()->modelKeys() === [$match->id])
            ->assertDontSeeText('Unrelated Name');
    }

    public function test_search_can_find_a_household_number(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create(['household_no' => 'HH-1234']);
        $resident = Resident::factory()->for($household)->create();
        Resident::factory()->create();

        $this->actingAs($user)->get(route('residents.index', ['q' => 'HH-1234']))
            ->assertOk()->assertSeeText('1 resident found')
            ->assertSeeText($resident->full_name);
    }

    public function test_pagination_preserves_search_and_household_filters(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create();
        Resident::factory()->count(11)->for($household)->state(new Sequence(
            fn ($sequence) => ['first_name' => sprintf('Person%02d', $sequence->index), 'last_name' => 'Santos']
        ))->create();

        $this->actingAs($user)->get(route('residents.index', ['q' => 'Santos', 'household_id' => $household->id]))
            ->assertOk()->assertSeeText('11 residents found')->assertSeeText('Person00 Santos')->assertDontSeeText('Person10 Santos')
            ->assertSee('q=Santos&amp;household_id='.$household->id.'&amp;page=2', false);
    }

    public function test_register_lists_residents_z_to_a_and_groups_households_by_purok(): void
    {
        $user = User::factory()->make(['role' => 'health']);
        $purokTen = Purok::factory()->create(['name' => 'Purok 10']);
        $purokTwo = Purok::factory()->create(['name' => 'Purok 2']);
        $firstHousehold = Household::factory()->for($purokTen)->create(['household_no' => 'HH-0001']);
        $thirdHousehold = Household::factory()->for($purokTwo)->create(['household_no' => 'HH-0003']);
        Household::factory()->for($purokTwo)->create(['household_no' => 'HH-0002']);
        $firstResident = Resident::factory()->for($firstHousehold)->create(['last_name' => 'Aquino']);
        $lastResident = Resident::factory()->for($thirdHousehold)->create(['last_name' => 'Zamora']);

        $response = $this->actingAs($user)->get(route('residents.index', ['sort' => 'name_desc']))->assertOk();

        $response->assertSeeText('Last name A–Z')->assertSeeText('Last name Z–A')
            ->assertViewHas('residents', fn ($residents): bool => $residents->modelKeys() === [$lastResident->id, $firstResident->id]);
        $response->assertSeeInOrder([
            '<optgroup label="Purok 2">', '>HH-0002</option>', '>HH-0003</option>',
            '<optgroup label="Purok 10">', '>HH-0001</option>',
        ], false);
    }

    public function test_no_matches_provides_a_way_to_clear_filters(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        $this->actingAs($user)->get(route('residents.index', ['q' => 'Unknown']))
            ->assertOk()->assertSeeText('No residents found.')->assertSeeText('Clear filters');
    }

    public function test_missing_profiles_return_not_found(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        $this->actingAs($user)->get(route('residents.show', 99999))->assertNotFound();
    }

    public function test_resident_input_is_escaped_in_profiles_and_forms(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $resident = Resident::factory()->create(['first_name' => '<script>alert(1)</script>', 'last_name' => 'Santos']);

        $this->actingAs($user)->get(route('residents.show', $resident))
            ->assertOk()->assertSee($resident->first_name)->assertDontSee($resident->first_name, false);
    }

    public function test_household_register_has_plain_numbers_and_ordered_profile_and_registration_icons(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create();
        Resident::factory()->count(2)->for($household)->create();

        $this->actingAs($user)->get(route('households.index'))
            ->assertOk()->assertDontSee('href="'.route('residents.index', ['household_id' => $household->id]).'"', false)
            ->assertDontSee('>'.$household->household_no.'</a>', false)
            ->assertSeeInOrder([
                '>'.$household->household_no.'</th>', 'data-label="Residents">2</td>',
                'href="'.route('households.show', $household).'"', 'title="View household profile"><svg',
                'href="'.route('residents.create', ['household_id' => $household->id]).'"', 'title="Add resident"><svg',
            ], false);
    }

    public function test_dashboard_counts_and_purok_chart_reflect_registered_records(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create(['purok_id' => Purok::factory()->create(['name' => 'Purok 1'])->id]);
        Household::factory()->create(['purok_id' => Purok::factory()->create(['name' => 'Purok 2'])->id]);
        Resident::factory()->count(3)->for($household)->create();

        $this->actingAs($user)->get(route('home'))
            ->assertOk()->assertViewHas('residentCount', 3)->assertViewHas('householdCount', 2)
            ->assertViewHas('purokCount', 2)->assertSeeText('Live records')
            ->assertSeeText('Purok 1')->assertSeeText('Purok 2')
            ->assertSeeText('No upcoming activities scheduled.');
    }

    public function test_sidebar_activates_resident_navigation(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        $this->actingAs($user)->get(route('residents.index'))
            ->assertOk()->assertSee('href="'.route('residents.index').'"', false)
            ->assertSee('aria-current="page"', false);
    }
}
