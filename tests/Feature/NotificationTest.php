<?php

namespace Tests\Feature;

use App\DeleteRecords;
use App\Messaging;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\EmergencyIncident;
use App\Models\HealthAppointment;
use App\Models\Message;
use App\Models\User;
use App\Notifications\BarangayNotification;
use App\UserNotifications;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function start(User $sender, User $recipient, string $body = 'Private message content'): Conversation
    {
        return app(Messaging::class)->start($sender, $recipient, 'Private subject', $body, (string) Str::uuid());
    }

    /** @return array<string, array{string}> */
    public static function activeRoles(): array
    {
        return ['admin' => ['admin'], 'emergency' => ['emergency'], 'health' => ['health'], 'finance' => ['finance'], 'resident' => ['resident']];
    }

    #[DataProvider('activeRoles')]
    public function test_active_users_have_a_notification_bell_and_a_private_inbox(string $role): void
    {
        $user = $role === 'resident' ? User::factory()->resident()->create() : User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('data-notifications')->assertSeeText('Notifications');
        $this->getJson(route('notifications.feed'))->assertOk()->assertExactJson(['unread' => 0, 'items' => []])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_guests_pending_unknown_and_unlinked_accounts_cannot_access_notifications(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        foreach (['pending', 'unknown', 'resident'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'resident_id' => null]));
            $this->getJson(route('notifications.feed'))->assertForbidden();
            $this->postJson(route('notifications.read-all'))->assertForbidden();
        }
    }

    /** @return array<string, array{string, string, bool}> */
    public static function announcementAudiences(): array
    {
        $cases = [];
        foreach (['staff', 'residents', 'both'] as $audience) {
            foreach (['admin', 'health', 'emergency', 'finance', 'resident', 'pending', 'unlinked'] as $role) {
                $eligible = in_array($role, ['health', 'emergency', 'finance', 'resident'], true)
                    && ($audience === 'both' || ($audience === 'residents' ? $role === 'resident' : $role !== 'resident'));
                $cases[$audience.' for '.$role] = [$audience, $role, $eligible];
            }
        }

        return $cases;
    }

    #[DataProvider('announcementAudiences')]
    public function test_published_announcements_notify_only_the_requested_audience(string $audience, string $role, bool $eligible): void
    {
        $recipient = $role === 'resident' ? User::factory()->resident()->create()
            : User::factory()->create(['role' => $role === 'unlinked' ? 'resident' : $role]);
        $announcement = Announcement::factory()->create(['audience' => $audience]);

        $this->assertSame($eligible ? 1 : 0, $recipient->notifications()->count());
        $this->assertSame(1, $announcement->fresh()->notification_version);
    }

    public function test_drafts_do_not_notify_and_publication_is_atomic_and_deduplicated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = User::factory()->resident()->create();
        $announcement = Announcement::factory()->draft()->create(['author_id' => $admin->id]);
        $this->assertSame(0, $resident->notifications()->count());

        $this->actingAs($admin)->put(route('announcements.update', $announcement), [
            'title' => 'Community update', 'body' => 'A published notice', 'department' => 'general',
            'audience' => 'residents', 'publish' => '1', 'version' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $notification = $resident->notifications()->sole();
        app(UserNotifications::class)->announcement($announcement->fresh());
        $this->assertSame(1, $resident->notifications()->count());
        $this->actingAs($resident)->post(route('notifications.open', $notification->id))->assertRedirect(route('announcements.show', $announcement));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_future_announcements_become_notifications_without_a_queue_and_scheduler_does_not_duplicate_them(): void
    {
        $this->freezeTime();
        $resident = User::factory()->resident()->create();
        $staff = User::factory()->create(['role' => 'health']);
        $announcement = Announcement::factory()->create(['published_at' => now()->addHour()]);
        $this->assertDatabaseCount('notifications', 0);
        $this->travel(2)->hours();

        $this->actingAs($resident)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 1);
        $this->artisan('notifications:send-due')->assertSuccessful();
        $this->artisan('notifications:send-due')->assertSuccessful();

        $this->assertSame(1, $resident->notifications()->count());
        $this->assertSame(1, $staff->notifications()->count());
        $this->assertSame(1, $announcement->fresh()->notification_version);
    }

    public function test_announcement_notifications_disappear_when_the_audience_changes_or_it_is_unpublished(): void
    {
        $resident = User::factory()->resident()->create();
        $announcement = Announcement::factory()->create(['audience' => 'residents']);
        $notification = $resident->notifications()->sole();
        $announcement->forceFill(['audience' => 'staff', 'version' => 2])->save();

        $this->actingAs($resident)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 0)->assertJsonCount(0, 'items');
        $this->post(route('notifications.open', $notification->id))->assertRedirect(route('notifications.index'))->assertSessionHas('status', 'This item is no longer available.');
    }

    public function test_announcements_do_not_notify_their_author(): void
    {
        $author = User::factory()->create(['role' => 'health']);
        Announcement::factory()->create(['author_id' => $author->id, 'department' => 'health', 'audience' => 'staff']);

        $this->assertSame(0, $author->notifications()->count());
    }

    public function test_emergency_public_replies_notify_only_the_reporting_resident_and_internal_notes_do_not(): void
    {
        $resident = User::factory()->resident()->create();
        $other = User::factory()->resident()->create();
        $staff = User::factory()->create(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create(['reporter_user_id' => $resident->id]);
        $this->actingAs($staff)->post(route('emergency.updates.store', $incident), [
            'status' => 'open', 'expected_status' => 'open', 'notes' => 'PRIVATE INTERNAL RESPONSE NOTES', 'resident_message' => '',
        ])->assertRedirect();
        $this->assertSame(0, $resident->notifications()->count());

        $this->post(route('emergency.updates.store', $incident), [
            'status' => 'responding', 'expected_status' => 'open', 'notes' => 'PRIVATE INTERNAL RESPONSE NOTES', 'resident_message' => 'The team is on its way.',
        ])->assertRedirect();
        $notification = $resident->notifications()->sole();
        $this->assertSame(0, $other->notifications()->count());
        $this->actingAs($resident)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('items.0.title', 'Emergency report reply')->assertDontSee('PRIVATE INTERNAL RESPONSE NOTES')->assertDontSee('The team is on its way.');
        $this->post(route('notifications.open', $notification->id))->assertRedirect(route('portal.emergencies.show', $incident));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_opening_emergency_report_acknowledges_its_reply_notifications(): void
    {
        $resident = User::factory()->resident()->create();
        $staff = User::factory()->create(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create(['reporter_user_id' => $resident->id]);
        $incident->updates()->create(['event_type' => 'response', 'status' => 'open', 'notes' => 'Internal', 'resident_message' => 'Public reply', 'user_id' => $staff->id]);

        $this->actingAs($resident)->get(route('portal.emergencies.show', $incident))->assertOk();
        $this->assertSame(0, $resident->unreadNotifications()->count());
    }

    public function test_health_center_replies_notify_the_patient_without_copying_private_details(): void
    {
        $resident = User::factory()->resident()->create();
        $staff = User::factory()->create(['role' => 'health']);
        $appointment = HealthAppointment::factory()->create(['user_id' => $resident->id, 'resident_id' => $resident->resident_id]);

        $this->actingAs($staff)->put(route('appointments.update', $appointment), [
            'version' => 1, 'status' => 'confirmed', 'scheduled_at' => now('Asia/Manila')->addDay()->format('Y-m-d\TH:i'),
            'resident_message' => 'SENSITIVE HEALTH REPLY',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $notification = $resident->notifications()->sole();
        $this->assertSame('health_reply', $notification->kind);
        $this->assertStringNotContainsString('SENSITIVE HEALTH REPLY', json_encode($notification->data));
        $this->actingAs($resident)->get(route('portal.appointments.show', $appointment))->assertOk();
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_resident_cancellations_do_not_send_a_reply_notification_to_themselves(): void
    {
        $resident = User::factory()->resident()->create();
        $appointment = HealthAppointment::factory()->create(['user_id' => $resident->id, 'resident_id' => $resident->resident_id]);

        $this->actingAs($resident)->put(route('portal.appointments.update', $appointment), ['version' => 1])->assertRedirect();
        $this->assertSame(0, $resident->notifications()->count());
    }

    public function test_incoming_messages_notify_recipients_and_never_the_sender_or_other_admins(): void
    {
        $sender = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $outsider = User::factory()->create(['role' => 'admin']);
        $thread = $this->start($sender, $recipient, 'SECRET MESSAGE BODY');

        $this->assertSame(0, $sender->notifications()->count());
        $this->assertSame(0, $outsider->notifications()->count());
        $this->actingAs($recipient)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.0.title', 'New message')->assertDontSee('SECRET MESSAGE BODY')->assertDontSee('Private subject');
        $this->get(route('messages.show', $thread))->assertOk();
        $this->assertSame(0, $recipient->unreadNotifications()->count());
    }

    public function test_admins_receive_staff_message_notifications_and_private_broadcasts_notify_their_recipients(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'health']);
        $resident = User::factory()->resident()->create();
        $this->start($staff, $admin);
        $broadcast = app(Messaging::class)->broadcast($admin, 'Broadcast', 'Private broadcast text', 'residents', (string) Str::uuid());

        $this->assertSame(1, $admin->notifications()->where('kind', 'message')->count());
        $this->assertSame(1, $resident->notifications()->where('kind', 'broadcast')->count());
        $this->assertSame(0, $staff->notifications()->count());
        $this->actingAs($resident)->get(route('messages.broadcasts.show', $broadcast))->assertOk();
        $this->assertSame(0, $resident->unreadNotifications()->count());
    }

    public function test_message_requests_notify_the_chosen_staff_and_admins_and_resolution_clears_the_request_alerts(): void
    {
        $resident = User::factory()->resident()->create();
        $recipient = User::factory()->create(['role' => 'finance']);
        $colleague = User::factory()->create(['role' => 'finance']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($resident)->post(route('messages.store'), ['recipient_id' => $recipient->id, 'subject' => 'Account question', 'request_reason' => 'Can you help with a barangay service?'])->assertRedirect();
        $thread = Conversation::query()->sole();
        $this->assertSame(1, $recipient->notifications()->where('kind', 'message_request')->count());
        $this->assertSame(1, $admin->notifications()->where('kind', 'message_request')->count());
        $this->assertSame(0, $colleague->notifications()->count());
        $this->assertSame(0, $resident->notifications()->count());

        $this->actingAs($recipient)->put(route('messages.requests.update', $thread), ['decision' => 'approved', 'version' => 1])->assertRedirect();
        $this->assertSame(0, $admin->unreadNotifications()->count());
        $this->assertSame(0, $recipient->unreadNotifications()->count());
        $this->get(route('notifications.index'))->assertOk()->assertSeeText('A resident is requesting permission to message you.');
        $this->actingAs($resident)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 1);
    }

    public function test_looking_at_a_request_marks_only_the_viewers_request_notification_as_read(): void
    {
        $resident = User::factory()->resident()->create();
        $recipient = User::factory()->create(['role' => 'health']);
        $admin = User::factory()->create(['role' => 'admin']);
        $thread = app(Messaging::class)->start($resident, $recipient, 'Question', 'Please approve my message request.', null);

        $this->actingAs($recipient)->get(route('messages.requests.show', $thread))->assertOk();

        $this->assertSame(0, $recipient->unreadNotifications()->count());
        $this->assertSame(1, $admin->unreadNotifications()->count());
    }

    public function test_activity_reminders_are_resident_only_and_deduplicated_at_twenty_four_and_one_hour(): void
    {
        $this->travelTo(Carbon::parse('2026-11-16 00:00:00', 'UTC'));
        $resident = User::factory()->resident()->create();
        User::factory()->create(['role' => 'health']);
        User::factory()->create(['role' => 'admin']);
        $activity = Activity::factory()->create(['starts_at' => now()->addHours(25), 'title' => 'Community meeting']);
        $this->artisan('notifications:send-due')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
        $this->travel(1)->hours();
        $this->artisan('notifications:send-due')->assertSuccessful();
        $this->artisan('notifications:send-due')->assertSuccessful();
        $this->assertSame(1, $resident->notifications()->count());
        $this->travel(23)->hours();
        $this->artisan('notifications:send-due')->assertSuccessful();
        $this->artisan('notifications:send-due')->assertSuccessful();
        $this->assertSame(2, $resident->notifications()->count());
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame('Community meeting starts Nov 17, 2026 at 9:00 AM.', $resident->notifications()->first()->data['message']);

        $this->actingAs($resident)->get(route('activities.show', $activity))->assertOk()->assertSeeText('Community meeting');
        $this->assertSame(0, $resident->unreadNotifications()->count());
    }

    public function test_earlier_activity_reminders_display_without_the_timezone_label(): void
    {
        $resident = User::factory()->resident()->create();
        Activity::factory()->create(['starts_at' => now()->addHours(3)]);
        app(UserNotifications::class)->activityReminders($resident);
        $notification = $resident->notifications()->sole();
        $notification->data = array_replace($notification->data, ['message' => 'Community meeting starts at 9:00 AM (Manila).']);
        $notification->save();
        $this->actingAs($resident);

        $this->getJson(route('notifications.feed'))->assertOk()
            ->assertJsonPath('items.0.message', 'Community meeting starts at 9:00 AM.');
        $this->get(route('notifications.index'))->assertOk()
            ->assertSeeText('Community meeting starts at 9:00 AM.')->assertDontSeeText('(Manila)');
    }

    public function test_reminders_work_on_visit_even_when_no_scheduler_is_running(): void
    {
        $this->freezeTime();
        $resident = User::factory()->resident()->create();
        Activity::factory()->create(['starts_at' => now()->addMinutes(30)]);
        Activity::factory()->create(['starts_at' => now()->subHour()]);
        Activity::factory()->create(['starts_at' => now()->addDays(3)]);

        $this->actingAs($resident)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.0.title', 'Activity coming soon');
        $this->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 1);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_deleted_activities_and_announcements_are_not_exposed_by_old_notifications(): void
    {
        $resident = User::factory()->resident()->create();
        $activity = Activity::factory()->create(['starts_at' => now()->addHours(3)]);
        $announcement = Announcement::factory()->create(['audience' => 'residents']);
        app(UserNotifications::class)->activityReminders($resident);
        $activity->delete();
        $announcement->delete();

        $this->actingAs($resident)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 0)->assertJsonCount(0, 'items');
    }

    public function test_users_cannot_open_or_mark_someone_elses_notifications(): void
    {
        $sender = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $outsider = User::factory()->create(['role' => 'admin']);
        $this->start($sender, $recipient);
        $notification = $recipient->notifications()->sole();

        $this->actingAs($outsider)->post(route('notifications.open', $notification->id))->assertNotFound();
        $this->postJson(route('notifications.read', $notification->id))->assertNotFound();
        $this->postJson(route('notifications.read-all'))->assertOk();
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_mark_all_and_individual_read_actions_are_scoped_and_persistent(): void
    {
        $sender = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $other = User::factory()->create(['role' => 'emergency']);
        $thread = $this->start($sender, $recipient);
        app(Messaging::class)->send($sender, $thread, 'Another message', (string) Str::uuid());
        $this->start($sender, $other);
        $notification = $recipient->notifications()->first();

        $this->actingAs($recipient)->postJson(route('notifications.read', $notification->id))->assertOk();
        $this->getJson(route('notifications.feed'))->assertJsonPath('unread', 1);
        $this->postJson(route('notifications.read-all'))->assertOk();
        $this->getJson(route('notifications.feed'))->assertJsonPath('unread', 0);
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_opening_a_message_snapshot_does_not_clear_later_unrendered_notifications(): void
    {
        $sender = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $thread = $this->start($sender, $recipient);
        $first = $thread->last_message_id;
        app(Messaging::class)->send($sender, $thread, 'Newer incoming message', (string) Str::uuid());

        $this->actingAs($recipient)->postJson(route('messages.read', $thread), ['message_id' => $first])->assertOk();

        $this->assertSame(1, $recipient->unreadNotifications()->count());
    }

    public function test_rolled_back_messages_leave_no_notification_and_replays_do_not_duplicate_alerts(): void
    {
        $sender = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        DB::beginTransaction();
        $this->start($sender, $recipient);
        DB::rollBack();
        $this->assertDatabaseCount('notifications', 0);

        $token = (string) Str::uuid();
        $thread = app(Messaging::class)->start($sender, $recipient, 'Subject', 'Body', $token);
        app(Messaging::class)->send($sender, $thread, 'Body', $token);
        $this->assertSame(1, $recipient->notifications()->count());
    }

    public function test_role_changes_are_rechecked_before_returning_sensitive_notification_types(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        Announcement::factory()->create(['audience' => 'staff']);
        $this->assertSame(1, $staff->notifications()->count());
        $staff->forceFill(['role' => 'admin'])->save();

        $this->actingAs($staff)->getJson(route('notifications.feed'))->assertOk()->assertJsonCount(0, 'items');
        User::query()->whereKey($staff->id)->update(['role' => 'pending']);
        $this->getJson(route('notifications.feed'))->assertForbidden();
    }

    public function test_activity_text_is_escaped_in_notification_history(): void
    {
        $resident = User::factory()->resident()->create();
        $hostile = '<script>alert("activity")</script>';
        Activity::factory()->create(['title' => $hostile, 'starts_at' => now()->addHour()]);

        $this->actingAs($resident)->get(route('notifications.index'))->assertOk()->assertSee($hostile)->assertDontSee($hostile, false);
    }

    public function test_feed_is_bounded_and_inbox_filtering_keeps_read_history(): void
    {
        $sender = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $thread = $this->start($sender, $recipient);
        foreach (range(1, 11) as $index) {
            app(Messaging::class)->send($sender, $thread, 'Message '.$index, (string) Str::uuid());
        }

        $this->actingAs($recipient)->getJson(route('notifications.feed'))->assertOk()->assertJsonCount(8, 'items')->assertJsonPath('unread', 12);
        $this->postJson(route('notifications.read-all'))->assertOk();
        $this->get(route('notifications.index', ['filter' => 'unread']))->assertOk()->assertSeeText('You are all caught up.');
        $this->get(route('notifications.index'))->assertOk()->assertSeeText('You received a private message.');
    }

    public function test_broadcast_notifications_are_delivered_in_chunks(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->count(501)->create(['role' => 'health']);
        app(Messaging::class)->broadcast($admin, 'Large broadcast', 'Staff information', 'staff', (string) Str::uuid());

        $this->assertDatabaseCount('notifications', 501);
    }

    public function test_native_notification_delivery_is_deduplicated_and_preserves_read_receipts(): void
    {
        $sender = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $thread = $this->start($sender, $recipient);
        $message = Message::query()->sole();
        $notification = $recipient->notifications()->sole();
        $notification->markAsRead();

        $recipient->notify(new BarangayNotification('message', $message->id, 'message:'.$message->id));

        $this->assertSame(1, $recipient->notifications()->count());
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_accounts_with_only_general_notifications_can_be_deleted_without_orphaned_notifications(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'health']);
        Announcement::factory()->create(['author_id' => $admin->id, 'audience' => 'staff']);
        $this->assertSame(1, $staff->notifications()->count());
        $deletion = app(DeleteRecords::class);

        $deletion->delete('users', [$staff->id], $admin, 'password', [$staff->id => $deletion->fingerprint($staff->fresh())]);

        $this->assertModelMissing($staff);
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $staff->id]);
    }
}
