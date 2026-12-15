<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PurokTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_go_from_an_empty_register_to_a_new_resident_profile(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('puroks.index'))->assertOk()->assertSeeText('No puroks registered yet.');
        $this->get(route('households.create'))->assertOk()->assertSeeText('Add a purok first.')->assertDontSee('name="household_no"', false);
        $this->get(route('puroks.create'))->assertOk()->assertSee('name="leader_name"', false);
        $response = $this->post(route('puroks.store'), [
            'name' => '  purok  08 ', 'leader_name' => 'Ana Cruz', 'contact_phone' => '09171110000',
            'description' => 'Near the school', 'id' => 200,
        ])->assertSessionHasNoErrors();
        $purok = Purok::sole();
        $response->assertRedirectToRoute('puroks.show', $purok);
        $this->assertSame('PRK-0001', $purok->reference);
        $this->get(route('puroks.show', $purok))->assertOk()->assertSeeText('Purok 8')->assertSeeText('Near the school')
            ->assertSee(route('households.create', ['purok_id' => $purok->id]));
        $this->get(route('households.create', ['purok_id' => $purok->id]))->assertOk()
            ->assertSee('value="'.$purok->id.'" selected', false);
        $response = $this->post(route('households.store'), [
            'purok_id' => $purok->id, 'household_no' => '1', 'survey_date' => '2026-01-03',
        ])->assertSessionHasNoErrors();
        $house = $purok->households()->sole();
        $response->assertRedirectToRoute('households.show', $house);
        $this->assertSame('HH-0001', $house->household_no);
        $this->get(route('puroks.show', $purok))->assertOk()->assertSee(route('residents.create', ['household_id' => $house->id]));
        $this->get(route('residents.create', ['household_id' => $house->id]))->assertOk()->assertSeeText('HH-0001 — Purok 8');
        $data = ['household_id' => $house->id, 'first_name' => 'Ella', 'last_name' => 'Reyes', 'birth_date' => '2000-01-01'];
        $response = $this->post(route('residents.store'), $data + ['id' => 98])->assertSessionHasNoErrors();
        $resident = $purok->residents()->sole();
        $response->assertRedirectToRoute('residents.show', $resident);
        $this->get(route('residents.show', $resident))->assertOk()->assertSeeText('RES-000001')->assertSeeText('HH-0001');
        $this->post(route('residents.store'), $data)->assertSessionHasErrors('first_name');
        $this->assertDatabaseCount('residents', 1);
    }

    public function test_renaming_a_purok_keeps_links_and_ids_and_rejects_duplicate_names(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $purok = Purok::factory()->create(['name' => 'Purok 5']);
        $household = Household::factory()->for($purok)->create();
        $resident = Resident::factory()->for($household)->create();
        $other = Purok::factory()->create(['name' => 'Upper Hill']);
        $this->get(route('puroks.edit', $purok))->assertOk()->assertSee('value="Purok 5"', false);
        $this->post(route('puroks.store'), ['name' => '05'])->assertSessionHasErrors('name');
        $this->put(route('puroks.update', $purok), ['name' => 'upper  HILL'])->assertSessionHasErrors('name');
        $this->put(route('puroks.update', $purok), ['name' => 'Lower Hill', 'id' => $other->id])->assertRedirectToRoute('puroks.show', $purok);
        $this->get(route('puroks.index', ['q' => $purok->reference]))->assertOk()->assertSeeText('Lower Hill')->assertDontSeeText('Upper Hill');
        $this->get(route('households.show', $household))->assertOk()->assertSeeText('Lower Hill')->assertSeeText($purok->reference)->assertSeeText($resident->reference);
        $this->assertDatabaseCount('puroks', 2);
    }

    public function test_survey_numbers_are_unique_across_all_puroks_and_formatting_variations(): void
    {
        $household = Household::factory()->create(['household_no' => '7']);
        $other = Household::factory()->create(['household_no' => 'HH-0010']);
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $data = ['purok_id' => $other->purok_id, 'survey_date' => '2026-01-02'];
        foreach (['7', '0007', 'hh-07', 'HH-0007'] as $number) {
            $this->post(route('households.store'), $data + ['household_no' => $number])->assertSessionHasErrors(['household_no' => Household::DUPLICATE_NUMBER]);
            $this->put(route('households.update', $other), $data + ['household_no' => $number])->assertSessionHasErrors('household_no');
        }
        $this->assertSame('HH-0010', $other->fresh()->household_no);
        $this->assertSame('HH-0007', $household->fresh()->household_no);
        $this->post(route('households.store'), $data + ['household_no' => '9999'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('households', ['household_no' => 'HH-9999']);
        $this->assertDatabaseCount('households', 3);
    }

    public function test_malformed_values_and_missing_parents_are_rejected(): void
    {
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $this->post(route('puroks.store'), ['name' => 'PRK-0001', 'contact_phone' => 'abc'])->assertSessionHasErrors(['name', 'contact_phone']);
        $this->from(route('puroks.create'))->followingRedirects()->post(route('puroks.store'), ['name' => ['invalid']])->assertOk()->assertSeeText('The name field must be a string.');
        $purok = Purok::factory()->create();
        foreach (['0', 'HH-0000', '00001', '10000', 'HH-12345', '-1', '3.1', '1e3', 'HH-1A', ['2']] as $number) {
            $this->post(route('households.store'), ['purok_id' => $purok->id, 'household_no' => $number, 'survey_date' => '2026-01-02'])->assertSessionHasErrors('household_no');
        }
        $purok->delete();
        $this->post(route('households.store'), ['purok_id' => $purok->id, 'household_no' => '1', 'survey_date' => '2026-01-02'])->assertSessionHasErrors('purok_id');
        $this->post(route('residents.store'), ['household_id' => 999, 'first_name' => 'A', 'last_name' => 'B'])->assertSessionHasErrors('household_id');
        $this->assertDatabaseCount('households', 0);
        $this->assertDatabaseCount('residents', 0);
    }

    public function test_reassigning_a_resident_keeps_their_id_and_updates_purok_totals(): void
    {
        $person = Resident::factory()->create();
        $old = $person->household->purok;
        $target = Household::factory()->create();
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $this->put(route('residents.update', $person), [
            'first_name' => $person->first_name, 'last_name' => $person->last_name, 'household_id' => $target->id,
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('residents.show', $person);

        $this->assertSame($person->reference, $target->purok->residents()->sole()->reference);
        $this->assertSame(0, $old->residents()->count());
        $this->get(route('residents.edit', $person))->assertOk()->assertSeeText($person->reference);
    }

    public function test_search_and_member_counts_stay_within_the_selected_purok(): void
    {
        $a = Household::factory()->create();
        $b = Household::factory()->create();
        $resident = Resident::factory()->for($a)->create(['last_name' => 'Ramos']);
        $other = Resident::factory()->for($b)->create(['last_name' => 'Ramos']);
        $this->actingAs(User::factory()->make(['role' => 'health']));
        $this->get(route('puroks.show', [$a->purok, 'q' => 'Ramos']))->assertOk()
            ->assertSeeText($a->household_no)->assertDontSeeText($b->household_no)->assertSeeText('1 household found');
        $this->get(route('residents.index', ['purok_id' => $a->purok_id, 'q' => 'Ramos']))->assertOk()->assertSeeText($resident->reference)->assertDontSeeText($other->reference);
        $this->get(route('residents.index', ['q' => $other->reference]))->assertOk()->assertSeeText($other->reference)->assertDontSeeText($resident->reference);
        $this->get(route('households.index', ['q' => $resident->reference]))->assertOk()->assertSeeText($a->household_no)->assertDontSeeText($b->household_no);
    }

    #[DataProvider('roles')]
    public function test_purok_access_obeys_registry_permissions(string $role, bool $readable): void
    {
        $purok = Household::factory()->create()->purok;
        $this->get(route('puroks.index'))->assertRedirectToRoute('login');
        $this->actingAs(User::factory()->make(['role' => $role]));
        foreach ([route('puroks.index'), route('puroks.show', $purok)] as $url) {
            $response = $this->get($url);
            if ($readable) {
                $response->assertOk()->assertDontSee(route('puroks.create'))->assertDontSee(route('households.create'))->assertDontSee(route('residents.create'));
            } else {
                $response->assertForbidden();
            }
        }
        $this->get(route('puroks.create'))->assertForbidden();
        $this->get(route('puroks.edit', $purok))->assertForbidden();
        $this->post(route('puroks.store'), ['name' => 'New'])->assertForbidden();
        $this->put(route('puroks.update', $purok), ['name' => 'Changed'])->assertForbidden();
        $this->assertDatabaseCount('puroks', 1);
    }

    public static function roles(): array
    {
        return [['emergency', true], ['health', true], ['finance', false], ['resident', false], ['pending', false]];
    }

    public function test_legacy_numbers_are_preserved_for_review_without_losing_members_or_assigning_a_duplicate(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $migration = require database_path('migrations/2026_12_14_125309_link_households_to_puroks.php');
        $migration->down();
        DB::table('households')->insert([
            ['household_no' => '1', 'purok' => '8'], ['household_no' => 'HH-0001', 'purok' => 'Purok 08'],
            ['household_no' => 'bad', 'purok' => 'Riverside'], ['household_no' => '0009', 'purok' => 'Riverside'],
        ]);
        $id = DB::table('households')->where('household_no', '1')->value('id');
        $member = Resident::factory()->create(['household_id' => $id]);
        DB::statement('PRAGMA defer_foreign_keys = ON');
        $migration->up();
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertDatabaseCount('puroks', 2);
        $this->assertDatabaseHas('households', ['household_no' => 'HH-0009', 'legacy_household_no' => '0009']);
        $this->assertSame(3, Household::whereNull('household_no')->count());
        $this->assertSame($id, $member->fresh()->household_id);
        $pending = Household::findOrFail($id);
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $this->get(route('households.index', ['review' => 1]))->assertOk()->assertSeeText('Review needed')->assertDontSeeText('HH-0009');
        $this->get(route('households.show', $pending))->assertOk()->assertSeeText($member->reference)->assertDontSee(route('residents.create'));
        $this->post(route('residents.store'), ['household_id' => $id, 'first_name' => 'Ana', 'last_name' => 'Cruz'])->assertSessionHasErrors('household_id');
        $data = ['household_no' => '1', 'purok_id' => $pending->purok_id, 'survey_date' => '2026-01-01'];
        $this->post(route('households.store'), $data)->assertSessionHasErrors('household_no');
        $this->put(route('households.update', $pending), $data)->assertSessionHasNoErrors();
        $this->assertSame('HH-0001', $member->fresh()->household->household_no);
        $this->assertDatabaseCount('households', 4);

        $migration->down();
        $this->assertDatabaseHas('households', ['id' => $id, 'household_no' => '1', 'purok' => '8']);
        $this->assertDatabaseHas('households', ['household_no' => 'HH-0001', 'purok' => 'Purok 08']);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }
}
