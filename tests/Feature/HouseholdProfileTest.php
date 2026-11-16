<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Resident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HouseholdProfileTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('searchFields')]
    public function test_the_register_can_find_households_by_details_or_a_members_name(string $field, string $value, string $search): void
    {
        $household = Household::factory()->create(['household_no' => 'HH-TARGET', 'purok' => 'Zone A', 'address' => 'Main street']);
        $other = Household::factory()->create(['household_no' => 'HH-OTHER', 'purok' => 'Zone B', 'address' => 'Side street']);
        if (in_array($field, ['first_name', 'middle_name', 'last_name', 'suffix'], true)) {
            Resident::factory()->for($household)->create([$field => $value]);
        } else {
            $household->update([$field => $value]);
        }

        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('households.index', ['q' => $search]))->assertOk()
            ->assertSeeText('1 household found')
            ->assertSee('href="'.route('households.show', $household).'"', false)
            ->assertDontSee('href="'.route('households.show', $other).'"', false);
    }

    public static function searchFields(): array
    {
        return [
            'household number' => ['household_no', 'HH-SEARCH', 'hh-search'],
            'purok' => ['purok', 'Upper Hillside', 'hillside'],
            'address' => ['address', 'Near the covered court', 'covered court'],
            'phone' => ['contact_phone', '09171234567', '1234567'],
            'first name' => ['first_name', 'Juanito', 'juanito'],
            'middle name' => ['middle_name', 'Dimaano', 'dimaano'],
            'last name' => ['last_name', 'Magsaysay', 'magsaysay'],
            'suffix' => ['suffix', 'Jr.', 'jr.'],
        ];
    }

    public function test_search_supports_multiple_name_parts_and_does_not_duplicate_households(): void
    {
        $household = Household::factory()->create();
        Resident::factory()->count(2)->for($household)->create(['first_name' => 'Ana', 'last_name' => 'Santos']);
        Resident::factory()->create(['first_name' => 'Ana', 'last_name' => 'Different']);

        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('households.index', ['q' => '  Ana   Santos  ']))
            ->assertOk()->assertSeeText('1 household found')
            ->assertViewHas('households', fn (LengthAwarePaginator $households): bool => $households->total() === 1);
    }

    public function test_purok_and_member_filters_remain_applied_when_search_matches_member_names(): void
    {
        $target = Household::factory()->create(['purok' => 'Purok 1', 'household_no' => 'HH-TARGET']);
        $other = Household::factory()->create(['purok' => 'Purok 2', 'household_no' => 'HH-OTHER']);
        Resident::factory()->for($target)->create(['last_name' => 'Santos']);
        Resident::factory()->for($other)->create(['last_name' => 'Santos']);
        Household::factory()->create(['purok' => 'Purok 1', 'household_no' => 'HH-EMPTY']);

        $this->actingAs(User::factory()->make(['role' => 'health']))
            ->get(route('households.index', ['q' => 'Santos', 'purok' => 'Purok 1', 'members' => 'with']))
            ->assertOk()->assertSeeText('1 household found')
            ->assertSee('href="'.route('households.show', $target).'"', false)
            ->assertDontSee('href="'.route('households.show', $other).'"', false)
            ->assertViewHas('householdCount', 3)->assertViewHas('residentCount', 2)->assertViewHas('withoutResidentsCount', 1);

        $this->get(route('households.index', ['q' => 'Santos', 'purok' => 'Purok 1', 'members' => 'without']))
            ->assertOk()->assertSeeText('No households found.')->assertSeeText('Clear filters');
    }

    public function test_households_without_registered_members_can_be_found(): void
    {
        $empty = Household::factory()->create();
        Resident::factory()->create();

        $this->actingAs(User::factory()->make(['role' => 'emergency']))
            ->get(route('households.index', ['members' => 'without']))
            ->assertOk()->assertSeeText('1 household found')
            ->assertSee('href="'.route('households.show', $empty).'"', false);
    }

    public function test_household_pagination_keeps_every_filter(): void
    {
        Household::factory()->count(11)->sequence(fn ($sequence): array => [
            'household_no' => sprintf('HH-%02d', $sequence->index + 1), 'purok' => 'Purok 1', 'address' => 'Balutakay',
        ])->create();

        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('households.index', ['q' => 'Balutakay', 'purok' => 'Purok 1', 'members' => 'without']))
            ->assertOk()->assertSeeText('11 households found')->assertDontSeeText('HH-11')
            ->assertSee('q=Balutakay&amp;purok=Purok%201&amp;members=without&amp;page=2', false);

        $this->get(route('households.index', ['q' => 'Balutakay', 'purok' => 'Purok 1', 'members' => 'without', 'page' => 2]))
            ->assertOk()->assertSeeText('HH-11')->assertDontSeeText('HH-01');
    }

    #[DataProvider('invalidFilters')]
    public function test_malformed_search_filters_return_validation_errors(string $field, mixed $value, string $message): void
    {
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->from(route('households.index'))->get(route('households.index', [$field => $value]))
            ->assertRedirectToRoute('households.index')->assertSessionHasErrors([$field => $message]);
    }

    public static function invalidFilters(): array
    {
        return [
            'array search' => ['q', ['unexpected'], 'The q field must be a string.'],
            'long search' => ['q', str_repeat('a', 101), 'The q field must not be greater than 100 characters.'],
            'array purok' => ['purok', ['unexpected'], 'The purok field must be a string.'],
            'missing purok' => ['purok', 'Missing', 'The selected purok is invalid.'],
            'member value' => ['members', 'injected', 'The selected members is invalid.'],
        ];
    }

    public function test_search_input_cannot_modify_the_query_or_inject_html(): void
    {
        Household::factory()->create();
        $user = User::factory()->make(['role' => 'admin']);
        $this->actingAs($user)->get(route('households.index', ['q' => "' OR 1=1 --"]))
            ->assertOk()->assertSeeText('No households found.');
        $search = '<script>alert(1)</script>';

        $this->get(route('households.index', ['q' => $search]))->assertOk()
            ->assertSee($search)->assertDontSee($search, false);
    }

    public function test_profile_shows_only_its_members_and_uses_manila_birthdays_for_ages_and_counts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-15 16:30:00', 'UTC'));
        $household = Household::factory()->create(['contact_phone' => '09171234567']);
        foreach ([
            ['first_name' => 'Exact', 'last_name' => 'Adult', 'birth_date' => '2008-11-16'],
            ['first_name' => 'Almost', 'last_name' => 'Adult', 'birth_date' => '2008-11-17'],
            ['first_name' => 'Exact', 'last_name' => 'Senior', 'birth_date' => '1966-11-16'],
            ['first_name' => 'Almost', 'last_name' => 'Senior', 'birth_date' => '1966-11-17'],
            ['first_name' => 'Unknown', 'last_name' => 'Birthday', 'birth_date' => null],
        ] as $data) {
            Resident::factory()->for($household)->create($data);
        }
        $outsider = Resident::factory()->create(['first_name' => 'PrivateOther', 'last_name' => 'Household']);

        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('households.show', $household))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSeeText($household->address)->assertSeeText('09171234567')
            ->assertSeeText('Registered')->assertSeeText('Last updated')
            ->assertSeeText('Unknown Birthday')->assertDontSeeText($outsider->full_name)
            ->assertSeeInOrder(['Exact Adult', 'Nov 16, 2008', '<td>18</td>'], false)
            ->assertSeeInOrder(['Exact Senior', 'Nov 16, 1966', '<td>60</td>'], false)
            ->assertViewHas('household', fn (Household $household): bool => $household->residents_count === 5 && $household->minors_count === 1 && $household->seniors_count === 1)
            ->assertSee('href="'.route('residents.create', ['household_id' => $household->id]).'"', false)
            ->assertSee('href="'.route('households.edit', $household).'"', false);
    }

    public function test_member_pagination_and_counts_stay_within_the_selected_household(): void
    {
        $household = Household::factory()->create();
        Resident::factory()->count(11)->for($household)->sequence(fn ($sequence): array => [
            'first_name' => sprintf('Member%02d', $sequence->index + 1), 'last_name' => 'Santos',
        ])->create();
        $other = Resident::factory()->create(['first_name' => 'OtherHousehold', 'last_name' => 'Resident']);
        $this->actingAs(User::factory()->make(['role' => 'health']))
            ->get(route('households.show', $household))->assertOk()->assertDontSeeText('Member11 Santos')
            ->assertDontSeeText($other->full_name)
            ->assertViewHas('household', fn (Household $household): bool => $household->residents_count === 11);

        $this->get(route('households.show', ['household' => $household, 'page' => 2]))
            ->assertOk()->assertSeeText('Member11 Santos')->assertDontSeeText('Member01 Santos')->assertDontSeeText($other->full_name);
        $this->get(route('households.show', ['household' => $household, 'page' => 99]))
            ->assertOk()->assertSeeText('No members on this page.')->assertDontSeeText('No residents registered to this household yet.');
    }

    public function test_an_empty_profile_explains_how_to_add_members(): void
    {
        $household = Household::factory()->create(['contact_phone' => null]);
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('households.show', $household))->assertOk()
            ->assertSeeText('No residents registered to this household yet.')
            ->assertSeeText('Not provided')
            ->assertSee('href="'.route('residents.create', ['household_id' => $household->id]).'"', false);
    }

    #[DataProvider('viewRoles')]
    public function test_authorized_staff_can_view_household_profiles_without_admin_controls(string $role): void
    {
        $household = Household::factory()->create();
        $this->actingAs(User::factory()->make(['role' => $role]))
            ->get(route('households.show', $household))->assertOk()
            ->assertDontSee('href="'.route('households.edit', $household).'"', false)
            ->assertDontSee('href="'.route('residents.create', ['household_id' => $household->id]).'"', false);
    }

    public static function viewRoles(): array
    {
        return ['health' => ['health'], 'emergency' => ['emergency']];
    }

    public function test_guests_cannot_read_or_modify_household_profiles(): void
    {
        $household = Household::factory()->create();
        $this->get(route('households.show', $household))->assertRedirectToRoute('login');
        $this->get(route('households.edit', $household))->assertRedirectToRoute('login');
        $this->put(route('households.update', $household), [])->assertRedirectToRoute('login');
    }

    #[DataProvider('nonViewRoles')]
    public function test_unrelated_roles_cannot_read_household_profiles(string $role): void
    {
        $household = Household::factory()->create();
        $this->actingAs(User::factory()->make(['role' => $role]))
            ->get(route('households.show', $household))->assertForbidden();
    }

    public static function nonViewRoles(): array
    {
        return ['finance' => ['finance'], 'resident' => ['resident'], 'pending' => ['pending']];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_admins_can_open_edit_forms_or_save_household_changes(string $role): void
    {
        $household = Household::factory()->create(['address' => 'Original address']);
        $this->actingAs(User::factory()->make(['role' => $role]))
            ->get(route('households.edit', $household))->assertForbidden();
        $this->put(route('households.update', $household), ['household_no' => $household->household_no, 'purok' => 'Changed', 'address' => 'Changed'])->assertForbidden();
        $this->assertSame('Original address', $household->fresh()->address);
    }

    public static function nonAdminRoles(): array
    {
        return ['health' => ['health'], 'emergency' => ['emergency'], 'finance' => ['finance'], 'resident' => ['resident'], 'pending' => ['pending']];
    }

    public function test_admins_can_edit_household_details_without_changing_membership_or_other_records(): void
    {
        $household = Household::factory()->create(['household_no' => 'HH-OLD']);
        $resident = Resident::factory()->for($household)->create();
        $other = Household::factory()->create(['address' => 'Other address']);
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('households.edit', $household))->assertOk()
            ->assertSee('value="HH-OLD"', false)
            ->assertSee('action="'.route('households.update', $household).'"', false);

        $this->put(route('households.update', $household), [
            'household_no' => 'HH-UPDATED', 'purok' => 'Purok 7', 'address' => 'Updated address', 'contact_phone' => '',
            'id' => $other->id, 'created_at' => '1900-01-01', 'residents_count' => 999,
        ])->assertRedirectToRoute('households.show', $household)->assertSessionHas('success', 'Household updated successfully.');
        $this->assertDatabaseHas('households', ['id' => $household->id, 'household_no' => 'HH-UPDATED', 'purok' => 'Purok 7', 'address' => 'Updated address', 'contact_phone' => null]);
        $this->assertSame($household->id, $resident->fresh()->household_id);
        $this->assertSame('Other address', $other->fresh()->address);
        $this->assertSame($household->created_at->toDateTimeString(), $household->fresh()->created_at->toDateTimeString());
    }

    public function test_an_unchanged_number_can_be_saved_but_another_households_number_cannot(): void
    {
        $household = Household::factory()->create(['household_no' => 'HH-FIRST', 'address' => 'Original']);
        $other = Household::factory()->create(['household_no' => 'HH-SECOND']);
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->put(route('households.update', $household), ['household_no' => 'HH-FIRST', 'purok' => 'Purok 1', 'address' => 'Updated'])
            ->assertSessionHasNoErrors()->assertRedirectToRoute('households.show', $household);

        $this->from(route('households.edit', $household))->put(route('households.update', $household), [
            'household_no' => 'HH-SECOND', 'purok' => 'Changed', 'address' => 'Wrong', 'ignore_id' => $other->id,
        ])->assertRedirectToRoute('households.edit', $household)
            ->assertSessionHasErrors(['household_no' => 'The household no has already been taken.']);
        $this->assertSame('HH-FIRST', $household->fresh()->household_no);
        $this->assertSame('Updated', $household->fresh()->address);
    }

    public function test_required_edit_fields_are_validated_before_updating(): void
    {
        $household = Household::factory()->create(['address' => 'Original']);
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->put(route('households.update', $household), [])
            ->assertSessionHasErrors([
                'household_no' => 'The household no field is required.',
                'purok' => 'The purok field is required.',
                'address' => 'The address field is required.',
            ]);
        $this->assertSame('Original', $household->fresh()->address);
    }

    public function test_profiles_and_edit_forms_escape_household_and_member_input(): void
    {
        $household = Household::factory()->create([
            'household_no' => '<b>HH</b>', 'purok' => '<b>Purok</b>', 'address' => '<script>address()</script>', 'contact_phone' => '<b>Phone</b>',
        ]);
        $resident = Resident::factory()->for($household)->create(['first_name' => '<script>name()</script>', 'last_name' => 'Santos', 'contact_phone' => '<script>phone()</script>']);
        $user = User::factory()->make(['role' => 'admin']);
        $response = $this->actingAs($user)->get(route('households.show', $household))->assertOk();
        foreach ([$household->household_no, $household->purok, $household->address, $household->contact_phone, $resident->full_name, $resident->contact_phone] as $value) {
            $response->assertSee($value)->assertDontSee($value, false);
        }
        $this->get(route('households.edit', $household))->assertOk()
            ->assertSee($household->address)->assertDontSee($household->address, false);
    }

    public function test_missing_household_profiles_and_edit_targets_return_not_found(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $this->get(route('households.show', 999999))->assertNotFound();
        $this->get(route('households.edit', 999999))->assertNotFound();
        $this->put(route('households.update', 999999), [])->assertNotFound();
    }

    public function test_resident_pages_link_back_to_their_household_profile(): void
    {
        $resident = Resident::factory()->create();
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('residents.show', $resident))->assertOk()
            ->assertSee('href="'.route('households.show', $resident->household_id).'"', false);
        $this->get(route('residents.index'))->assertOk()
            ->assertSee('href="'.route('households.show', $resident->household_id).'"', false);
    }

    public function test_age_group_counts_remain_correct_on_leap_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2024-02-29 12:00:00', 'Asia/Manila'));
        $household = Household::factory()->create();
        Resident::factory()->for($household)->create(['first_name' => 'Still', 'last_name' => 'Seventeen', 'birth_date' => '2006-03-01']);
        Resident::factory()->for($household)->create(['first_name' => 'Already', 'last_name' => 'Eighteen', 'birth_date' => '2006-02-28']);

        $this->actingAs(User::factory()->make(['role' => 'health']))
            ->get(route('households.show', $household))->assertOk()
            ->assertViewHas('household', fn (Household $household): bool => $household->minors_count === 1)
            ->assertSeeInOrder(['Still Seventeen', 'Mar 1, 2006', '<td>17</td>'], false);
    }

    #[DataProvider('saveActions')]
    public function test_competing_household_numbers_return_a_validation_error_instead_of_a_database_error(string $action): void
    {
        $household = Household::factory()->create(['household_no' => 'HH-ORIGINAL', 'address' => 'Original address']);
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $dispatcher = Household::getEventDispatcher();
        Household::setEventDispatcher(clone $dispatcher);
        Household::saving(function (Household $record): void {
            if ($record->household_no === 'HH-RACE') {
                DB::table('households')->insert([
                    'household_no' => 'HH-RACE', 'purok' => 'Purok 1', 'address' => 'Competing record',
                ]);
            }
        });
        try {
            $payload = ['household_no' => 'HH-RACE', 'purok' => 'Purok 2', 'address' => 'Our attempted change'];
            $response = $action === 'store'
                ? $this->post(route('households.store'), $payload)
                : $this->put(route('households.update', $household), $payload);
            $response->assertSessionHasErrors(['household_no' => 'The household no has already been taken.']);
        } finally {
            Household::setEventDispatcher($dispatcher);
        }
        $this->assertSame('Original address', $household->fresh()->address);
        $this->assertDatabaseHas('households', ['household_no' => 'HH-RACE', 'address' => 'Competing record']);
        $this->assertDatabaseMissing('households', ['address' => 'Our attempted change']);
    }

    public static function saveActions(): array
    {
        return ['create' => ['store'], 'edit' => ['update']];
    }
}
