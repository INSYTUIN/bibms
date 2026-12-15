<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('guestEndpoints')]
    public function test_activities_require_login(string $method, string $path): void
    {
        $this->{$method}($path)->assertRedirectToRoute('login');
    }

    public static function guestEndpoints(): array
    {
        return ['list' => ['get', '/activities'], 'form' => ['get', '/activities/create'],
            'add' => ['post', '/activities'], 'remove' => ['delete', '/activities/1']];
    }

    #[DataProvider('activityPermissions')]
    public function test_activity_permissions_follow_the_users_role(string $role, ?int $residentId, bool $canView, bool $canManage): void
    {
        $user = User::factory()->make(['role' => $role, 'resident_id' => $residentId]);

        $this->assertSame($canView, Gate::forUser($user)->allows('view-activities'));
        $this->assertSame($canManage, Gate::forUser($user)->allows('manage-activities'));
    }

    public static function activityPermissions(): array
    {
        return ['administrator' => ['admin', null, true, true],
            'emergency' => ['emergency', null, true, false], 'health' => ['health', null, true, false],
            'finance' => ['finance', null, true, false], 'resident' => ['resident', 1, true, false],
            'unlinked resident' => ['resident', null, false, false],
            'pending' => ['pending', null, false, false], 'unknown' => ['unknown', null, false, false]];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_other_roles_cannot_add_or_remove_activities(string $role): void
    {
        $activity = Activity::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('activities.create'))->assertForbidden();
        $this->post(route('activities.store'), [])->assertForbidden();
        $this->delete(route('activities.destroy', $activity))->assertForbidden();
        $this->assertNotSoftDeleted($activity);
        $this->assertDatabaseCount('activities', 1);
    }

    public static function nonAdminRoles(): array
    {
        return ['emergency' => ['emergency'], 'health' => ['health'], 'finance' => ['finance'],
            'resident' => ['resident'], 'pending' => ['pending'], 'unknown' => ['unknown']];
    }

    #[DataProvider('staffReaders')]
    public function test_authorized_staff_can_read_activities_without_management_controls(string $role): void
    {
        Activity::factory()->create(['title' => 'Community consultation']);
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('activities.index'))->assertOk()->assertSeeText('Community consultation')
            ->assertDontSee('href="'.route('activities.create').'"', false)->assertDontSeeText('Remove activity');
    }

    public static function staffReaders(): array
    {
        return ['emergency' => ['emergency'], 'health' => ['health'], 'finance' => ['finance']];
    }

    #[DataProvider('blockedReaders')]
    public function test_pending_and_unknown_accounts_cannot_read_the_schedule(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('activities.index'))->assertForbidden();
        $this->get(route('home'))->assertDontSee('href="'.route('activities.index').'"', false);
    }

    public static function blockedReaders(): array
    {
        return ['pending' => ['pending'], 'unknown' => ['unknown']];
    }

    public function test_admins_can_add_activities_using_manila_time_and_cannot_forge_attribution_or_removal_fields(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01 23:59:30', 'Asia/Manila'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('activities.create'))->assertOk()->assertSeeText(['Date and time (Manila)', 'Ideal headcount']);

        $this->post(route('activities.store'), $this->activityData() + [
            'ideal_headcount' => 30,
            'created_by' => 99999, 'deleted_by' => 99999, 'deleted_at' => '2020-01-01',
        ])->assertRedirectToRoute('activities.index')->assertSessionHas('success', 'Activity added to the community schedule.');

        $activity = Activity::query()->sole();
        $this->assertSame('2020-03-01 16:00:00', $activity->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame($admin->id, $activity->created_by);
        $this->assertSame(30, $activity->ideal_headcount);
        $this->assertNull($activity->deleted_by);
        $this->assertNull($activity->deleted_at);
        $this->get(route('activities.index'))->assertOk()->assertSeeText(['Community assembly', 'Mar 2, 2020', '12:00 AM', 'Bring your questions.'])
            ->assertSee('action="'.route('deletions.review', 'activities').'"', false);
        $this->get(route('home'))->assertOk()->assertSeeText(['Community assembly', 'Manage activities'])
            ->assertDontSeeText(['Sample activities', 'Community health consultation', 'Sample schedule for the dashboard design']);
    }

    public function test_admins_can_remove_activities_from_all_dashboards_while_retaining_a_removal_record(): void
    {
        $activity = Activity::factory()->create(['title' => 'REMOVED COMMUNITY EVENT']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->delete(route('activities.destroy', $activity), ['password' => 'password', 'confirm_delete' => 1])->assertRedirectToRoute('activities.index')
            ->assertSessionHas('success', 'Activity removed from the community schedule.');

        $this->assertSoftDeleted($activity);
        $this->assertSame($admin->id, Activity::withTrashed()->findOrFail($activity->id)->deleted_by);
        $this->get(route('activities.index'))->assertOk()->assertDontSeeText('REMOVED COMMUNITY EVENT');
        $this->get(route('home'))->assertOk()->assertDontSeeText('REMOVED COMMUNITY EVENT');
        $this->actingAs(User::factory()->resident()->create())->get(route('portal.index'))->assertOk()->assertDontSeeText('REMOVED COMMUNITY EVENT');
        $this->get(route('activities.index', ['period' => 'past']))->assertOk()->assertDontSeeText('REMOVED COMMUNITY EVENT');
    }

    public function test_dashboard_schedules_show_only_the_first_five_upcoming_activities_in_stable_date_order(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01 23:59:30', 'Asia/Manila'));
        Activity::factory()->create(['title' => 'PAST EVENT', 'starts_at' => '2020-03-01 15:58:00']);
        $late = Activity::factory()->create(['title' => 'LATE EVENT', 'starts_at' => '2020-03-02 10:00:00']);
        $first = Activity::factory()->create(['title' => 'Midnight event', 'starts_at' => '2020-03-01 16:00:00']);
        $second = Activity::factory()->create(['starts_at' => '2020-03-02 01:00:00']);
        $third = Activity::factory()->create(['starts_at' => '2020-03-02 01:00:00']);
        $fourth = Activity::factory()->create(['starts_at' => '2020-03-02 02:00:00']);
        $fifth = Activity::factory()->create(['starts_at' => '2020-03-02 03:00:00']);
        $removed = Activity::factory()->create(['title' => 'REMOVED EVENT', 'starts_at' => '2020-03-01 15:59:00']);
        $removed->delete();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $staff = $this->get(route('home'))->assertOk()->assertSeeText('Midnight event')->assertDontSeeText(['PAST EVENT', 'LATE EVENT', 'REMOVED EVENT']);

        $this->assertSame([$first->id, $second->id, $third->id, $fourth->id, $fifth->id], $staff->viewData('upcomingActivities')->pluck('id')->all());
        $resident = $this->actingAs(User::factory()->resident()->create())->get(route('portal.index'))->assertOk()
            ->assertSeeText(['Upcoming activities', 'Midnight event'])->assertDontSeeText(['PAST EVENT', 'LATE EVENT', 'REMOVED EVENT'])
            ->assertDontSee('href="'.route('activities.create').'"', false);
        $this->assertSame([$first->id, $second->id, $third->id, $fourth->id, $fifth->id], $resident->viewData('upcomingActivities')->pluck('id')->all());
        $this->get(route('activities.index'))->assertOk()->assertSeeText($late->title)->assertDontSeeText('Remove activity');
    }

    public function test_empty_schedules_show_an_honest_empty_state_and_admin_add_controls(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('home'))->assertOk()->assertSeeText('No upcoming activities scheduled.')
            ->assertSee('href="'.route('activities.create').'"', false);
        $this->get(route('activities.index'))->assertOk()->assertSeeText('No upcoming activities scheduled.');
        $this->actingAs(User::factory()->resident()->create())->get(route('portal.index'))->assertOk()->assertSeeText('No upcoming activities scheduled.');
    }

    public function test_past_activities_remain_browsable_without_appearing_in_upcoming_schedules(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01 23:59:30', 'Asia/Manila'));
        Activity::factory()->count(16)->create(['starts_at' => '2020-03-01 15:58:00', 'title' => 'Earlier activity']);
        Activity::factory()->create(['starts_at' => '2020-03-01 16:00:00', 'title' => 'Future activity']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $past = $this->get(route('activities.index', ['period' => 'past']))->assertOk()->assertSeeText('Earlier activity')
            ->assertDontSeeText('Future activity')->assertSee('period=past');

        $this->assertSame(16, $past->viewData('activities')->total());
        $this->assertCount(15, $past->viewData('activities'));
        $secondPage = $this->get(route('activities.index', ['period' => 'past', 'page' => 2]))->assertOk();
        $this->assertCount(1, $secondPage->viewData('activities'));
        $this->get(route('activities.index'))->assertOk()->assertSeeText('Future activity')->assertDontSeeText('Earlier activity');
    }

    public function test_the_current_minute_is_accepted_and_visible_in_upcoming_activities(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01 23:59:30', 'Asia/Manila'));
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('activities.store'), array_replace($this->activityData(), ['starts_at' => '2020-03-01T23:59']))->assertRedirectToRoute('activities.index');

        $this->get(route('home'))->assertOk()->assertSeeText('Community assembly');
    }

    #[DataProvider('invalidActivityData')]
    public function test_invalid_activities_are_rejected_without_writing_records(string $field, mixed $value): void
    {
        $this->travelTo(Carbon::parse('2020-03-01 23:59:30', 'Asia/Manila'));
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('activities.store'), array_replace($this->activityData(), [$field => $value]))->assertSessionHasErrors($field);

        $this->assertDatabaseCount('activities', 0);
    }

    public static function invalidActivityData(): array
    {
        return [
            'title missing' => ['title', ''], 'title too long' => ['title', str_repeat('x', 151)],
            'category missing' => ['category', ''], 'invalid category' => ['category', 'invalid'],
            'date missing' => ['starts_at', ''], 'invalid calendar day' => ['starts_at', '2020-02-30T09:00'],
            'wrong date format' => ['starts_at', 'tomorrow'], 'past date' => ['starts_at', '2020-03-01T23:58'],
            'location missing' => ['location', ''], 'location too long' => ['location', str_repeat('x', 256)],
            'description too long' => ['description', str_repeat('x', 3001)], 'description array' => ['description', ['text']],
            'zero headcount' => ['ideal_headcount', 0], 'negative headcount' => ['ideal_headcount', -1],
            'fractional headcount' => ['ideal_headcount', '1.5'], 'oversized headcount' => ['ideal_headcount', '4294967296'],
        ];
    }

    public function test_past_schedule_errors_explain_that_dates_use_manila_time(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01 23:59:30', 'Asia/Manila'));
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('activities.store'), array_replace($this->activityData(), ['starts_at' => '2020-03-01T23:58']))
            ->assertSessionHasErrors(['starts_at' => 'Choose a current or future date and time in Manila.']);
    }

    public function test_activity_details_are_optional_and_invalid_period_filters_are_rejected(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01 23:59:30', 'Asia/Manila'));
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $data = $this->activityData();
        unset($data['description']);

        $this->post(route('activities.store'), $data)->assertRedirectToRoute('activities.index');

        $activity = Activity::query()->sole();
        $this->assertNull($activity->description);
        $this->assertNull($activity->ideal_headcount);
        $this->get(route('activities.index', ['period' => 'invalid']))->assertSessionHasErrors('period');
    }

    public function test_activity_text_is_escaped_in_schedule_and_dashboard_views(): void
    {
        $markup = '<script>alert("activity")</script>';
        Activity::factory()->create(['title' => $markup, 'location' => $markup, 'description' => $markup]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('activities.index'))->assertOk()->assertSee($markup)->assertDontSee($markup, false);
        $this->get(route('home'))->assertOk()->assertSee($markup)->assertDontSee($markup, false);
        $this->actingAs(User::factory()->resident()->create())->get(route('portal.index'))->assertOk()->assertSee($markup)->assertDontSee($markup, false);
    }

    public function test_activity_writes_recheck_the_administrators_current_role(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01 23:59:30', 'Asia/Manila'));
        $admin = User::factory()->create(['role' => 'admin']);
        User::query()->whereKey($admin->id)->update(['role' => 'health']);
        $activity = Activity::factory()->create();
        $this->actingAs($admin);

        $this->post(route('activities.store'), $this->activityData())->assertForbidden();
        $this->delete(route('activities.destroy', $activity), ['password' => 'password', 'confirm_delete' => 1])->assertForbidden();

        $this->assertDatabaseCount('activities', 1);
        $this->assertNotSoftDeleted($activity);
    }

    public function test_missing_or_already_removed_activities_cannot_be_removed_again(): void
    {
        $activity = Activity::factory()->create();
        $activity->delete();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->delete(route('activities.destroy', $activity))->assertNotFound();
        $this->delete(route('activities.destroy', 99999))->assertNotFound();

        $this->assertNull(Activity::withTrashed()->findOrFail($activity->id)->deleted_by);
    }

    private function activityData(): array
    {
        return ['title' => 'Community assembly', 'category' => 'community', 'starts_at' => '2020-03-02T00:00', 'location' => 'Barangay hall', 'description' => 'Bring your questions.'];
    }
}
