<?php

namespace Tests\Feature;

use App\DeleteRecords;
use App\Models\Household;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class HouseholdHeadTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_first_registration_becomes_househead_and_replaces_the_household_phone_in_lists(): void
    {
        $house = Household::factory()->create(['contact_phone' => '09900007777']);
        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $this->get(route('households.index'))->assertOk()->assertSeeText('Unassigned');
        $this->post(route('residents.store'), [
            'household_id' => $house->id, 'first_name' => 'Zenaida', 'last_name' => 'Cruz',
        ])->assertSessionHasNoErrors();
        $first = $house->residents()->sole();
        $this->post(route('residents.store'), [
            'household_id' => $house->id, 'first_name' => 'Ana', 'last_name' => 'Cruz',
        ])->assertSessionHasNoErrors();

        $this->assertSame($first->id, $house->househead()->sole()->id);
        foreach ([route('households.index'), route('puroks.show', $house->purok)] as $url) {
            $this->get($url)->assertOk()->assertSeeText(['Househead', 'Zenaida Cruz'])
                ->assertDontSeeText('09900007777')->assertDontSee('data-label="Contact number"', false);
        }
        $this->get(route('households.show', $house))->assertOk()->assertSeeText('Change househead');
        $this->assertSame('09900007777', $house->fresh()->contact_phone);
    }

    public function test_an_admin_can_change_the_head_to_a_member_of_that_household_only(): void
    {
        $house = Household::factory()->create();
        $first = Resident::factory()->for($house)->create();
        $selected = Resident::factory()->for($house)->create();
        $outsider = Resident::factory()->create();
        $url = route('households.househead.update', $house);

        $this->actingAs(User::factory()->make(['role' => 'admin']));
        $this->put($url, ['househead_id' => $outsider->id])->assertSessionHasErrors('househead_id');
        $this->put($url, ['househead_id' => [$selected->id]])->assertSessionHasErrors('househead_id');
        $this->assertSame($first->id, $house->househead()->sole()->id);
        $this->put($url, ['househead_id' => $selected->id])->assertRedirectToRoute('households.show', $house);
        $this->assertNull($first->fresh()->is_househead);
        $this->assertSame($selected->id, $house->househead()->sole()->id);
        $this->get(route('households.index', ['q' => $house->household_no]))->assertOk()->assertSeeText($selected->full_name);
        $this->get(route('households.show', $house))->assertOk()
            ->assertSee('value="'.$selected->id.'" selected', false)
            ->assertDontSeeText($outsider->full_name);
    }

    public function test_read_only_staff_cannot_change_the_househead(): void
    {
        $house = Household::factory()->create();
        $first = Resident::factory()->for($house)->create();
        $other = Resident::factory()->for($house)->create();
        $this->get(route('households.show', $house))->assertRedirectToRoute('login');
        $this->actingAs(User::factory()->make(['role' => 'health']));
        $this->get(route('households.show', $house))->assertOk()->assertDontSeeText('Change househead');
        $this->put(route('households.househead.update', $house), ['househead_id' => $other->id])->assertForbidden();
        $this->assertSame($first->id, $house->househead()->sole()->id);
    }

    public function test_transferring_the_head_fills_the_old_vacancy_without_overwriting_the_new_head(): void
    {
        $origin = Household::factory()->create();
        $target = Household::factory()->create();
        $moving = Resident::factory()->for($origin)->create();
        $replacement = Resident::factory()->for($origin)->create();
        $targetHead = Resident::factory()->for($target)->create();
        $this->actingAs(User::factory()->make(['role' => 'admin']));

        $this->put(route('residents.update', $moving), [
            'household_id' => $target->id, 'first_name' => $moving->first_name, 'last_name' => $moving->last_name,
        ])->assertSessionHasNoErrors();

        $this->assertSame($replacement->id, $origin->househead()->sole()->id);
        $this->assertSame($targetHead->id, $target->househead()->sole()->id);
        $this->assertNull($moving->fresh()->is_househead);
    }

    public function test_removing_the_househead_selects_the_earliest_remaining_member_even_during_bulk_deletion(): void
    {
        $house = Household::factory()->create();
        [$first, $second, $last] = Resident::factory()->for($house)->count(3)->create()->all();
        $admin = User::factory()->create(['role' => 'admin']);
        $deletions = app(DeleteRecords::class);

        $deletions->delete('residents', [$first->id, $second->id], $admin, 'password', [
            $first->id => $deletions->fingerprint($first->fresh()),
            $second->id => $deletions->fingerprint($second->fresh()),
        ]);

        $this->assertSame($last->id, $house->househead()->sole()->id);
        $deletions->delete('residents', [$last->id], $admin, 'password', [
            $last->id => $deletions->fingerprint($last->fresh()),
        ]);
        $this->assertNull($house->househead()->first());
    }
}
