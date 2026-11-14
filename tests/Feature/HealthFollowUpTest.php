<?php

namespace Tests\Feature;

use App\Models\HealthRecord;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HealthFollowUpTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_follow_up_updates_require_login(): void
    {
        $this->put(route('health.follow-up.update', 1))->assertRedirectToRoute('login');
    }

    #[DataProvider('restrictedRoles')]
    public function test_other_roles_cannot_change_follow_ups(string $role): void
    {
        $staff = User::factory()->make(['role' => $role]);
        $record = HealthRecord::factory()->withFollowUp('2020-02-01')->create();

        $this->actingAs($staff)->put(route('health.follow-up.update', $record), [
            'follow_up_status' => 'completed', 'follow_up_notes' => 'Follow-up conducted.', 'expected_version' => 1,
        ])->assertForbidden();

        $this->assertSame('pending', $record->fresh()->follow_up_status);
        $this->assertDatabaseCount('health_record_updates', 0);
    }

    public static function restrictedRoles(): array
    {
        return ['emergency' => ['emergency'], 'finance' => ['finance'], 'pending' => ['pending'], 'unknown' => ['unknown']];
    }

    #[DataProvider('authorizedRoles')]
    public function test_authorized_staff_can_complete_follow_ups_and_encrypt_the_history(string $role): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 08:00:00', 'UTC'));
        $staff = User::factory()->create(['role' => $role]);
        $record = HealthRecord::factory()->withFollowUp('2020-02-01')->create();

        $this->actingAs($staff)->put(route('health.follow-up.update', $record), [
            'follow_up_status' => 'completed', 'follow_up_notes' => 'Follow-up conducted.',
            'expected_version' => 1, 'user_id' => 99999, 'visit_notes' => 'Tampered visit notes.',
        ])->assertRedirectToRoute('health.show', $record)
            ->assertSessionHas('success', 'Follow-up updated successfully.');

        $entry = $record->fresh();
        $this->assertSame('completed', $entry->follow_up_status);
        $this->assertSame('2026-11-13 08:00:00', $entry->follow_up_completed_at->format('Y-m-d H:i:s'));
        $this->assertSame(2, $entry->version);
        $this->assertSame($staff->id, $entry->updated_by);
        $this->assertSame('Recorded visit notes.', $entry->visit_notes);
        $revision = $record->updates()->sole();
        $this->assertSame($staff->id, $revision->user_id);
        $this->assertSame('Follow-up conducted.', $revision->notes);
        $this->assertStringNotContainsString('Follow-up conducted.', $revision->getRawOriginal('notes'));
        $this->assertSame('completed', $revision->snapshot['follow_up_status']);
        $this->assertArrayNotHasKey('notes', $revision->toArray());
    }

    public static function authorizedRoles(): array
    {
        return ['admin' => ['admin'], 'health' => ['health']];
    }

    #[DataProvider('invalidUpdates')]
    public function test_invalid_updates_leave_the_record_unchanged(string $field, mixed $value): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->withFollowUp('2020-02-01')->create();

        $this->actingAs($staff)->put(route('health.follow-up.update', $record), [
            'follow_up_status' => 'completed', 'follow_up_notes' => 'Follow-up conducted.',
            'expected_version' => 1, $field => $value,
        ])->assertSessionHasErrors($field);

        $this->assertSame('pending', $record->fresh()->follow_up_status);
        $this->assertSame(1, $record->fresh()->version);
        $this->assertDatabaseCount('health_record_updates', 0);
    }

    public static function invalidUpdates(): array
    {
        return [
            'status required' => ['follow_up_status', ''],
            'unknown status' => ['follow_up_status', 'invalid'],
            'not scheduled is not a response status' => ['follow_up_status', 'none'],
            'notes required' => ['follow_up_notes', ''],
            'notes length' => ['follow_up_notes', str_repeat('a', 3001)],
            'version required' => ['expected_version', ''],
            'invalid version' => ['expected_version', 'invalid'],
            'zero version' => ['expected_version', 0],
        ];
    }

    public function test_failed_validation_does_not_flash_private_follow_up_notes(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->withFollowUp('2020-02-01')->create();

        $this->actingAs($staff)->put(route('health.follow-up.update', $record), [
            'follow_up_status' => 'invalid', 'follow_up_notes' => 'Private follow-up notes.',
            'expected_version' => 1,
        ])->assertSessionHasErrors('follow_up_status')
            ->assertSessionMissing('_old_input.follow_up_notes');
    }

    public function test_follow_up_updates_require_a_scheduled_date(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->create();

        $this->actingAs($staff)->put(route('health.follow-up.update', $record), [
            'follow_up_status' => 'completed', 'follow_up_notes' => 'Follow-up conducted.', 'expected_version' => 1,
        ])->assertSessionHasErrors(['follow_up_status' => 'Schedule a follow-up date by editing the visit first.']);

        $this->assertSame('none', $record->fresh()->follow_up_status);
        $this->assertDatabaseCount('health_record_updates', 0);
    }

    public function test_stale_follow_up_updates_cannot_replace_a_newer_revision(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->withFollowUp('2020-02-01')->create(['version' => 2]);

        $this->actingAs($staff)->put(route('health.follow-up.update', $record), [
            'follow_up_status' => 'completed', 'follow_up_notes' => 'Old form.', 'expected_version' => 1,
        ])->assertSessionHasErrors(['expected_version' => 'This health record changed. Review the latest version before saving.']);

        $this->assertSame('pending', $record->fresh()->follow_up_status);
        $this->assertDatabaseCount('health_record_updates', 0);
    }

    public function test_repeated_completion_notes_preserve_the_original_completion_time(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 09:00:00', 'UTC'));
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->create([
            'follow_up_on' => '2020-02-01', 'follow_up_status' => 'completed',
            'follow_up_completed_at' => '2026-11-13 08:00:00',
        ]);

        $this->actingAs($staff)->put(route('health.follow-up.update', $record), [
            'follow_up_status' => 'completed', 'follow_up_notes' => 'Additional follow-up notes.', 'expected_version' => 1,
        ])->assertRedirectToRoute('health.show', $record);

        $this->assertSame('2026-11-13 08:00:00', $record->fresh()->follow_up_completed_at->format('Y-m-d H:i:s'));
    }

    #[DataProvider('reopenedStatuses')]
    public function test_completed_follow_ups_can_be_reopened_or_cancelled_without_losing_history(string $status): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->create([
            'follow_up_on' => '2020-02-01', 'follow_up_status' => 'completed',
            'follow_up_completed_at' => '2020-02-01 00:00:00',
        ]);
        $record->logUpdate($staff, 'follow_up', 'Original completion note.');

        $this->actingAs($staff)->put(route('health.follow-up.update', $record), [
            'follow_up_status' => $status, 'follow_up_notes' => 'New follow-up update.', 'expected_version' => 1,
        ])->assertRedirectToRoute('health.show', $record);

        $this->assertSame($status, $record->fresh()->follow_up_status);
        $this->assertNull($record->fresh()->follow_up_completed_at);
        $this->assertSame(2, $record->updates()->count());
        $this->assertSame('Original completion note.', $record->updates()->oldest('id')->first()->notes);
    }

    public static function reopenedStatuses(): array
    {
        return ['reopen' => ['pending'], 'cancel' => ['cancelled']];
    }

    #[DataProvider('dueFilters')]
    public function test_due_filters_use_manila_dates_and_exclude_completed_records(string $filter, string $expected): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 16:30:00', 'UTC'));
        $staff = User::factory()->make(['role' => 'health']);
        $overdue = Resident::factory()->create(['first_name' => 'Overdue', 'last_name' => 'Resident']);
        $today = Resident::factory()->create(['first_name' => 'Today', 'last_name' => 'Resident']);
        HealthRecord::factory()->for($overdue)->withFollowUp('2026-11-13')->create(['visited_on' => '2020-01-01']);
        HealthRecord::factory()->for($today)->withFollowUp('2026-11-14')->create(['visited_on' => '2020-01-01']);
        HealthRecord::factory()->withFollowUp('2026-11-15')->create(['visited_on' => '2020-01-01']);
        HealthRecord::factory()->create([
            'visited_on' => '2020-01-01', 'follow_up_on' => '2026-11-13', 'follow_up_status' => 'completed',
        ]);

        $this->actingAs($staff)->get(route('health.index', ['follow_up' => $filter]))
            ->assertOk()->assertSeeText('1 visit listed')->assertSeeText($expected)
            ->assertViewHas('pendingCount', 3)->assertViewHas('overdueCount', 1);
    }

    public static function dueFilters(): array
    {
        return ['overdue' => ['overdue', 'Overdue Resident'], 'due today' => ['due_today', 'Today Resident']];
    }

    public function test_search_and_follow_up_filters_are_preserved_in_pagination(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        $resident = Resident::factory()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        HealthRecord::factory()->count(11)->for($resident)->withFollowUp('2020-02-01')->create();

        $this->actingAs($staff)->get(route('health.index', ['q' => 'Maria', 'follow_up' => 'pending']))
            ->assertOk()->assertSeeText('11 visits listed')
            ->assertSee('q=Maria&amp;follow_up=pending&amp;page=2', false)
            ->assertViewHas('records', fn ($records): bool => $records->count() === 10);
    }

    public function test_follow_up_notes_are_escaped_in_history(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $record = HealthRecord::factory()->withFollowUp('2020-02-01')->create();
        $notes = '<script>alert(1)</script>';
        $record->logUpdate($staff, 'follow_up', $notes);

        $this->actingAs($staff)->get(route('health.show', $record))
            ->assertOk()->assertSee($notes)->assertDontSee($notes, false);
    }
}
