<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ActivityParticipationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_resident_can_join_from_the_overview_and_see_the_updated_goal_and_confirmation(): void
    {
        $activity = Activity::factory()->create(['title' => 'Coastal cleanup', 'ideal_headcount' => 12]);
        $user = User::factory()->resident()->create();
        $other = Resident::factory()->create();

        $this->actingAs($user)->get(route('portal.index'))->assertOk()
            ->assertSee('action="'.route('portal.activities.join', $activity).'"', false)
            ->assertSee('class="activity-progress" value="0"', false);

        $this->followingRedirects()->post(route('portal.activities.join', $activity), [
            'return_to' => 'overview', 'resident_id' => $other->id,
        ])->assertOk()->assertSeeText(['Thanks for joining!', 'Coastal cleanup', '1 joined', 'Goal 12', 'You joined'])
            ->assertSee('data-activity-join-dialog', false)->assertSee('class="activity-progress" value="1"', false)
            ->assertDontSee('action="'.route('portal.activities.join', $activity).'"', false);
        $this->assertDatabaseHas('activity_resident', ['activity_id' => $activity->id, 'resident_id' => $user->resident_id]);
        $this->assertDatabaseCount('activity_resident', 1);

        $this->get(route('activities.show', $activity))->assertOk()->assertSeeText('You joined')
            ->assertDontSee('data-activity-join-dialog', false);
    }

    public function test_signup_is_idempotent_per_resident_and_the_goal_does_not_cap_joining(): void
    {
        $activity = Activity::factory()->create(['ideal_headcount' => 1]);
        $first = User::factory()->resident()->create();
        $second = User::factory()->resident()->create();
        $activity->participants()->attach($first->resident_id);
        $url = route('portal.activities.join', $activity);

        $this->actingAs($first)->post($url)->assertRedirect(route('activities.index').'#activity-'.$activity->id)
            ->assertSessionMissing('joined_activity');
        $this->assertDatabaseCount('activity_resident', 1);

        $this->actingAs($second)->followingRedirects()->post($url)->assertOk()
            ->assertSeeText(['2 joined', 'Goal reached', 'You joined'])
            ->assertSee('class="activity-progress" value="1"', false);
        $this->assertDatabaseCount('activity_resident', 2);
    }

    public function test_an_existing_activity_shows_progress_against_the_default_goal_after_joining(): void
    {
        $activity = Activity::factory()->create();
        $this->actingAs(User::factory()->resident()->create());

        $this->followingRedirects()->post(route('portal.activities.join', $activity), ['return_to' => 'details'])
            ->assertOk()->assertSeeText(['1 joined', 'Goal 20 (default)', 'You joined'])
            ->assertSee('class="activity-progress" value="1"', false)
            ->assertSee('max="20"', false);
        $this->assertDatabaseCount('activity_resident', 1);
    }

    public function test_signups_are_closed_for_past_activities_and_deleted_activities_are_unavailable(): void
    {
        $past = Activity::factory()->create(['starts_at' => now()->subHour()]);
        $removed = Activity::factory()->create();
        $removed->delete();
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('activities.show', $past))->assertOk()->assertSeeText('This activity has already started.')
            ->assertDontSee('action="'.route('portal.activities.join', $past).'"', false);
        $this->from(route('activities.show', $past))->post(route('portal.activities.join', $past))
            ->assertRedirectToRoute('activities.show', $past)->assertSessionHasErrors(['activity' => 'This activity has already started.']);
        $this->post(route('portal.activities.join', $removed))->assertNotFound();
        $this->assertDatabaseCount('activity_resident', 0);
    }

    #[TestWith(['admin'])]
    #[TestWith(['health'])]
    #[TestWith(['pending'])]
    #[TestWith(['resident'])]
    public function test_accounts_without_resident_portal_access_cannot_join(string $role): void
    {
        $activity = Activity::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role, 'resident_id' => null]));

        $this->post(route('portal.activities.join', $activity))->assertForbidden();
        $this->assertDatabaseCount('activity_resident', 0);
    }

    public function test_guests_must_sign_in_to_join_activities(): void
    {
        $activity = Activity::factory()->create();

        $this->post(route('portal.activities.join', $activity))->assertRedirectToRoute('login');
        $this->assertDatabaseCount('activity_resident', 0);
    }

    public function test_admin_can_set_an_ideal_headcount_on_an_existing_activity(): void
    {
        $activity = Activity::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->patch(route('activities.headcount.update', $activity), ['ideal_headcount' => 20])
            ->assertRedirectToRoute('activities.show', $activity);
        $this->assertSame(20, $activity->refresh()->ideal_headcount);
    }

    public function test_resident_cannot_change_the_ideal_headcount(): void
    {
        $activity = Activity::factory()->create(['ideal_headcount' => 20]);
        $this->actingAs(User::factory()->resident()->create());

        $this->patch(route('activities.headcount.update', $activity), ['ideal_headcount' => 1])->assertForbidden();
        $this->assertSame(20, $activity->refresh()->ideal_headcount);
    }
}
