<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\FinanceTransaction;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FinanceTransactionTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function entryData(array $overrides = []): array
    {
        return array_replace([
            'entry_token' => (string) Str::uuid(), 'type' => 'income', 'transaction_date' => '2020-01-01',
            'amount' => '100.10', 'description' => 'Collection for community services.',
        ], $overrides);
    }

    #[DataProvider('financeRoles')]
    public function test_authorized_staff_can_post_collections_with_exact_amounts(string $role): void
    {
        $staff = User::factory()->create(['role' => $role]);

        $response = $this->actingAs($staff)->post(route('finance.transactions.store'), $this->entryData([
            'amount_cents' => 1, 'status' => 'voided', 'recorded_by' => 99999, 'id' => 99999,
            'party_name' => 'Resident payer', 'reference_no' => 'OR-0001', 'notes' => 'Collection notes.',
        ]));

        $entry = FinanceTransaction::query()->sole();
        $response->assertRedirectToRoute('finance.transactions.show', $entry);
        $this->assertSame(10010, $entry->amount_cents);
        $this->assertSame('posted', $entry->status);
        $this->assertSame($staff->id, $entry->recorded_by);
        $this->assertNull($entry->budget_id);
        $this->assertNotSame(99999, $entry->id);
        $this->assertSame('OR-0001', $entry->reference_no);
        $this->assertDatabaseCount('finance_audit_logs', 1);
        $this->assertSame(10010, $entry->auditLogs()->sole()->snapshot['amount_cents']);
    }

    public static function financeRoles(): array
    {
        return ['admin' => ['admin'], 'finance' => ['finance']];
    }

    public function test_collections_cannot_be_attached_to_expense_budgets(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create();

        $this->actingAs($staff)->post(route('finance.transactions.store'), $this->entryData(['budget_id' => $budget->id]))
            ->assertSessionHasErrors('budget_id');

        $this->assertDatabaseCount('finance_transactions', 0);
    }

    public function test_expenses_require_a_budget(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);

        $this->actingAs($staff)->post(route('finance.transactions.store'), $this->entryData(['type' => 'expense']))
            ->assertSessionHasErrors('budget_id');

        $this->assertDatabaseCount('finance_transactions', 0);
    }

    public function test_expenses_are_recorded_against_the_selected_allocation(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['fiscal_year' => 2020]);

        $this->actingAs($staff)->post(route('finance.transactions.store'), $this->entryData([
            'type' => 'expense', 'budget_id' => $budget->id, 'amount' => '0.10',
        ]))->assertSessionHasNoErrors();

        $entry = FinanceTransaction::query()->sole();
        $this->assertSame($budget->id, $entry->budget_id);
        $this->assertSame(10, $entry->amount_cents);
        $this->assertSame(10, (int) Budget::withExpenseTotals()->findOrFail($budget->id)->spent_cents);
    }

    public function test_expenses_cannot_exceed_the_remaining_budget(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['fiscal_year' => 2020, 'allocated_cents' => 100]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 90]);

        $this->actingAs($staff)->post(route('finance.transactions.store'), $this->entryData([
            'type' => 'expense', 'budget_id' => $budget->id, 'amount' => '0.11',
        ]))->assertSessionHasErrors(['amount' => 'This expense exceeds the remaining budget of ₱0.10.']);

        $this->assertDatabaseCount('finance_transactions', 1);
        $this->assertDatabaseCount('finance_audit_logs', 0);
    }

    public function test_an_expense_can_use_exactly_the_remaining_centavos(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['fiscal_year' => 2020, 'allocated_cents' => 100]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 90]);

        $this->actingAs($staff)->post(route('finance.transactions.store'), $this->entryData([
            'type' => 'expense', 'budget_id' => $budget->id, 'amount' => '0.10',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(100, (int) Budget::withExpenseTotals()->findOrFail($budget->id)->spent_cents);
    }

    public function test_expense_dates_must_match_the_budget_year(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['fiscal_year' => 2021]);

        $this->actingAs($staff)->post(route('finance.transactions.store'), $this->entryData([
            'type' => 'expense', 'budget_id' => $budget->id,
        ]))->assertSessionHasErrors('budget_id');

        $this->assertDatabaseCount('finance_transactions', 0);
    }

    #[DataProvider('invalidEntries')]
    public function test_invalid_entries_are_not_posted(string $field, mixed $value): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 08:00:00', 'UTC'));
        $staff = User::factory()->create(['role' => 'finance']);

        $this->actingAs($staff)->post(route('finance.transactions.store'), $this->entryData([$field => $value]))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('finance_transactions', 0);
        $this->assertDatabaseCount('finance_audit_logs', 0);
    }

    public static function invalidEntries(): array
    {
        return [
            'type' => ['type', 'invalid'], 'date required' => ['transaction_date', ''],
            'future date' => ['transaction_date', '2026-11-14'], 'invalid date' => ['transaction_date', '2026-02-30'],
            'amount required' => ['amount', ''], 'fractional centavos' => ['amount', '1.001'],
            'scientific notation' => ['amount', '1e3'], 'negative amount' => ['amount', '-1'],
            'zero amount' => ['amount', '0.00'], 'description required' => ['description', ''],
            'long description' => ['description', str_repeat('a', 256)],
            'long party name' => ['party_name', str_repeat('a', 151)],
            'long receipt reference' => ['reference_no', str_repeat('a', 101)],
            'long notes' => ['notes', str_repeat('a', 2001)],
            'missing token' => ['entry_token', ''], 'invalid token' => ['entry_token', 'invalid'],
        ];
    }

    public function test_repeated_submissions_post_an_expense_only_once(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['fiscal_year' => 2020, 'allocated_cents' => 10000]);
        $payload = $this->entryData(['type' => 'expense', 'budget_id' => $budget->id, 'amount' => '100.00']);

        $this->actingAs($staff)->post(route('finance.transactions.store'), $payload)->assertSessionHasNoErrors();
        $entry = FinanceTransaction::query()->sole();
        $this->post(route('finance.transactions.store'), $payload)
            ->assertRedirectToRoute('finance.transactions.show', $entry)
            ->assertSessionHas('success', 'This submission was already recorded. Showing the original entry.');

        $this->assertDatabaseCount('finance_transactions', 1);
        $this->assertDatabaseCount('finance_audit_logs', 1);
        $this->assertSame(10000, (int) Budget::withExpenseTotals()->findOrFail($budget->id)->spent_cents);
    }

    public function test_a_concurrent_unique_submission_conflict_returns_the_original_entry(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $payload = $this->entryData();
        $entry = FinanceTransaction::factory()->create([
            'entry_token' => $payload['entry_token'], 'recorded_by' => $staff->id,
            'amount_cents' => 10010, 'transaction_date' => $payload['transaction_date'],
            'description' => $payload['description'],
        ]);
        $database = DB::getFacadeRoot();
        DB::partialMock()->shouldReceive('transaction')->once()->andThrow(
            new UniqueConstraintViolationException('sqlite', 'insert into finance_transactions', [], new \PDOException('Duplicate entry token'))
        );

        try {
            $response = $this->actingAs($staff)->post(route('finance.transactions.store'), $payload);
        } finally {
            DB::swap($database);
        }

        $response->assertRedirectToRoute('finance.transactions.show', $entry);
        $this->assertDatabaseCount('finance_transactions', 1);
        $this->assertDatabaseCount('finance_audit_logs', 0);
    }

    public function test_reusing_a_token_for_different_details_does_not_create_another_entry(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $token = (string) Str::uuid();
        FinanceTransaction::factory()->create([
            'entry_token' => $token, 'recorded_by' => $staff->id, 'amount_cents' => 10010,
            'transaction_date' => '2020-01-01', 'description' => 'Collection for community services.',
        ]);

        $this->actingAs($staff)->post(route('finance.transactions.store'), $this->entryData([
            'entry_token' => $token, 'amount' => '200.00',
        ]))->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('finance_transactions', 1);
        $this->assertSame(10010, FinanceTransaction::query()->sole()->amount_cents);
    }

    public function test_voiding_an_expense_preserves_the_original_and_restores_budget_availability(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 08:00:00', 'UTC'));
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['fiscal_year' => 2020, 'allocated_cents' => 10000]);
        $entry = FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 1234]);
        $entry->logChange($staff, 'transaction_posted');

        $this->actingAs($staff)->post(route('finance.transactions.void', $entry), ['reason' => 'Incorrect amount; replacement to follow.'])
            ->assertRedirectToRoute('finance.transactions.show', $entry);

        $voided = $entry->fresh();
        $this->assertSame('voided', $voided->status);
        $this->assertSame(1234, $voided->amount_cents);
        $this->assertSame($staff->id, $voided->voided_by);
        $this->assertSame('2026-11-13 08:00:00', $voided->voided_at->format('Y-m-d H:i:s'));
        $this->assertSame('Incorrect amount; replacement to follow.', $voided->void_reason);
        $this->assertSame(0, (int) Budget::withExpenseTotals()->findOrFail($budget->id)->spent_cents);
        $this->assertSame(2, $entry->auditLogs()->count());
    }

    public function test_voided_entries_cannot_be_voided_again_or_have_their_reason_replaced(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $entry = FinanceTransaction::factory()->create([
            'status' => 'voided', 'void_reason' => 'Original reason.', 'voided_by' => $staff->id, 'voided_at' => now(),
        ]);

        $this->actingAs($staff)->post(route('finance.transactions.void', $entry), ['reason' => 'Different reason.'])
            ->assertSessionHasErrors('reason');

        $this->assertSame('Original reason.', $entry->fresh()->void_reason);
        $this->assertDatabaseCount('finance_audit_logs', 0);
    }

    public function test_voiding_requires_a_reason(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $entry = FinanceTransaction::factory()->create();

        $this->actingAs($staff)->post(route('finance.transactions.void', $entry), [])
            ->assertSessionHasErrors('reason');

        $this->assertSame('posted', $entry->fresh()->status);
    }

    #[DataProvider('unsupportedMutations')]
    public function test_posted_ledger_entries_cannot_be_edited_or_deleted(string $method): void
    {
        $staff = User::factory()->make(['role' => 'finance']);
        $entry = FinanceTransaction::factory()->create(['amount_cents' => 1234]);

        $this->actingAs($staff)->{$method}(route('finance.transactions.show', $entry), ['amount' => '1.00'])
            ->assertMethodNotAllowed();

        $this->assertSame(1234, $entry->fresh()->amount_cents);
    }

    public static function unsupportedMutations(): array
    {
        return ['put' => ['put'], 'patch' => ['patch'], 'delete' => ['delete']];
    }

    public function test_the_overview_uses_only_posted_entries_from_the_selected_year(): void
    {
        $this->travelTo(Carbon::parse('2027-01-02 00:00:00', 'UTC'));
        $staff = User::factory()->make(['role' => 'finance']);
        $budget = Budget::factory()->create(['fiscal_year' => 2026, 'allocated_cents' => 100000]);
        Budget::factory()->create(['fiscal_year' => 2025, 'allocated_cents' => 999999]);
        FinanceTransaction::factory()->create(['transaction_date' => '2026-01-01', 'amount_cents' => 10010]);
        FinanceTransaction::factory()->create(['transaction_date' => '2026-12-31', 'amount_cents' => 20]);
        FinanceTransaction::factory()->create(['transaction_date' => '2025-12-31', 'amount_cents' => 50000]);
        FinanceTransaction::factory()->create(['transaction_date' => '2026-01-01', 'amount_cents' => 99999, 'status' => 'voided']);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 10]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 20]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 10000, 'status' => 'voided']);

        $this->actingAs($staff)->get(route('finance.index', ['year' => 2026]))
            ->assertOk()->assertViewHas('allocated', 100000)
            ->assertViewHas('collections', 10030)->assertViewHas('expenses', 30)->assertViewHas('available', 99970)
            ->assertSeeText('₱999.70');
    }

    public function test_the_entry_form_preselects_an_expense_budget_and_has_a_submission_token(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);
        $budget = Budget::factory()->create();

        $this->actingAs($staff)->get(route('finance.transactions.create', ['budget_id' => $budget->id]))
            ->assertOk()->assertSee('value="expense" selected', false)
            ->assertSee('value="'.$budget->id.'" selected', false)
            ->assertSee('name="entry_token"', false);
    }

    public function test_ledger_search_status_year_and_type_filters_stay_combined(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);
        $entry = FinanceTransaction::factory()->create(['transaction_date' => '2026-01-01', 'description' => 'Permit collection']);
        FinanceTransaction::factory()->create(['transaction_date' => '2026-01-01', 'description' => 'Permit voided', 'status' => 'voided']);
        FinanceTransaction::factory()->create(['transaction_date' => '2025-01-01', 'description' => 'Permit old']);

        $this->actingAs($staff)->get(route('finance.transactions.index', [
            'q' => 'Permit', 'year' => 2026, 'type' => 'income', 'status' => 'posted',
        ]))->assertOk()->assertSeeText($entry->reference)->assertDontSeeText('Permit voided')->assertDontSeeText('Permit old')
            ->assertViewHas('entries', fn ($entries): bool => $entries->total() === 1);
    }

    public function test_ledger_references_can_be_searched(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);
        $entry = FinanceTransaction::factory()->create();
        FinanceTransaction::factory()->create();

        $this->actingAs($staff)->get(route('finance.transactions.index', ['q' => $entry->reference]))
            ->assertOk()->assertViewHas('entries', fn ($entries): bool => $entries->getCollection()->modelKeys() === [$entry->id]);
    }

    public function test_ledger_filters_are_preserved_in_pagination(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);
        FinanceTransaction::factory()->count(11)->create(['description' => 'Permit collection']);

        $this->actingAs($staff)->get(route('finance.transactions.index', ['q' => 'Permit', 'status' => 'posted']))
            ->assertOk()->assertViewHas('entries', fn ($entries): bool => $entries->count() === 10)
            ->assertSee('q=Permit&amp;status=posted&amp;page=2', false);
    }

    public function test_entry_details_and_audit_text_are_escaped(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $entry = FinanceTransaction::factory()->create([
            'description' => '<script>alert(1)</script>', 'party_name' => '<b>Payer</b>',
            'reference_no' => '<b>OR-1</b>', 'notes' => '<b>Entry notes</b>',
        ]);
        $entry->logChange($staff, 'transaction_posted');

        $response = $this->actingAs($staff)->get(route('finance.transactions.show', $entry));

        $response->assertOk();
        foreach ([$entry->description, $entry->party_name, $entry->reference_no, $entry->notes] as $value) {
            $response->assertSee($value)->assertDontSee($value, false);
        }
    }

    public function test_home_finance_totals_are_live_and_limited_to_the_current_year(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 08:00:00', 'UTC'));
        $staff = User::factory()->make(['role' => 'finance']);
        $budget = Budget::factory()->create(['fiscal_year' => 2026, 'allocated_cents' => 100000]);
        Budget::factory()->create(['fiscal_year' => 2025, 'allocated_cents' => 999999]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 12345]);

        $this->actingAs($staff)->get(route('home'))->assertOk()
            ->assertViewHas('financeAllocatedCents', 100000)->assertViewHas('financeAvailableCents', 87655)
            ->assertSeeText('₱1,000.00')->assertSeeTextInOrder(['Available budget', '₱876.55'])
            ->assertSee('href="'.route('finance.index').'"', false)
            ->assertSeeText('No upcoming activities scheduled.')
            ->assertDontSeeText('385');
    }

    public function test_health_staff_receive_no_finance_figures_or_links(): void
    {
        $staff = User::factory()->make(['role' => 'health']);
        Budget::factory()->create();

        $this->actingAs($staff)->get(route('home'))->assertOk()
            ->assertViewHas('financeAllocatedCents', null)
            ->assertDontSee('href="'.route('finance.index').'"', false);
    }

    public function test_missing_ledger_entries_return_not_found(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);

        $this->actingAs($staff)->get(route('finance.transactions.show', 99999))->assertNotFound();
    }
}
