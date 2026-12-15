<?php

namespace Tests\Feature;

use App\DeleteRecords;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\BarangayProject;
use App\Models\Budget;
use App\Models\DataImport;
use App\Models\DataImportItem;
use App\Models\EmergencyIncident;
use App\Models\FinanceTransaction;
use App\Models\HealthAppointment;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Purok;
use App\Models\RecordDeletion;
use App\Models\Resident;
use App\Models\ResidentAccessRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecordDeletionTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PASSWORD = 'CorrectAdminPassword!42';

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => self::PASSWORD]);
        $this->actingAs($admin);

        return $admin;
    }

    private function token(string $type, array $ids): string
    {
        $response = $this->post(route('deletions.review', $type), ['ids' => $ids])->assertSessionHasNoErrors();
        $response->assertRedirect();

        return $this->get($response->headers->get('Location'))->assertOk()->viewData('token');
    }

    private function confirm(string $type, string $token, array $overrides = []): TestResponse
    {
        return $this->delete(route('deletions.destroy', $type), array_replace([
            'deletion_token' => $token, 'password' => self::PASSWORD, 'confirm_delete' => '1',
        ], $overrides));
    }

    private function record(string $type): Model
    {
        return match ($type) {
            'puroks' => Purok::factory()->create(),
            'households' => Household::factory()->create(), 'residents' => Resident::factory()->create(),
            'emergency' => EmergencyIncident::factory()->create(), 'health' => HealthRecord::factory()->create(),
            'budgets' => Budget::factory()->create(), 'finance' => FinanceTransaction::factory()->create(),
            'projects' => BarangayProject::factory()->create(), 'appointments' => HealthAppointment::factory()->create(),
            'users' => User::factory()->create(['role' => 'health']),
            'access_requests' => ResidentAccessRequest::factory()->create(),
            'announcements' => Announcement::factory()->create(), 'activities' => Activity::factory()->create(),
        };
    }

    #[DataProvider('resources')]
    public function test_admins_can_delete_selected_records_after_review_and_password_confirmation(string $type): void
    {
        $admin = $this->admin();
        $first = $this->record($type);
        $second = $this->record($type);
        $kept = $this->record($type);
        $token = $this->token($type, [$first->id, $second->id]);
        $this->assertTrue($first->newQuery()->whereKey($first->id)->exists());

        $this->confirm($type, $token)->assertSessionHasNoErrors()->assertRedirectToRoute(DeleteRecords::TYPES[$type]['route']);

        $this->assertFalse($first->newQuery()->whereKey($first->id)->exists());
        $this->assertFalse($second->newQuery()->whereKey($second->id)->exists());
        $this->assertTrue($kept->newQuery()->whereKey($kept->id)->exists());
        $log = RecordDeletion::query()->sole();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame($type, $log->type);
        $this->assertSame([$first->id, $second->id], $log->record_ids);
        $this->assertSame(2, $log->record_count);
    }

    public static function resources(): array
    {
        return array_map(fn (string $type): array => [$type], array_keys(DeleteRecords::TYPES));
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admins_cannot_review_or_delete_even_with_the_correct_password(string $role): void
    {
        $record = Household::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role, 'password' => self::PASSWORD]));
        $this->post(route('deletions.review', 'households'), ['ids' => [$record->id]])->assertForbidden();
        $this->get(route('deletions.show', ['type' => 'households', 'token' => 'anything']))->assertForbidden();
        $this->delete(route('deletions.destroy', 'households'), ['password' => self::PASSWORD])->assertForbidden();
        $activity = Activity::factory()->create();
        $announcement = Announcement::factory()->create();
        $this->delete(route('activities.destroy', $activity), ['password' => self::PASSWORD, 'confirm_delete' => 1])->assertForbidden();
        $this->delete(route('announcements.destroy', $announcement), ['password' => self::PASSWORD, 'confirm_delete' => 1, 'version' => 1])->assertForbidden();
        $this->assertModelExists($record);
        $this->assertNotSoftDeleted($activity);
        $this->assertNotSoftDeleted($announcement);
        $this->assertDatabaseCount('record_deletions', 0);
    }

    public static function nonAdminRoles(): array
    {
        return ['health' => ['health'], 'emergency' => ['emergency'], 'finance' => ['finance'], 'pending' => ['pending'], 'resident' => ['resident']];
    }

    public function test_guests_cannot_open_or_submit_deletion_actions(): void
    {
        $this->post(route('deletions.review', 'households'), ['ids' => [1]])->assertRedirectToRoute('login');
        $this->get(route('deletions.show', ['type' => 'households', 'token' => 'test']))->assertRedirectToRoute('login');
        $this->delete(route('deletions.destroy', 'households'), [])->assertRedirectToRoute('login');
    }

    public function test_the_warning_names_every_record_and_requires_a_fresh_password(): void
    {
        $this->admin();
        $record = Household::factory()->for(Purok::factory()->create())->createQuietly(['household_no' => '<b>HH-DANGER</b>']);
        $review = $this->post(route('deletions.review', 'households'), ['ids' => [$record->id]])->assertRedirect();
        $this->get($review->headers->get('Location'))->assertOk()
            ->assertSeeText('Warning: review this selection carefully')->assertSeeText('Your current admin password')
            ->assertSee($record->household_no)->assertDontSee($record->household_no, false)
            ->assertSee('name="password"', false)->assertSee('name="confirm_delete"', false);
        $this->assertModelExists($record);
    }

    public function test_wrong_passwords_do_not_delete_any_of_the_selected_records_or_get_flashed(): void
    {
        $this->admin();
        $records = Household::factory()->count(2)->create();
        $token = $this->token('households', $records->modelKeys());
        $this->confirm('households', $token, ['password' => 'WrongSensitivePassword'])
            ->assertSessionHasErrors(['password' => 'The admin password is incorrect. Nothing was deleted.']);
        $this->assertDatabaseCount('households', 2);
        $this->assertDatabaseCount('record_deletions', 0);
        $this->assertArrayNotHasKey('password', session()->getOldInput());
    }

    public function test_missing_password_warning_acknowledgement_or_token_cannot_delete(): void
    {
        $this->admin();
        $record = Household::factory()->create();
        $token = $this->token('households', [$record->id]);
        $this->confirm('households', $token, ['password' => ''])->assertSessionHasErrors('password');
        $this->confirm('households', $token, ['confirm_delete' => null])->assertSessionHasErrors('confirm_delete');
        $this->confirm('households', '', [])->assertSessionHasErrors('deletion_token');
        $this->assertModelExists($record);
    }

    public function test_profile_deletion_ignores_unrelated_selection_ids(): void
    {
        $this->admin();
        $records = Household::factory()->count(3)->create();
        $response = $this->post(route('deletions.review', 'households'), ['ids' => $records->modelKeys(), 'only_id' => $records[1]->id])->assertRedirect();
        $warning = $this->get($response->headers->get('Location'))->assertOk();
        $this->assertCount(1, $warning->viewData('rows'));
        $this->assertSame($records[1]->id, $warning->viewData('rows')[0]['id']);
        $this->confirm('households', $warning->viewData('token'))->assertSessionHasNoErrors();
        $this->assertModelMissing($records[1]);
        $this->assertModelExists($records[0]);
        $this->assertModelExists($records[2]);
    }

    public function test_invalid_duplicate_missing_and_oversized_selections_fail_cleanly(): void
    {
        $this->admin();
        $record = Household::factory()->create();
        $this->post(route('deletions.review', 'households'), [])->assertSessionHasErrors('ids');
        $this->post(route('deletions.review', 'households'), ['ids' => [$record->id, $record->id]])->assertSessionHasErrors('ids.0');
        $this->post(route('deletions.review', 'households'), ['ids' => [999999]])->assertSessionHasErrors('ids');
        $this->post(route('deletions.review', 'households'), ['ids' => range(1, 101)])->assertSessionHasErrors('ids');
        $this->post(route('deletions.review', 'invalid-type'), ['ids' => [$record->id]])->assertNotFound();
        $this->assertModelExists($record);
    }

    public function test_confirmation_tokens_cannot_be_tampered_with_reused_for_another_type_or_used_by_another_admin(): void
    {
        $this->admin();
        $record = Household::factory()->create();
        $token = $this->token('households', [$record->id]);
        $this->confirm('households', substr($token, 0, -5).'bad')->assertUnprocessable();
        $this->confirm('residents', $token)->assertUnprocessable();
        $this->admin();
        $this->confirm('households', $token)->assertUnprocessable();
        $this->assertModelExists($record);
    }

    public function test_expired_tokens_and_changed_records_require_a_new_review(): void
    {
        $this->admin();
        $record = Household::factory()->create(['survey_date' => '2026-01-01']);
        $token = $this->token('households', [$record->id]);
        $record->update(['survey_date' => '2026-01-02']);
        $this->confirm('households', $token)->assertSessionHasErrors('ids');
        $this->assertModelExists($record);
        $this->travel(11)->minutes();
        $this->confirm('households', $token)->assertUnprocessable();
        $this->assertModelExists($record);
    }

    public function test_password_and_admin_role_are_rechecked_against_the_current_account(): void
    {
        $admin = $this->admin();
        $record = Household::factory()->create();
        $token = $this->token('households', [$record->id]);
        User::query()->whereKey($admin->id)->update(['password' => bcrypt('ChangedPassword!42')]);
        $this->confirm('households', $token)->assertSessionHasErrors('password');
        User::query()->whereKey($admin->id)->update(['role' => 'health']);
        $this->confirm('households', $token, ['password' => 'ChangedPassword!42'])->assertForbidden();
        $this->assertModelExists($record);
    }

    public function test_linked_residents_block_the_whole_household_selection_even_if_added_after_review(): void
    {
        $this->admin();
        $first = Household::factory()->create();
        $second = Household::factory()->create();
        $token = $this->token('households', [$first->id, $second->id]);
        Resident::factory()->for($second)->create();
        $this->confirm('households', $token)->assertSessionHasErrors('ids');
        $this->assertModelExists($first);
        $this->assertModelExists($second);
        $this->assertDatabaseCount('record_deletions', 0);
    }

    public function test_a_purok_cannot_be_removed_if_a_house_is_added_after_the_warning(): void
    {
        $this->admin();
        $purok = Purok::factory()->create();
        $token = $this->token('puroks', [$purok->id]);
        $household = Household::factory()->for($purok)->create();

        $this->confirm('puroks', $token)->assertSessionHasErrors('ids');
        $this->assertModelExists($purok);
        $this->assertModelExists($household);
        $this->assertDatabaseCount('record_deletions', 0);
    }

    public function test_linked_health_records_and_accounts_prevent_resident_deletion(): void
    {
        $this->admin();
        $resident = Resident::factory()->create();
        HealthRecord::factory()->for($resident)->create();
        User::factory()->resident($resident)->create();
        $review = $this->post(route('deletions.review', 'residents'), ['ids' => [$resident->id]])->assertRedirect();
        $this->get($review->headers->get('Location'))->assertOk()
            ->assertSeeText('Remove the linked resident login account first.')
            ->assertSeeText('Remove the linked health records and appointments first.')
            ->assertDontSee('name="password"', false);
        $this->assertModelExists($resident);
    }

    public function test_current_admin_and_accounts_with_related_requests_are_protected(): void
    {
        $admin = $this->admin();
        $review = $this->post(route('deletions.review', 'users'), ['ids' => [$admin->id]])->assertRedirect();
        $this->get($review->headers->get('Location'))->assertOk()->assertSeeText('You cannot delete the account you are currently using.');
        $request = ResidentAccessRequest::factory()->create();
        $token = $this->token('users', [$request->user_id]);
        $this->confirm('users', $token)->assertSessionHasErrors('ids');
        $this->assertModelExists($admin);
        $this->assertDatabaseHas('users', ['id' => $request->user_id]);
    }

    public function test_finance_deletion_updates_balances_but_preserves_original_details_and_audit_history(): void
    {
        $admin = $this->admin();
        $budget = Budget::factory()->create(['allocated_cents' => 10000]);
        $entry = FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 2500]);
        $entry->logChange($admin, 'transaction_posted');
        $token = $this->token('finance', [$entry->id]);
        $this->confirm('finance', $token)->assertSessionHasNoErrors();
        $this->assertSoftDeleted($entry);
        $this->assertSame(0, (int) Budget::withExpenseTotals()->findOrFail($budget->id)->spent_cents);
        $this->assertDatabaseHas('finance_audit_logs', ['finance_transaction_id' => $entry->id]);
        $this->assertSame(2500, FinanceTransaction::withTrashed()->findOrFail($entry->id)->amount_cents);
    }

    public function test_budgets_with_live_projects_or_entries_cannot_be_deleted(): void
    {
        $this->admin();
        $project = BarangayProject::factory()->create();
        $token = $this->token('budgets', [$project->budget_id]);
        $this->confirm('budgets', $token)->assertSessionHasErrors('ids');
        $this->assertNotSoftDeleted($project->budget);
    }

    public function test_database_failure_rolls_back_every_deletion_and_the_audit_record(): void
    {
        $this->admin();
        $first = Household::factory()->create();
        $second = Household::factory()->create();
        $token = $this->token('households', [$first->id, $second->id]);
        $dispatcher = Household::getEventDispatcher();
        Household::setEventDispatcher(clone $dispatcher);
        Household::deleting(function (Household $record) use ($second): void {
            if ($record->id === $second->id) {
                throw new QueryException('sqlite', 'delete from households', [], new \RuntimeException('Simulated failure'));
            }
        });
        try {
            $this->confirm('households', $token)->assertSessionHasErrors('ids');
        } finally {
            Household::setEventDispatcher($dispatcher);
        }
        $this->assertModelExists($first);
        $this->assertModelExists($second);
        $this->assertDatabaseCount('record_deletions', 0);
    }

    public function test_deleting_imported_records_clears_their_duplicate_marker_but_keeps_import_history(): void
    {
        $this->admin();
        $record = Household::factory()->create();
        $batch = DataImport::factory()->create(['status' => 'completed']);
        $item = DataImportItem::factory()->create(['data_import_id' => $batch->id, 'type' => 'households', 'record_id' => $record->id]);
        $token = $this->token('households', [$record->id]);
        $this->confirm('households', $token)->assertSessionHasNoErrors();
        $this->assertModelMissing($record);
        $this->assertModelMissing($item);
        $this->assertModelExists($batch);
    }

    public function test_deleted_accounts_have_their_sessions_and_password_reset_tokens_removed(): void
    {
        $this->admin();
        $user = User::factory()->create(['role' => 'health']);
        DB::table('sessions')->insert(['id' => 'deleted-user-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'test-token', 'created_at' => now()]);
        $this->confirm('users', $this->token('users', [$user->id]))->assertSessionHasNoErrors();
        $this->assertModelMissing($user);
        $this->assertDatabaseMissing('sessions', ['id' => 'deleted-user-session']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_selection_controls_appear_only_for_admins_and_only_for_the_visible_page(): void
    {
        Household::factory()->count(11)->sequence(fn ($sequence): array => ['household_no' => sprintf('HH-%04d', $sequence->index + 1)])->create();
        $this->admin();
        $response = $this->get(route('households.index'))->assertOk()->assertSeeText('Select all on this page')->assertSeeText('Delete selected');
        $this->assertSame(10, substr_count($response->getContent(), 'data-delete-item'));
        $this->actingAs(User::factory()->create(['role' => 'health']))
            ->get(route('households.index'))->assertOk()->assertDontSee('data-delete-selection', false)->assertDontSee('data-delete-item', false);
    }

    public function test_old_delete_endpoints_also_require_password_and_warning_confirmation(): void
    {
        $this->admin();
        $activity = Activity::factory()->create();
        $post = Announcement::factory()->create();
        $this->delete(route('activities.destroy', $activity))->assertSessionHasErrors('password');
        $this->delete(route('announcements.destroy', $post), ['version' => 1])->assertSessionHasErrors('password');
        $this->assertNotSoftDeleted($activity);
        $this->assertNotSoftDeleted($post);
    }

    #[DataProvider('resources')]
    public function test_each_register_renders_selection_controls_bound_to_its_deletion_form(string $type): void
    {
        $this->admin();
        $this->record($type);
        $url = $type === 'access_requests'
            ? route('residents.index', ['legacy' => 1])
            : route(DeleteRecords::TYPES[$type]['route']);
        $response = $this->get($url)->assertOk()
            ->assertSee('id="delete-'.$type.'"', false)->assertSeeText('Select all on this page');
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $page = new \DOMXPath($document);
        $formId = 'delete-'.$type;
        $form = $page->query('//form[@data-delete-selection and @id="'.$formId.'"]')->item(0);
        $this->assertTrue($form->hasAttribute('hidden'));
        $this->assertSame(1, $page->query('./details[@data-delete-menu]/summary', $form->parentNode)->length);
        $this->assertSame(0, $page->query('./details[@data-delete-menu][@open]', $form->parentNode)->length);
        $this->assertSame(0, $page->query('//button[@name="only_id"]')->length);
        foreach ($page->query('//*[@data-delete-for="'.$formId.'"]') as $selection) {
            $this->assertTrue($selection->hasAttribute('hidden'));
        }
        $items = $page->query('//*[@data-delete-for="'.$formId.'"]//input[@data-delete-item] | //input[@data-delete-item and @form="'.$formId.'"]');
        $this->assertGreaterThan(0, $items->length);
        foreach ($items as $item) {
            $this->assertSame('delete-'.$type, $item->getAttribute('form'));
        }
    }

    public function test_large_selections_use_a_short_review_url_and_list_all_selected_records(): void
    {
        $this->admin();
        $records = Household::factory()->count(100)->create();
        $response = $this->post(route('deletions.review', 'households'), ['ids' => $records->modelKeys()])->assertRedirect();
        $this->assertLessThan(500, strlen($response->headers->get('Location')));
        $this->get($response->headers->get('Location'))->assertOk()->assertViewHas('rows', fn (array $rows): bool => count($rows) === 100);
        $this->assertDatabaseCount('households', 100);
    }

    public function test_expired_or_already_deleted_reviews_return_to_the_register_without_a_redirect_loop(): void
    {
        $this->admin();
        $record = Household::factory()->create();
        $response = $this->post(route('deletions.review', 'households'), ['ids' => [$record->id]])->assertRedirect();
        $url = $response->headers->get('Location');
        $record->delete();
        $this->get($url)->assertRedirectToRoute('households.index')->assertSessionHasErrors('ids');

        $other = Household::factory()->create();
        $response = $this->post(route('deletions.review', 'households'), ['ids' => [$other->id]])->assertRedirect();
        $this->travel(11)->minutes();
        $this->get($response->headers->get('Location'))->assertRedirectToRoute('households.index')->assertSessionHasErrors('ids');
    }

    public function test_a_wrong_password_returns_to_a_working_warning_page_with_an_empty_password_field(): void
    {
        $this->admin();
        $record = Household::factory()->create();
        $response = $this->post(route('deletions.review', 'households'), ['ids' => [$record->id]])->assertRedirect();
        $url = $response->headers->get('Location');
        $token = $this->get($url)->assertOk()->viewData('token');
        $this->from($url)->followingRedirects()->confirm('households', $token, ['password' => 'IncorrectPassword'])
            ->assertOk()->assertSeeText('The admin password is incorrect. Nothing was deleted.')->assertDontSee('IncorrectPassword');
        $this->assertModelExists($record);
    }

    public function test_profiles_keep_their_delete_button_without_showing_bulk_selection_controls(): void
    {
        $this->admin();
        $household = Household::factory()->create();
        $response = $this->get(route('households.show', $household))->assertOk()
            ->assertSeeText('Delete household')->assertDontSee('data-delete-controls', false);
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $button = (new \DOMXPath($document))->query('//form[input[@name="only_id"]]/button')->item(0);
        $this->assertNotNull($button);
        $this->assertFalse($button->hasAttribute('hidden'));
    }
}
