<?php

namespace Tests\Feature;

use App\DeleteRecords;
use App\Messaging;
use App\Models\Conversation;
use App\Models\EmergencyIncident;
use App\Models\HealthAppointment;
use App\Models\HealthRecord;
use App\Models\Message;
use App\Models\MessageBroadcast;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function requestConversation(User $resident, User $recipient): Conversation
    {
        return app(Messaging::class)->start($resident, $recipient, 'Service question', 'I need help with a barangay service.', null);
    }

    private function approvedConversation(User $resident, User $recipient): Conversation
    {
        $thread = $this->requestConversation($resident, $recipient);

        return app(Messaging::class)->review($recipient, $thread, 'approved', $thread->version, null);
    }

    /** @return array<string, array{string}> */
    public static function activeRoles(): array
    {
        return array_combine(['admin', 'emergency', 'health', 'finance', 'resident'], array_map(fn (string $role): array => [$role], ['admin', 'emergency', 'health', 'finance', 'resident']));
    }

    #[DataProvider('activeRoles')]
    public function test_active_roles_have_an_inbox_and_sidebar_link(string $role): void
    {
        $user = $role === 'resident' ? User::factory()->resident()->create() : User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get(route('messages.index'))->assertOk()->assertSeeText('Messages')->assertSee(route('messages.create'));
        $this->getJson(route('messages.unread'))->assertExactJson(['conversations' => 0, 'broadcasts' => 0, 'requests' => 0, 'total' => 0]);
    }

    public function test_guests_and_unverified_or_pending_accounts_cannot_access_messages(): void
    {
        $this->get(route('messages.index'))->assertRedirect(route('login'));

        foreach (['pending', 'unknown', 'resident'] as $role) {
            $user = User::factory()->create(['role' => $role, 'resident_id' => null]);
            $this->actingAs($user)->get(route('messages.index'))->assertForbidden();
            $this->getJson(route('messages.unread'))->assertForbidden();
            $this->post(route('messages.store'), [])->assertForbidden();
        }
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_resident_request_stores_no_chat_and_locks_sending_until_chosen_recipient_approves(): void
    {
        $resident = User::factory()->resident()->create();
        $health = User::factory()->create(['role' => 'health']);

        $this->actingAs($resident)->post(route('messages.store'), [
            'recipient_id' => $health->id, 'subject' => 'Clinic question', 'request_reason' => 'I would like to ask about clinic services.',
            'body' => 'This must not become a chat message.', 'status' => 'approved',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $thread = Conversation::query()->sole();
        $this->assertSame('pending', $thread->status);
        $this->assertDatabaseCount('messages', 0);
        $this->post(route('messages.send', $thread), ['body' => 'Premature message', 'client_token' => (string) Str::uuid()])->assertForbidden();

        $this->actingAs($health)->get(route('messages.requests.index'))->assertOk()->assertSeeText('Clinic question');
        $this->put(route('messages.requests.update', $thread), ['decision' => 'approved', 'version' => 1, 'review_note' => 'You may contact us.'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('approved', $thread->fresh()->status);
        $this->assertDatabaseCount('messages', 1);

        $this->actingAs($resident)->post(route('messages.send', $thread), ['body' => 'Thank you for approving.', 'client_token' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect(route('messages.show', $thread));
        $this->assertDatabaseCount('messages', 2);
        $this->assertSame('Thank you for approving.', Message::query()->latest('id')->first()->body);
    }

    public function test_only_recipient_or_admin_may_review_and_admin_cannot_read_other_peoples_chats(): void
    {
        $resident = User::factory()->resident()->create();
        $recipient = User::factory()->create(['role' => 'health']);
        $otherStaff = User::factory()->create(['role' => 'health']);
        $admin = User::factory()->create(['role' => 'admin']);
        $thread = $this->requestConversation($resident, $recipient);

        $this->actingAs($otherStaff)->get(route('messages.requests.show', $thread))->assertNotFound();
        $this->put(route('messages.requests.update', $thread), ['decision' => 'approved', 'version' => 1])->assertNotFound();
        $this->actingAs($resident)->put(route('messages.requests.update', $thread), ['decision' => 'approved', 'version' => 1])->assertNotFound();

        $this->actingAs($admin)->get(route('messages.requests.show', $thread))->assertOk()->assertSeeText('I need help with a barangay service.')->assertDontSee(route('messages.show', $thread));
        $this->put(route('messages.requests.update', $thread), ['decision' => 'approved', 'version' => 1])->assertRedirect();
        app(Messaging::class)->send($resident, $thread->fresh(), 'Private conversation content.', (string) Str::uuid());

        $this->get(route('messages.show', $thread))->assertNotFound();
        $this->getJson(route('messages.feed', $thread).'?after=0')->assertNotFound();
        $this->post(route('messages.send', $thread), ['body' => 'Intrusion', 'client_token' => (string) Str::uuid()])->assertNotFound();
        $this->postJson(route('messages.read', $thread), ['message_id' => 1])->assertNotFound();
        $this->get(route('messages.requests.show', $thread))->assertOk()->assertDontSeeText('Private conversation content.');
    }

    public function test_approval_is_per_account_and_finance_can_reply_only_after_approval(): void
    {
        $resident = User::factory()->resident()->create();
        $finance = User::factory()->create(['role' => 'finance']);
        $colleague = User::factory()->create(['role' => 'finance']);
        $this->actingAs($finance)->get(route('messages.create', ['recipient' => $resident->id]))->assertNotFound();
        $this->post(route('messages.store'), ['recipient_id' => $resident->id, 'subject' => 'Question', 'body' => 'Unsolicited message', 'client_token' => (string) Str::uuid()])->assertForbidden();

        $thread = $this->approvedConversation($resident, $finance);

        $this->actingAs($finance)->get(route('messages.create', ['recipient' => $resident->id]))->assertOk();
        $this->post(route('messages.send', $thread), ['body' => 'Here is the budget update.', 'client_token' => (string) Str::uuid()])->assertRedirect();
        $this->actingAs($colleague)->get(route('messages.create', ['recipient' => $resident->id]))->assertNotFound();
        $this->get(route('messages.show', $thread))->assertNotFound();
    }

    /** @return array<string, array{string, string, bool}> */
    public static function contacts(): array
    {
        $cases = [];
        foreach (['admin', 'emergency', 'health', 'finance', 'resident'] as $actor) {
            foreach (['admin', 'emergency', 'health', 'finance', 'resident', 'pending'] as $recipient) {
                $allowed = $recipient !== 'pending' && ! ($actor === 'resident' && $recipient === 'resident')
                    && ($recipient !== 'resident' || $actor === 'admin');
                $cases[$actor.' to '.$recipient] = [$actor, $recipient, $allowed];
            }
        }

        return $cases;
    }

    #[DataProvider('contacts')]
    public function test_contact_permissions_for_each_role(string $role, string $recipientRole, bool $allowed): void
    {
        $actor = $role === 'resident' ? User::factory()->resident()->create() : User::factory()->create(['role' => $role]);
        $recipient = $recipientRole === 'resident' ? User::factory()->resident()->create() : User::factory()->create(['role' => $recipientRole]);

        $this->assertSame($allowed, app(Messaging::class)->canContact($actor, $recipient));
        $this->assertFalse(app(Messaging::class)->canContact($actor, $actor));
    }

    public function test_emergency_contacts_only_reporters_and_health_contacts_linked_patients(): void
    {
        $reporter = User::factory()->resident()->create();
        $housemate = User::factory()->resident()->create();
        $patient = User::factory()->resident()->create();
        $appointmentUser = User::factory()->resident()->create();
        $emergency = User::factory()->create(['role' => 'emergency']);
        $health = User::factory()->create(['role' => 'health']);
        EmergencyIncident::factory()->create(['reporter_user_id' => $reporter->id, 'household_id' => $housemate->resident->household_id]);
        HealthRecord::factory()->create(['resident_id' => $patient->resident_id]);
        HealthAppointment::factory()->create(['resident_id' => $appointmentUser->resident_id, 'user_id' => $appointmentUser->id]);
        $messaging = app(Messaging::class);

        $this->assertTrue($messaging->canContact($emergency, $reporter));
        $this->assertFalse($messaging->canContact($emergency, $housemate));
        $this->assertFalse($messaging->canContact($emergency, $patient));
        $this->assertTrue($messaging->canContact($health, $patient));
        $this->assertTrue($messaging->canContact($health, $appointmentUser));
        $this->assertFalse($messaging->canContact($health, $reporter));
    }

    public function test_staff_initiated_resident_conversation_allows_the_resident_to_reply(): void
    {
        $reporter = User::factory()->resident()->create();
        $emergency = User::factory()->create(['role' => 'emergency']);
        $incident = EmergencyIncident::factory()->create(['reporter_user_id' => $reporter->id]);

        $this->actingAs($emergency)->get(route('emergency.show', $incident))->assertOk()->assertSee(route('messages.create', ['recipient' => $reporter->id, 'subject' => 'Emergency report '.$incident->reference]));
        $this->post(route('messages.store'), ['recipient_id' => $reporter->id, 'subject' => 'Your report', 'body' => 'Are you at a safe location?', 'client_token' => (string) Str::uuid()])->assertRedirect();
        $thread = Conversation::query()->sole();
        $this->assertSame('approved', $thread->status);
        $this->assertSame($reporter->id, $thread->resident_user_id);

        $this->actingAs($reporter)->post(route('messages.send', $thread), ['body' => 'Yes, I am safe.', 'client_token' => (string) Str::uuid()])->assertRedirect();
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_declined_requests_have_a_cooldown_and_can_be_requested_again_after_a_day(): void
    {
        $resident = User::factory()->resident()->create();
        $recipient = User::factory()->create(['role' => 'health']);
        $thread = $this->requestConversation($resident, $recipient);
        app(Messaging::class)->review($recipient, $thread, 'declined', 1, 'Please provide more details.');

        $this->actingAs($resident)->post(route('messages.store'), ['recipient_id' => $recipient->id, 'subject' => 'Another request', 'request_reason' => 'I have additional details.'])->assertSessionHasErrors('request_reason');
        $this->travel(25)->hours();
        $this->post(route('messages.store'), ['recipient_id' => $recipient->id, 'subject' => 'Another request', 'request_reason' => 'I have additional details.'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('conversations', 1);
        $this->assertSame('pending', $thread->fresh()->status);
        $this->assertSame(3, $thread->fresh()->version);
    }

    public function test_stale_review_cannot_override_a_decision_and_withdrawal_blocks_both_senders(): void
    {
        $resident = User::factory()->resident()->create();
        $recipient = User::factory()->create(['role' => 'finance']);
        $thread = $this->approvedConversation($resident, $recipient);

        $this->actingAs($recipient)->put(route('messages.requests.update', $thread), ['decision' => 'declined', 'version' => 1])->assertSessionHasErrors('decision');
        $this->assertSame('approved', $thread->fresh()->status);
        $this->put(route('messages.requests.update', $thread), ['decision' => 'revoked', 'version' => 2])->assertRedirect();
        $this->post(route('messages.send', $thread), ['body' => 'Must be blocked', 'client_token' => (string) Str::uuid()])->assertForbidden();
        $this->actingAs($resident)->post(route('messages.send', $thread), ['body' => 'Must also be blocked', 'client_token' => (string) Str::uuid()])->assertForbidden();
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_pending_requests_cannot_be_duplicated_or_used_for_resident_to_resident_chat(): void
    {
        $resident = User::factory()->resident()->create();
        $otherResident = User::factory()->resident()->create();
        $recipient = User::factory()->create(['role' => 'health']);
        $thread = $this->requestConversation($resident, $recipient);

        $this->actingAs($resident)->post(route('messages.store'), ['recipient_id' => $recipient->id, 'subject' => 'Duplicate', 'request_reason' => 'Please approve this request.'])->assertSessionHasErrors('request_reason');
        $this->post(route('messages.store'), ['recipient_id' => $otherResident->id, 'subject' => 'Forbidden request', 'request_reason' => 'Resident to resident request'])->assertForbidden();
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 0);
        $this->assertSame(1, $thread->fresh()->version);
    }

    public function test_message_submission_is_idempotent_and_tokens_cannot_be_reused_for_other_content_or_contacts(): void
    {
        $actor = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $other = User::factory()->create(['role' => 'emergency']);
        $payload = ['recipient_id' => $recipient->id, 'subject' => 'Coordination', 'body' => 'Please check the project update.', 'client_token' => (string) Str::uuid()];

        $this->actingAs($actor)->post(route('messages.store'), $payload)->assertRedirect();
        $thread = Conversation::query()->sole();
        $this->post(route('messages.store'), $payload)->assertRedirect();
        $this->post(route('messages.send', $thread), ['body' => $payload['body'], 'client_token' => $payload['client_token']])->assertRedirect();
        $this->post(route('messages.send', $thread), ['body' => 'Different content', 'client_token' => $payload['client_token']])->assertSessionHasErrors('body');
        $this->post(route('messages.store'), array_replace($payload, ['recipient_id' => $other->id]))->assertSessionHasErrors('body');

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_unread_markers_are_monotonic_and_do_not_mark_newer_unrendered_messages_as_read(): void
    {
        $sender = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $thread = app(Messaging::class)->start($sender, $recipient, 'Update', 'First message', (string) Str::uuid());
        $first = $thread->last_message_id;

        $this->actingAs($recipient)->getJson(route('messages.unread'))->assertJsonPath('conversations', 1);
        app(Messaging::class)->send($sender, $thread, 'Second message', (string) Str::uuid());
        $second = $thread->fresh()->last_message_id;
        $this->postJson(route('messages.read', $thread), ['message_id' => $first])->assertOk();
        $this->getJson(route('messages.unread'))->assertJsonPath('conversations', 1);
        $this->postJson(route('messages.read', $thread), ['message_id' => $second])->assertOk();
        $this->postJson(route('messages.read', $thread), ['message_id' => $first])->assertOk();
        $this->getJson(route('messages.unread'))->assertJsonPath('conversations', 0);
        $this->assertSame($second, $thread->fresh()->{$thread->readColumn($recipient)});
    }

    public function test_feed_is_chronological_paginated_and_does_not_acknowledge_messages(): void
    {
        $thread = Conversation::factory()->create();
        Message::factory()->count(55)->create(['conversation_id' => $thread->id, 'sender_id' => $thread->user_one_id]);
        $recipient = $thread->userTwo;

        $this->actingAs($recipient)->getJson(route('messages.feed', $thread).'?after=0')
            ->assertOk()->assertJsonCount(50, 'messages')->assertJsonPath('has_more', true)->assertJsonPath('messages.0.id', 1)->assertJsonPath('cursor', 50);
        $this->getJson(route('messages.feed', $thread).'?after=50')->assertOk()->assertJsonCount(5, 'messages')->assertJsonPath('has_more', false)->assertJsonPath('cursor', 55);
        $this->getJson(route('messages.unread'))->assertJsonPath('conversations', 1);
        $this->get(route('messages.show', $thread).'?page=2')->assertOk()->assertDontSee('data-message-thread');
        $this->getJson(route('messages.unread'))->assertJsonPath('conversations', 1);
        $this->get(route('messages.show', $thread))->assertOk()->assertSee('data-message-thread');
        $this->getJson(route('messages.unread'))->assertJsonPath('conversations', 0);
    }

    public function test_a_read_marker_cannot_reference_a_message_from_another_conversation(): void
    {
        $thread = Conversation::factory()->create();
        $message = Message::factory()->create();

        $this->actingAs($thread->userOne)->postJson(route('messages.read', $thread), ['message_id' => $message->id])->assertUnprocessable();
        $this->assertSame(0, $thread->fresh()->one_last_read_id);
    }

    public function test_messages_and_request_details_are_encrypted_hidden_and_escaped_on_screen(): void
    {
        $resident = User::factory()->resident()->create();
        $recipient = User::factory()->create(['role' => 'health']);
        $thread = $this->approvedConversation($resident, $recipient);
        $body = '<script>alert("private")</script>';
        $message = app(Messaging::class)->send($resident, $thread, $body, (string) Str::uuid());

        $this->assertNotSame($body, DB::table('messages')->where('id', $message->id)->value('body'));
        $this->assertNotSame($thread->request_reason, DB::table('conversations')->where('id', $thread->id)->value('request_reason'));
        $this->assertArrayNotHasKey('body', $message->toArray());
        $this->assertArrayNotHasKey('request_reason', $thread->toArray());
        $this->actingAs($recipient)->get(route('messages.show', $thread))->assertOk()->assertSee($body)->assertDontSee($body, false);
        $this->getJson(route('messages.feed', $thread).'?after=1')->assertOk()->assertJsonPath('messages.0.body', $body);
    }

    public function test_role_changes_and_unlinked_residents_block_new_messages_but_preserve_history(): void
    {
        $resident = User::factory()->resident()->create();
        $recipient = User::factory()->create(['role' => 'health']);
        $thread = $this->approvedConversation($resident, $recipient);
        $resident->forceFill(['resident_id' => null])->save();

        $this->actingAs($recipient)->get(route('messages.show', $thread))->assertOk()->assertSee('disabled', false);
        $this->post(route('messages.send', $thread), ['body' => 'Should be blocked', 'client_token' => (string) Str::uuid()])->assertForbidden();
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_actor_role_is_rechecked_inside_message_writes(): void
    {
        $actor = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $thread = app(Messaging::class)->start($actor, $recipient, 'Update', 'Existing message', (string) Str::uuid());
        User::query()->whereKey($actor->id)->update(['role' => 'pending']);

        $this->actingAs($actor)->post(route('messages.send', $thread), ['body' => 'Stale session message', 'client_token' => (string) Str::uuid()])->assertForbidden();
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_contact_search_is_paginated_and_does_not_disclose_email_addresses(): void
    {
        $resident = User::factory()->resident()->create();
        $contact = User::factory()->create(['role' => 'health', 'name' => 'Clinic Contact', 'email' => 'private-clinic@example.com']);
        User::factory()->resident()->create(['name' => 'Other Resident']);

        $this->actingAs($resident)->get(route('messages.create', ['q' => 'Clinic']))->assertOk()->assertSeeText('Clinic Contact')->assertDontSeeText('private-clinic@example.com')->assertDontSeeText('Other Resident');
    }

    public function test_validation_rejects_bad_recipients_empty_content_and_oversized_messages(): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $recipient = User::factory()->create(['role' => 'health']);
        $this->actingAs($actor)->post(route('messages.store'), [])->assertSessionHasErrors(['recipient_id', 'subject', 'body', 'client_token']);
        $this->post(route('messages.store'), ['recipient_id' => 999999, 'subject' => 'Update', 'body' => 'Valid body', 'client_token' => (string) Str::uuid()])->assertNotFound();
        $this->post(route('messages.store'), ['recipient_id' => $recipient->id, 'subject' => 'Update', 'body' => str_repeat('x', 5001), 'client_token' => (string) Str::uuid()])->assertSessionHasErrors('body');
        $this->assertDatabaseCount('conversations', 0);
    }

    /** @return array<string, array{string, list<string>}> */
    public static function broadcastAudiences(): array
    {
        return [
            'everyone' => ['everyone', ['admin', 'health', 'emergency', 'finance', 'resident']],
            'staff' => ['staff', ['admin', 'health', 'emergency', 'finance']],
            'residents' => ['residents', ['resident']],
        ];
    }

    #[DataProvider('broadcastAudiences')]
    public function test_admin_broadcasts_reach_only_active_accounts_in_the_chosen_audience(string $audience, array $roles): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $recipients = [];
        foreach (['admin', 'health', 'emergency', 'finance', 'resident', 'pending'] as $role) {
            $recipients[$role] = $role === 'resident' ? User::factory()->resident()->create() : User::factory()->create(['role' => $role]);
        }
        User::factory()->create(['role' => 'resident', 'resident_id' => null]);

        $this->actingAs($admin)->post(route('messages.broadcasts.store'), ['subject' => 'Barangay update', 'body' => 'Community information', 'audience' => $audience, 'client_token' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect();
        $broadcast = MessageBroadcast::query()->sole();
        $this->assertSame(count($roles), $broadcast->recipient_count);
        foreach ($roles as $role) {
            $this->assertDatabaseHas('message_broadcast_recipients', ['message_broadcast_id' => $broadcast->id, 'user_id' => $recipients[$role]->id]);
        }
        $this->assertDatabaseMissing('message_broadcast_recipients', ['user_id' => $admin->id]);
        $this->assertDatabaseCount('message_broadcast_recipients', count($roles));
    }

    public function test_broadcasts_are_private_and_can_be_replied_to_without_an_additional_request(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = User::factory()->resident()->create(['name' => 'First Resident']);
        $otherResident = User::factory()->resident()->create(['name' => 'Second Resident']);
        $outsider = User::factory()->create(['role' => 'health']);
        $broadcast = app(Messaging::class)->broadcast($admin, 'Resident update', 'A message for residents', 'residents', (string) Str::uuid());

        $this->actingAs($resident)->getJson(route('messages.unread'))->assertJsonPath('broadcasts', 1);
        $this->get(route('messages.broadcasts.show', $broadcast))->assertOk()->assertSeeText('Reply privately')->assertDontSeeText('Second Resident');
        $this->getJson(route('messages.unread'))->assertJsonPath('broadcasts', 0);
        $this->post(route('messages.broadcasts.reply', $broadcast), ['body' => 'My private reply', 'client_token' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect();
        $thread = Conversation::query()->sole();
        $this->assertSame('approved', $thread->status);
        $this->assertSame($resident->id, $thread->resident_user_id);

        $this->actingAs($otherResident)->get(route('messages.show', $thread))->assertNotFound();
        $this->actingAs($outsider)->get(route('messages.broadcasts.show', $broadcast))->assertNotFound();
        $this->post(route('messages.broadcasts.reply', $broadcast), ['body' => 'Intrusion', 'client_token' => (string) Str::uuid()])->assertForbidden();
        $this->assertDatabaseCount('messages', 1);
        $this->actingAs($admin)->get(route('messages.show', $thread))->assertOk()->assertSeeText('My private reply');
    }

    public function test_non_admins_cannot_broadcast_and_the_sender_can_review_their_sent_broadcast(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $this->actingAs($staff)->get(route('messages.broadcasts.create'))->assertForbidden();
        $this->post(route('messages.broadcasts.store'), [])->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin']);
        $broadcast = app(Messaging::class)->broadcast($admin, 'Update', 'A staff update', 'staff', (string) Str::uuid());

        $this->actingAs($admin)->get(route('messages.index', ['tab' => 'broadcasts']))->assertOk()->assertSeeText('Update');
        $this->get(route('messages.broadcasts.show', $broadcast))->assertOk()->assertSeeText('1 recipients')->assertDontSeeText('Reply privately');
    }

    public function test_broadcast_delivery_handles_multiple_chunks_and_ignores_future_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->count(505)->create(['role' => 'health']);

        $broadcast = app(Messaging::class)->broadcast($admin, 'Large update', 'For all current staff', 'staff', (string) Str::uuid());
        $future = User::factory()->create(['role' => 'health']);

        $this->assertSame(505, $broadcast->recipient_count);
        $this->assertDatabaseCount('message_broadcast_recipients', 505);
        $this->assertDatabaseMissing('message_broadcast_recipients', ['user_id' => $future->id]);
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_broadcast_submissions_are_idempotent_and_empty_audiences_roll_back(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'health']);
        $payload = ['subject' => 'Update', 'body' => 'Staff information', 'audience' => 'staff', 'client_token' => (string) Str::uuid()];

        $this->actingAs($admin)->post(route('messages.broadcasts.store'), $payload)->assertRedirect();
        $this->post(route('messages.broadcasts.store'), $payload)->assertRedirect();
        $this->post(route('messages.broadcasts.store'), array_replace($payload, ['body' => 'Changed content']))->assertSessionHasErrors('body');
        $this->assertDatabaseCount('message_broadcasts', 1);
        $this->assertDatabaseCount('message_broadcast_recipients', 1);
    }

    public function test_an_empty_broadcast_audience_is_rejected_without_partial_delivery(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('messages.broadcasts.store'), ['subject' => 'Update', 'body' => 'No recipients', 'audience' => 'residents', 'client_token' => (string) Str::uuid()])->assertSessionHasErrors('audience');
        $this->assertDatabaseCount('message_broadcasts', 0);
        $this->assertDatabaseCount('message_broadcast_recipients', 0);
    }

    public function test_user_deletion_explains_why_messaging_history_must_be_retained(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $thread = Conversation::factory()->create();

        $reasons = app(DeleteRecords::class)->blockers('users', $thread->userOne, $admin);

        $this->assertStringContainsString('messaging history', implode(' ', $reasons));
    }

    public function test_private_message_text_is_not_flashed_to_the_session_after_validation_errors(): void
    {
        $actor = User::factory()->create(['role' => 'health']);
        $thread = app(Messaging::class)->start($actor, User::factory()->create(['role' => 'finance']), 'Update', 'Existing message', (string) Str::uuid());

        $this->actingAs($actor)->post(route('messages.send', $thread), ['body' => 'Sensitive private message', 'client_token' => 'invalid'])->assertSessionHasErrors('client_token')->assertSessionMissing('_old_input.body');
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_residents_cannot_contact_each_other_or_themselves(): void
    {
        $resident = User::factory()->resident()->create();
        $neighbor = User::factory()->resident()->create();
        $this->actingAs($resident);

        foreach ([$resident, $neighbor] as $recipient) {
            $this->post(route('messages.store'), ['recipient_id' => $recipient->id, 'subject' => 'Question', 'request_reason' => 'I want to start a conversation.'])->assertForbidden();
        }
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_pending_requests_notify_only_the_chosen_recipient_and_administrators(): void
    {
        $resident = User::factory()->resident()->create();
        $recipient = User::factory()->create(['role' => 'finance']);
        $colleague = User::factory()->create(['role' => 'finance']);
        $admin = User::factory()->create(['role' => 'admin']);
        $thread = $this->requestConversation($resident, $recipient);

        $this->actingAs($recipient)->getJson(route('messages.unread'))->assertJsonPath('requests', 1);
        $this->actingAs($admin)->getJson(route('messages.unread'))->assertJsonPath('requests', 1);
        $this->actingAs($colleague)->getJson(route('messages.unread'))->assertJsonPath('requests', 0);
        $this->get(route('messages.requests.index'))->assertOk()->assertDontSee(route('messages.requests.show', $thread));
        $this->actingAs($resident)->post(route('messages.store'), ['recipient_id' => $recipient->id, 'subject' => 'Duplicate', 'request_reason' => 'I want to start another conversation.'])->assertSessionHasErrors('request_reason');
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_read_receipts_do_not_reorder_conversations(): void
    {
        $sender = User::factory()->create(['role' => 'health']);
        $recipient = User::factory()->create(['role' => 'finance']);
        $thread = app(Messaging::class)->start($sender, $recipient, 'Old message', 'An earlier update', (string) Str::uuid());
        $activity = $thread->updated_at;
        $this->travel(2)->hours();

        $this->actingAs($recipient)->postJson(route('messages.read', $thread), ['message_id' => $thread->last_message_id])->assertOk();

        $this->assertTrue($activity->equalTo($thread->fresh()->updated_at));
    }

    public function test_replaying_an_old_staff_form_does_not_reopen_a_withdrawn_request(): void
    {
        $resident = User::factory()->resident()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $thread = $this->approvedConversation($resident, $admin);
        $token = (string) Str::uuid();
        app(Messaging::class)->start($admin, $resident, 'Update', 'Original reply', $token);
        app(Messaging::class)->review($admin, $thread, 'revoked', 2, null);

        $this->actingAs($admin)->post(route('messages.store'), ['recipient_id' => $resident->id, 'subject' => 'Update', 'body' => 'Original reply', 'client_token' => $token])->assertRedirect();

        $this->assertSame('revoked', $thread->fresh()->status);
        $this->assertDatabaseCount('messages', 3);
    }

    public function test_broadcast_read_receipts_are_private_and_broadcast_content_is_encrypted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $first = User::factory()->resident()->create();
        $second = User::factory()->resident()->create();
        $broadcast = app(Messaging::class)->broadcast($admin, 'Private subject', 'Private broadcast text', 'residents', (string) Str::uuid());

        $this->actingAs($first)->get(route('messages.broadcasts.show', $broadcast))->assertOk();
        $this->getJson(route('messages.unread'))->assertJsonPath('broadcasts', 0);
        $this->actingAs($second)->getJson(route('messages.unread'))->assertJsonPath('broadcasts', 1);
        $this->assertArrayNotHasKey('body', $broadcast->toArray());
        $this->assertNotSame('Private broadcast text', DB::table('message_broadcasts')->where('id', $broadcast->id)->value('body'));
    }

    public function test_health_profiles_link_to_the_correct_resident_conversation(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $resident = User::factory()->resident()->create();
        $record = HealthRecord::factory()->create(['resident_id' => $resident->resident_id]);
        $appointment = HealthAppointment::factory()->create(['resident_id' => $resident->resident_id, 'user_id' => $resident->id]);

        $this->actingAs($staff)->get(route('health.show', $record))->assertOk()->assertSee(route('messages.create', ['recipient' => $resident->id, 'subject' => 'Health visit '.$record->reference]));
        $this->get(route('appointments.show', $appointment))->assertOk()->assertSee(route('messages.create', ['recipient' => $resident->id, 'subject' => 'Health appointment '.$appointment->reference]));
    }

    public function test_broadcast_replies_record_the_admin_as_the_source_of_permission(): void
    {
        $resident = User::factory()->resident()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $thread = $this->requestConversation($resident, $admin);
        app(Messaging::class)->review($admin, $thread, 'declined', 1, null);
        $broadcast = app(Messaging::class)->broadcast($admin, 'Get in touch', 'You may reply to this message.', 'residents', (string) Str::uuid());

        $this->actingAs($resident)->post(route('messages.broadcasts.reply', $broadcast), ['body' => 'Thank you, I have a question.', 'client_token' => (string) Str::uuid()])->assertRedirect(route('messages.show', $thread));

        $this->assertSame('approved', $thread->fresh()->status);
        $this->assertSame($admin->id, $thread->fresh()->reviewed_by);
    }
}
