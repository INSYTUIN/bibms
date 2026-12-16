<?php

namespace Tests\Feature;

use App\ImportRecords;
use App\Models\Budget;
use App\Models\DataImport;
use App\Models\DataImportItem;
use App\Models\EmergencyIncident;
use App\Models\FinanceTransaction;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function csv(string $type, array $rows): UploadedFile
    {
        $stream = fopen('php://temp', 'w+');
        $columns = ImportRecords::TYPES[$type]['columns'];
        fputcsv($stream, $columns, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn (string $column): mixed => $row[$column] ?? '', $columns), ',', '"', '');
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent('records.csv', $content);
    }

    private function stage(string $type, array $rows): DataImport
    {
        $response = $this->post(route('imports.store'), ['type' => $type, 'file' => $this->csv($type, $rows)]);
        $response->assertSessionHasNoErrors();
        $import = DataImport::query()->latest('created_at')->latest('id')->firstOrFail();
        $response->assertRedirectToRoute('imports.show', $import);

        return $import;
    }

    private function household(array $overrides = []): array
    {
        Purok::firstOrCreate(['name' => 'Purok 1']);

        return array_replace(['household_no' => 'HH-0001', 'purok' => 'Purok 1', 'survey_date' => '2026-01-15'], $overrides);
    }

    public function test_admin_can_preview_then_register_all_households_once(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $import = $this->stage('households', [$this->household(), $this->household(['household_no' => 'HH-0002'])]);
        $this->assertDatabaseCount('households', 0);
        $this->assertSame('ready', $import->status);
        $this->assertStringNotContainsString('HH-0001', $import->getRawOriginal('payload'));
        $this->assertArrayNotHasKey('payload', $import->toArray());
        $this->get(route('imports.show', $import))->assertOk()->assertSee('Confirm and register 2 rows');
        $this->post(route('imports.confirm', $import), ['payload' => [], 'user_id' => 999])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('households', 2);
        $this->assertDatabaseCount('data_import_items', 2);
        $this->assertNull(Household::query()->first()->contact_phone);
        $this->assertSame('completed', $import->refresh()->status);
        $this->assertSame([], $import->payload);
        $this->post(route('imports.confirm', $import))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('households', 2);
        $this->assertDatabaseCount('data_import_items', 2);
        $this->get(route('imports.show', $import))->assertOk()->assertSee('All 2 rows were registered');
    }

    public function test_household_upload_requires_an_existing_purok_and_rechecks_its_identity_on_confirmation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $row = $this->household(['household_no' => '42', 'purok' => 'Riverside']);
        $missing = $this->stage('households', [$row]);
        $this->assertSame('invalid', $missing->status);
        $this->assertStringContainsString('Unknown purok', $missing->errors[0]['message']);
        $first = Purok::factory()->create(['name' => 'Riverside']);
        $preview = $this->stage('households', [$row]);
        $this->assertSame('ready', $preview->status);
        $first->update(['name' => 'West']);
        Purok::factory()->create(['name' => 'Riverside']);
        $this->post(route('imports.confirm', $preview))->assertRedirectToRoute('imports.show', $preview);
        $this->assertSame('invalid', $preview->refresh()->status);
        $this->assertStringContainsString('changed after preview', $preview->errors[0]['message']);
        $this->assertDatabaseCount('households', 0);
    }

    public function test_household_number_corrections_release_the_old_number_but_stop_a_stale_resident_import(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $row = $this->household(['household_no' => '42']);
        $initial = $this->stage('households', [$row]);
        $this->post(route('imports.confirm', $initial))->assertSessionHasNoErrors();
        $household = Household::sole();
        $this->assertSame('HH-0042', $household->household_no);
        $preview = $this->stage('residents', [['household_no' => '0042', 'first_name' => 'Ana', 'last_name' => 'Cruz']]);
        $this->assertSame('ready', $preview->status);

        $this->put(route('households.update', $household), [
            'purok_id' => $household->purok_id, 'household_no' => 49, 'survey_date' => '2026-01-03',
        ])->assertSessionHasNoErrors();
        $other = Purok::factory()->create();
        $replacement = $this->stage('households', [array_replace($row, ['purok' => $other->reference])]);
        $this->assertSame('ready', $replacement->status);
        $this->post(route('imports.confirm', $replacement))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('households', ['purok_id' => $other->id, 'household_no' => 'HH-0042']);
        $this->post(route('imports.confirm', $preview))->assertRedirectToRoute('imports.show', $preview);
        $this->assertSame('invalid', $preview->refresh()->status);
        $this->assertDatabaseCount('residents', 0);
    }

    public function test_import_recognizes_a_registered_resident_id_and_rejects_duplicate_names_in_their_household(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $person = Resident::factory()->create([
            'first_name' => 'Maria', 'last_name' => 'Santos', 'middle_name' => null, 'suffix' => null, 'birth_date' => null,
        ]);
        $preview = $this->stage('residents', [[
            'first_name' => 'MARIA', 'last_name' => 'santos', 'household_no' => $person->household->household_no,
        ]]);
        $this->assertSame('invalid', $preview->status);
        $health = $this->stage('health', [[
            'resident_id' => $person->reference, 'service_type' => 'consultation',
            'visited_on' => '2026-02-12', 'visit_notes' => 'Routine visit',
        ]]);
        $this->post(route('imports.confirm', $health))->assertSessionHasNoErrors();
        $this->assertSame($person->id, HealthRecord::sole()->resident_id);
    }

    public function test_one_bad_row_blocks_the_entire_file_and_reports_the_row(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $import = $this->stage('households', [$this->household(), $this->household(['household_no' => 'HH-0004', 'survey_date' => ''])]);
        $this->assertSame('invalid', $import->status);
        $this->get(route('imports.show', $import))->assertOk()->assertSee('Row 3:')->assertDontSee('Confirm and register');
        $this->post(route('imports.confirm', $import));
        $this->assertDatabaseCount('households', 0);
    }

    public function test_duplicate_natural_keys_with_different_values_are_rejected_before_confirmation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $import = $this->stage('households', [$this->household(), $this->household(['household_no' => '0001', 'survey_date' => '2026-01-16'])]);
        $this->assertSame('invalid', $import->status);
        $this->assertSame(3, $import->errors[0]['line']);
        $this->assertDatabaseCount('households', 0);
    }

    public function test_data_changes_after_preview_are_revalidated_without_partial_inserts(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $import = $this->stage('households', [$this->household(), $this->household(['household_no' => 'HH-0003'])]);
        Household::factory()->create(['household_no' => 'HH-0003']);
        $this->post(route('imports.confirm', $import));
        $this->assertSame('invalid', $import->refresh()->status);
        $this->assertDatabaseMissing('households', ['household_no' => 'HH-0001']);
        $this->assertDatabaseCount('data_import_items', 0);
    }

    public function test_overlapping_previews_cannot_import_the_same_row_twice(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $first = $this->stage('households', [$this->household()]);
        $secondResponse = $this->post(route('imports.store'), ['type' => 'households', 'file' => $this->csv('households', [$this->household()])]);
        $second = DataImport::query()->where('id', '!=', $first->id)->sole();
        $secondResponse->assertRedirectToRoute('imports.show', $second);
        $this->post(route('imports.confirm', $first));
        $this->post(route('imports.confirm', $second));
        $this->assertSame('invalid', $second->refresh()->status);
        $this->assertDatabaseCount('households', 1);
    }

    #[DataProvider('roles')]
    public function test_sections_and_templates_follow_the_users_write_permissions(string $role, array $allowed): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user)->get(route('imports.index'))->assertOk();
        foreach (array_keys(ImportRecords::TYPES) as $type) {
            $response = $this->get(route('imports.template', ['type' => $type, 'format' => 'csv']));
            if (in_array($type, $allowed, true)) {
                $response->assertOk()->assertDownload($type.'-template.csv');
            } else {
                $response->assertForbidden();
                $this->post(route('imports.store'), ['type' => $type, 'file' => $this->csv($type, [])])->assertForbidden();
            }
        }
    }

    public static function roles(): array
    {
        return [
            'admin' => ['admin', array_keys(ImportRecords::TYPES)],
            'emergency' => ['emergency', ['emergency']],
            'health' => ['health', ['health']],
            'finance' => ['finance', ['budgets', 'finance']],
        ];
    }

    public function test_guests_pending_users_and_residents_cannot_access_any_import_endpoint(): void
    {
        $batch = DataImport::factory()->create();
        $requests = [
            ['get', route('imports.index')], ['get', route('imports.show', $batch)],
            ['get', route('imports.template', ['type' => 'health', 'format' => 'xlsx'])],
            ['post', route('imports.store')], ['post', route('imports.confirm', $batch)],
            ['delete', route('imports.destroy', $batch)],
        ];
        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertRedirectToRoute('login');
        }
        foreach (['resident', 'pending'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            foreach ($requests as [$method, $url]) {
                $this->{$method}($url)->assertForbidden();
            }
        }
    }

    public function test_other_staff_cannot_read_confirm_or_cancel_a_private_preview(): void
    {
        $owner = User::factory()->create(['role' => 'health']);
        $batch = DataImport::factory()->create(['user_id' => $owner->id, 'type' => 'health']);
        $this->actingAs(User::factory()->create(['role' => 'health']));
        $this->get(route('imports.show', $batch))->assertNotFound();
        $this->post(route('imports.confirm', $batch))->assertNotFound();
        $this->delete(route('imports.destroy', $batch))->assertNotFound();
    }

    public function test_a_revoked_role_cannot_confirm_an_earlier_preview(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);
        $import = $this->stage('households', [$this->household()]);
        $user->role = 'health';
        $user->save();
        $this->actingAs($user->fresh())->post(route('imports.confirm', $import))->assertForbidden();
        $this->assertDatabaseCount('households', 0);
    }

    public function test_expired_and_cancelled_previews_are_cleared_and_cannot_be_imported(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $import = $this->stage('households', [$this->household()]);
        $this->travel(31)->minutes();
        $this->post(route('imports.confirm', $import));
        $this->assertSame('expired', $import->refresh()->status);
        $this->assertSame([], $import->payload);
        $this->get(route('imports.show', $import))->assertOk()->assertSee('This import is expired');
        $this->travelBack();
        $cancelled = $this->stage('households', [$this->household()]);
        $this->delete(route('imports.destroy', $cancelled))->assertRedirectToRoute('imports.index');
        $this->post(route('imports.confirm', $cancelled));
        $this->assertSame('cancelled', $cancelled->refresh()->status);
        $this->assertSame([], $cancelled->payload);
        $this->assertDatabaseCount('households', 0);
    }

    public function test_the_scheduled_cleanup_clears_only_expired_unconfirmed_payloads(): void
    {
        $expired = DataImport::factory()->create(['expires_at' => now()->subMinute(), 'payload' => [['private' => 'information']]]);
        $ready = DataImport::factory()->create();
        $complete = DataImport::factory()->create(['status' => 'completed', 'expires_at' => now()->subMinute()]);
        $this->artisan('imports:expire')->assertSuccessful();
        $this->assertSame('expired', $expired->refresh()->status);
        $this->assertSame([], $expired->payload);
        $this->assertSame('ready', $ready->refresh()->status);
        $this->assertSame('completed', $complete->refresh()->status);
    }

    public function test_database_failure_rolls_back_every_row_and_keeps_the_preview_retryable(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $import = $this->stage('households', [$this->household(), $this->household(['household_no' => 'HH-0003'])]);
        $dispatcher = Household::getEventDispatcher();
        Household::setEventDispatcher(clone $dispatcher);
        Household::creating(function (Household $household): void {
            if ($household->household_no === 'HH-0003') {
                throw new QueryException('sqlite', 'insert into households', [], new \RuntimeException('Simulated database failure'));
            }
        });
        try {
            $this->post(route('imports.confirm', $import))->assertSessionHasErrors('import');
        } finally {
            Household::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseCount('households', 0);
        $this->assertDatabaseCount('data_import_items', 0);
        $this->assertSame('ready', $import->refresh()->status);
        $this->post(route('imports.confirm', $import))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('households', 2);
    }

    public function test_resident_import_links_existing_households_without_creating_login_accounts(): void
    {
        $household = Household::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $import = $this->stage('residents', [[
            'household_no' => $household->household_no, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'birth_date' => '2000-01-15', 'sex' => 'Male', 'civil_status' => 'Single', 'contact_phone' => '+63 917-555-0123',
        ]]);
        $this->assertSame('ready', $import->status);
        $this->post(route('imports.confirm', $import));
        $resident = Resident::query()->sole();
        $this->assertSame($household->id, $resident->household_id);
        $this->assertSame($resident->id, $household->househead()->sole()->id);
        $this->assertSame('2000-01-15', $resident->birth_date->toDateString());
        $this->assertSame('+63 917-555-0123', $resident->contact_phone);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_missing_households_and_invalid_resident_choices_are_reported(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $import = $this->stage('residents', [
            ['household_no' => 'HH-0111', 'first_name' => 'Juan', 'last_name' => 'Cruz'],
            ['household_no' => 'HH-0111', 'first_name' => 'Maria', 'last_name' => 'Cruz', 'sex' => 'invalid'],
        ]);
        $this->assertSame('invalid', $import->status);
        $this->post(route('imports.confirm', $import));
        $this->assertDatabaseCount('residents', 0);
    }

    public function test_emergency_import_uses_manila_time_and_preserves_the_initial_audit(): void
    {
        $staff = User::factory()->create(['role' => 'emergency']);
        $this->actingAs($staff);
        $description = "Rising water, road blocked.\nResident said \"water is still rising\".";
        $import = $this->stage('emergency', [[
            'title' => 'Flood report', 'category' => 'flood', 'priority' => 'high', 'location' => 'Purok 1',
            'description' => $description, 'reported_at' => '2020-01-01T14:30',
        ]]);
        $this->post(route('imports.confirm', $import));
        $incident = EmergencyIncident::query()->sole();
        $this->assertSame($description, $incident->description);
        $this->assertSame('2020-01-01 06:30:00', $incident->reported_at->format('Y-m-d H:i:s'));
        $this->assertSame('open', $incident->status);
        $this->assertSame($staff->id, $incident->recorded_by);
        $this->assertSame('created', $incident->updates()->sole()->event_type);
    }

    public function test_health_import_encrypts_notes_and_keeps_follow_up_and_audit_behavior(): void
    {
        $staff = User::factory()->create(['role' => 'health']);
        $resident = Resident::factory()->create();
        $this->actingAs($staff);
        $import = $this->stage('health', [[
            'resident_id' => $resident->id, 'service_type' => 'consultation', 'visited_on' => '2020-01-01',
            'visit_notes' => '<script>private notes</script>', 'follow_up_on' => '2020-02-01',
        ]]);
        $this->assertSame('ready', $import->status);
        $this->get(route('imports.show', $import))->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>private notes</script>', false);
        $this->post(route('imports.confirm', $import));
        $record = HealthRecord::query()->sole();
        $this->assertSame('<script>private notes</script>', $record->visit_notes);
        $this->assertStringNotContainsString('private notes', $record->getRawOriginal('visit_notes'));
        $this->assertSame('pending', $record->follow_up_status);
        $this->assertSame($staff->id, $record->recorded_by);
        $this->assertDatabaseCount('health_record_updates', 1);
    }

    public function test_budget_and_ledger_imports_preserve_exact_money_and_audits(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $this->actingAs($staff);
        $budgetImport = $this->stage('budgets', [['name' => 'Health services', 'fiscal_year' => '2020', 'allocated_amount' => '100.10']]);
        $this->post(route('imports.confirm', $budgetImport));
        $budget = Budget::query()->sole();
        $this->assertSame(10010, $budget->allocated_cents);
        $this->assertSame($staff->id, $budget->recorded_by);
        $import = $this->stage('finance', [
            ['type' => 'expense', 'transaction_date' => '2020-01-01', 'amount' => '0.10', 'budget_name' => $budget->name, 'description' => 'Supplies'],
            ['type' => 'income', 'transaction_date' => '2020-01-01', 'amount' => '20.25', 'description' => 'Collections'],
        ]);
        $this->assertSame('ready', $import->status);
        $this->post(route('imports.confirm', $import));
        $this->assertSame(10, FinanceTransaction::query()->where('type', 'expense')->sole()->amount_cents);
        $this->assertSame(2025, FinanceTransaction::query()->where('type', 'income')->sole()->amount_cents);
        $this->assertDatabaseCount('finance_audit_logs', 3);
    }

    public function test_cumulative_expenses_and_changes_to_available_funds_block_the_whole_import(): void
    {
        $budget = Budget::factory()->create(['fiscal_year' => 2020, 'allocated_cents' => 1000]);
        $this->actingAs(User::factory()->create(['role' => 'finance']));
        $row = ['type' => 'expense', 'transaction_date' => '2020-01-01', 'amount' => '6.00', 'budget_name' => $budget->name, 'description' => 'First'];
        $invalid = $this->stage('finance', [$row, array_replace($row, ['description' => 'Second'])]);
        $this->assertSame('invalid', $invalid->status);
        $this->assertStringContainsString('remaining allocation', $invalid->errors[0]['message']);
        $this->post(route('imports.confirm', $invalid));
        $this->assertDatabaseCount('finance_transactions', 0);
        $ready = $this->stage('finance', [$row]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 500]);
        $this->post(route('imports.confirm', $ready));
        $this->assertSame('invalid', $ready->refresh()->status);
        $this->assertDatabaseCount('finance_transactions', 1);
    }

    public function test_expense_confirmation_rejects_a_replacement_budget_with_the_same_name_and_year(): void
    {
        $budget = Budget::factory()->create(['name' => 'Supplies', 'fiscal_year' => 2020, 'allocated_cents' => 10000]);
        $this->actingAs(User::factory()->create(['role' => 'finance']));
        $preview = $this->stage('finance', [[
            'type' => 'expense', 'transaction_date' => '2020-01-01', 'amount' => '20.00',
            'budget_name' => $budget->name, 'description' => 'Training materials',
        ]]);
        $this->assertSame('ready', $preview->status);
        $budget->update(['name' => 'Renamed supplies']);
        Budget::factory()->create(['name' => 'Supplies', 'fiscal_year' => 2020, 'allocated_cents' => 10000]);

        $this->post(route('imports.confirm', $preview))->assertRedirectToRoute('imports.show', $preview);

        $this->assertSame('invalid', $preview->refresh()->status);
        $this->assertStringContainsString('changed after preview', $preview->errors[0]['message']);
        $this->assertDatabaseCount('finance_transactions', 0);
    }

    #[DataProvider('invalidFinanceRows')]
    public function test_bad_ledger_data_cannot_be_confirmed(array $row): void
    {
        $this->actingAs(User::factory()->create(['role' => 'finance']));
        $import = $this->stage('finance', [array_replace(['type' => 'income', 'transaction_date' => '2020-01-01', 'amount' => '1.00', 'description' => 'Collection'], $row)]);
        $this->assertSame('invalid', $import->status);
        $this->post(route('imports.confirm', $import));
        $this->assertDatabaseCount('finance_transactions', 0);
    }

    public static function invalidFinanceRows(): array
    {
        return [
            'rounding' => [['amount' => '1.001']], 'comma' => [['amount' => '1,000.00']],
            'exponent' => [['amount' => '1e3']], 'zero' => [['amount' => '0']], 'negative' => [['amount' => '-1']],
            'unknown budget' => [['type' => 'expense', 'budget_name' => 'Missing']],
            'income with budget' => [['budget_name' => 'Forbidden']],
            'invalid date' => [['transaction_date' => '2020-02-30']],
            'future date' => [['transaction_date' => '9999-01-01']],
        ];
    }

    public function test_upload_size_missing_file_and_unknown_type_fail_cleanly(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('imports.store'), ['type' => 'households'])->assertSessionHasErrors('file');
        $this->post(route('imports.store'), ['type' => 'users', 'file' => $this->csv('households', [])])->assertSessionHasErrors('type');
        $this->post(route('imports.store'), ['type' => 'households', 'file' => UploadedFile::fake()->create('big.xlsx', 2049)])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('data_imports', 0);
        $this->get(route('imports.index'))->assertOk()->assertSee('Quick data import');
    }

    public function test_a_unique_conflict_during_confirmation_rolls_back_all_rows(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $import = $this->stage('households', [$this->household(), $this->household(['household_no' => 'HH-0003'])]);
        $dispatcher = DataImportItem::getEventDispatcher();
        DataImportItem::setEventDispatcher(clone $dispatcher);
        DataImportItem::creating(function (DataImportItem $item): void {
            $existing = DataImportItem::query()->first();
            if ($existing) {
                $item->fingerprint = $existing->fingerprint;
            }
        });
        try {
            $this->post(route('imports.confirm', $import))
                ->assertSessionHasErrors(['import' => 'A matching record was saved while you were reviewing this file. Nothing from this import was saved. Cancel and upload a corrected file.']);
        } finally {
            DataImportItem::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseCount('households', 0);
        $this->assertDatabaseCount('data_import_items', 0);
        $this->assertSame('ready', $import->refresh()->status);
    }

    public function test_a_failed_ledger_import_rolls_back_entries_and_audit_logs_together(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'finance']));
        $row = ['type' => 'income', 'transaction_date' => '2020-01-01', 'amount' => '10.00', 'description' => 'First'];
        $import = $this->stage('finance', [$row, array_replace($row, ['description' => 'Second'])]);
        $dispatcher = FinanceTransaction::getEventDispatcher();
        FinanceTransaction::setEventDispatcher(clone $dispatcher);
        FinanceTransaction::creating(function (FinanceTransaction $entry): void {
            if ($entry->description === 'Second') {
                throw new QueryException('sqlite', 'insert into finance_transactions', [], new \RuntimeException('Simulated failure'));
            }
        });
        try {
            $this->post(route('imports.confirm', $import))->assertSessionHasErrors('import');
        } finally {
            FinanceTransaction::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseCount('finance_transactions', 0);
        $this->assertDatabaseCount('finance_audit_logs', 0);
        $this->assertDatabaseCount('data_import_items', 0);
    }

    public function test_malformed_section_queries_fall_back_to_an_available_section(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'health']))
            ->get(route('imports.index', ['type' => ['unexpected']]))
            ->assertOk()->assertSee('Health visits spreadsheet');
    }
}
