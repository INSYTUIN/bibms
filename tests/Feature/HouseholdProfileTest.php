<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Purok;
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
        $household = Household::factory()->create(['household_no' => 'HH-0017', 'purok_id' => Purok::factory()->create(['name' => 'Zone A'])->id]);
        $other = Household::factory()->create(['household_no' => 'HH-0018', 'purok_id' => Purok::factory()->create(['name' => 'Zone B'])->id]);
        if (in_array($field, ['first_name', 'middle_name', 'last_name', 'suffix'], true)) {
            Resident::factory()->for($household)->create([$field => $value]);
        } else {
            if ($field === 'purok') {
                $household->purok->update(['name' => $value]);
            } else {
                $household->update([$field => $value]);
            }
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
            'household number' => ['household_no', 'HH-0020', 'hh-0020'],
            'purok' => ['purok', 'Upper Hillside', 'hillside'],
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
        $purok = Purok::factory()->create(['name' => 'Purok 1']);
        $target = Household::factory()->create(['purok_id' => $purok->id, 'household_no' => 'HH-0017']);
        $other = Household::factory()->create(['purok_id' => Purok::factory()->create(['name' => 'Purok 2'])->id, 'household_no' => 'HH-0018']);
        Resident::factory()->for($target)->create(['last_name' => 'Santos']);
        Resident::factory()->for($other)->create(['last_name' => 'Santos']);
        Household::factory()->create(['purok_id' => $purok->id, 'household_no' => 'HH-0019']);

        $this->actingAs(User::factory()->make(['role' => 'health']))
            ->get(route('households.index', ['q' => 'Santos', 'purok_id' => $purok->id, 'members' => 'with']))
            ->assertOk()->assertSeeText('1 household found')
            ->assertSee('href="'.route('households.show', $target).'"', false)
            ->assertDontSee('href="'.route('households.show', $other).'"', false)
            ->assertViewHas('householdCount', 3)->assertViewHas('residentCount', 2)->assertViewHas('withoutResidentsCount', 1);

        $this->get(route('households.index', ['q' => 'Santos', 'purok_id' => $purok->id, 'members' => 'without']))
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
        $purok = Purok::factory()->create(['name' => 'Purok 1']);
        Household::factory()->count(11)->sequence(fn ($sequence): array => [
            'household_no' => sprintf('HH-%04d', $sequence->index + 1), 'purok_id' => $purok->id,
        ])->create();

        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('households.index', ['q' => 'Purok 1', 'purok_id' => $purok->id, 'members' => 'without']))
            ->assertOk()->assertSeeText('11 households found')->assertDontSeeText('HH-0011')
            ->assertSee('q=Purok%201&amp;purok_id='.$purok->id.'&amp;members=without&amp;page=2', false);

        $this->get(route('households.index', ['q' => 'Purok 1', 'purok_id' => $purok->id, 'members' => 'without', 'page' => 2]))
            ->assertOk()->assertSeeText('HH-0011')->assertDontSeeText('HH-0001');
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
            'array purok' => ['purok_id', ['unexpected'], 'The purok field must be an integer.'],
            'missing purok' => ['purok_id', 999, 'The selected purok is invalid.'],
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
            ->assertSeeText($household->survey_date->format('M j, Y'))->assertDontSeeText('09171234567')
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
            ->assertOk()->assertSeeText('Member11 Santos')->assertViewHas('residents', fn ($members): bool => $members->count() === 1)
            ->assertDontSeeText($other->full_name);
        $this->get(route('households.show', ['household' => $household, 'page' => 99]))
            ->assertOk()->assertSeeText('No members on this page.')->assertDontSeeText('No residents registered to this household yet.');
    }

    public function test_an_empty_profile_explains_how_to_add_members(): void
    {
        $household = Household::factory()->create(['contact_phone' => null]);
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('households.show', $household))->assertOk()
            ->assertSeeText('No residents registered to this household yet.')
            ->assertSeeText('Unassigned')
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
        $household = Household::factory()->create(['survey_date' => '2026-01-01']);
        $this->actingAs(User::factory()->make(['role' => $role]))
            ->get(route('households.edit', $household))->assertForbidden();
        $this->put(route('households.update', $household), ['household_no' => $household->household_no, 'purok_id' => $household->purok_id, 'survey_date' => '2026-01-07'])->assertForbidden();
        $this->assertSame('2026-01-01', $household->fresh()->survey_date->format('Y-m-d'));
    }

    public static function nonAdminRoles(): array
    {
        return ['health' => ['health'], 'emergency' => ['emergency'], 'finance' => ['finance'], 'resident' => ['resident'], 'pending' => ['pending']];
    }

    public function test_admins_can_edit_household_details_without_changing_membership_or_other_records(): void
    {
        $household = Household::factory()->create(['household_no' => 'HH-0031']);
        $resident = Resident::factory()->for($household)->create();
        $other = Household::factory()->create(['survey_date' => '2026-01-02']);
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->get(route('households.edit', $household))->assertOk()
            ->assertSee('value="HH-0031"', false)
            ->assertSee('action="'.route('households.update', $household).'"', false);

        $this->put(route('households.update', $household), [
            'household_no' => 'HH-0032', 'purok_id' => $other->purok_id, 'survey_date' => '2026-01-03', 'contact_phone' => '',
            'id' => $other->id, 'created_at' => '1900-01-01', 'residents_count' => 999,
        ])->assertRedirectToRoute('households.show', $household)->assertSessionHas('success', 'Household updated successfully.');
        $this->assertDatabaseHas('households', ['id' => $household->id, 'household_no' => 'HH-0032', 'purok_id' => $other->purok_id, 'contact_phone' => null]);
        $this->assertSame('2026-01-03', $household->fresh()->survey_date->format('Y-m-d'));
        $this->assertSame($household->id, $resident->fresh()->household_id);
        $this->assertSame('2026-01-02', $other->fresh()->survey_date->format('Y-m-d'));
        $this->assertSame($household->created_at->toDateTimeString(), $household->fresh()->created_at->toDateTimeString());
    }

    public function test_an_unchanged_number_can_be_saved_but_another_households_number_cannot(): void
    {
        $household = Household::factory()->create(['household_no' => 'HH-0033', 'survey_date' => '2026-01-04']);
        $other = Household::factory()->create(['household_no' => 'HH-0034']);
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->put(route('households.update', $household), ['household_no' => 'HH-0033', 'purok_id' => $household->purok_id, 'survey_date' => '2026-01-05'])
            ->assertSessionHasNoErrors()->assertRedirectToRoute('households.show', $household);

        $this->from(route('households.edit', $household))->put(route('households.update', $household), [
            'household_no' => 'HH-0034', 'purok_id' => $household->purok_id, 'survey_date' => '2026-01-06', 'ignore_id' => $other->id,
        ])->assertRedirectToRoute('households.edit', $household)
            ->assertSessionHasErrors(['household_no' => Household::DUPLICATE_NUMBER]);
        $this->assertSame('HH-0033', $household->fresh()->household_no);
        $this->assertSame('2026-01-05', $household->fresh()->survey_date->format('Y-m-d'));
    }

    public function test_required_edit_fields_are_validated_before_updating(): void
    {
        $household = Household::factory()->create(['survey_date' => '2026-01-04']);
        $this->actingAs(User::factory()->make(['role' => 'admin']))
            ->put(route('households.update', $household), [])
            ->assertSessionHasErrors([
                'household_no' => 'The house number field is required.',
                'purok_id' => 'The purok field is required.',
                'survey_date' => 'The survey date field is required.',
            ]);
        $this->assertSame('2026-01-04', $household->fresh()->survey_date->format('Y-m-d'));
    }

    public function test_profiles_and_edit_forms_escape_household_and_member_input(): void
    {
        $household = Household::factory()->createQuietly([
            'household_no' => '<b>HH</b>', 'purok_id' => Purok::factory()->create(['name' => '<b>Purok</b>'])->id, 'contact_phone' => '<b>Phone</b>',
        ]);
        $resident = Resident::factory()->for($household)->create(['first_name' => '<script>name()</script>', 'last_name' => 'Santos', 'contact_phone' => '<script>phone()</script>']);
        $user = User::factory()->make(['role' => 'admin']);
        $response = $this->actingAs($user)->get(route('households.show', $household))->assertOk()
            ->assertDontSee($household->contact_phone);
        foreach ([$household->household_no, $household->purok->name, $resident->full_name, $resident->contact_phone] as $value) {
            $response->assertSee($value)->assertDontSee($value, false);
        }
        $this->get(route('households.edit', $household))->assertOk()
            ->assertSee($household->purok->name)->assertDontSee($household->purok->name, false);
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
        $household = Household::factory()->create(['household_no' => 'HH-0035', 'survey_date' => '2026-01-01']);
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $dispatcher = Household::getEventDispatcher();
        Household::setEventDispatcher(clone $dispatcher);
        Household::saving(function (Household $record): void {
            if ($record->household_no === 'HH-0036') {
                DB::table('households')->insert([
                    'household_no' => 'HH-0036', 'purok_id' => $record->purok_id, 'survey_date' => '2026-01-08',
                ]);
            }
        });
        try {
            $payload = ['household_no' => 'HH-0036', 'purok_id' => $household->purok_id, 'survey_date' => '2026-01-09'];
            $response = $action === 'store'
                ? $this->post(route('households.store'), $payload)
                : $this->put(route('households.update', $household), $payload);
            $response->assertSessionHasErrors(['household_no' => Household::DUPLICATE_NUMBER]);
        } finally {
            Household::setEventDispatcher($dispatcher);
        }
        $this->assertSame('2026-01-01', $household->fresh()->survey_date->format('Y-m-d'));
        $this->assertDatabaseMissing('households', ['household_no' => 'HH-0036', 'survey_date' => '2026-01-08']);
        $this->assertDatabaseMissing('households', ['survey_date' => '2026-01-09']);
    }

    public static function saveActions(): array
    {
        return ['create' => ['store'], 'edit' => ['update']];
    }
}
