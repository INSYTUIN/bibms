<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\FinanceTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BudgetTest extends TestCase
{
    use LazilyRefreshDatabase;

    public static function endpoints(): array
    {
        return [
            'overview' => ['get', 'finance.index', []],
            'budgets' => ['get', 'finance.budgets.index', []],
            'new budget' => ['get', 'finance.budgets.create', []],
            'save budget' => ['post', 'finance.budgets.store', []],
            'budget details' => ['get', 'finance.budgets.show', ['budget']],
            'edit budget' => ['get', 'finance.budgets.edit', ['budget']],
            'update budget' => ['put', 'finance.budgets.update', ['budget']],
            'ledger' => ['get', 'finance.transactions.index', []],
            'new entry' => ['get', 'finance.transactions.create', []],
            'post entry' => ['post', 'finance.transactions.store', []],
            'entry details' => ['get', 'finance.transactions.show', ['transaction']],
            'void entry' => ['post', 'finance.transactions.void', ['transaction']],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_finance_endpoints_require_login(string $method, string $name, array $parameters): void
    {
        $this->{$method}(route($name, array_fill_keys($parameters, 1)))->assertRedirectToRoute('login');
    }

    #[DataProvider('forbiddenEndpoints')]
    public function test_other_roles_cannot_read_or_change_finance_records(string $role, string $method, string $name, array $parameters): void
    {
        $staff = User::factory()->make(['role' => $role]);
        $budget = Budget::factory()->create(['name' => 'Original allocation']);
        $entry = FinanceTransaction::factory()->create(['description' => 'Original collection']);
        $params = [];
        foreach ($parameters as $parameter) {
            $params[$parameter] = $parameter === 'budget' ? $budget : $entry;
        }

        $this->actingAs($staff)->{$method}(route($name, $params), ['name' => 'Changed'])
            ->assertForbidden()->assertDontSee('Original collection');

        $this->assertSame('Original allocation', $budget->fresh()->name);
        $this->assertSame('posted', $entry->fresh()->status);
        $this->assertDatabaseCount('budgets', 1);
        $this->assertDatabaseCount('finance_transactions', 1);
        $this->assertDatabaseCount('finance_audit_logs', 0);
    }

    public static function forbiddenEndpoints(): array
    {
        $cases = [];
        foreach (['emergency', 'health', 'pending', 'unknown'] as $role) {
            foreach (self::endpoints() as $label => $parameters) {
                $cases[$role.' '.$label] = [$role, ...$parameters];
            }
        }

        return $cases;
    }

    #[DataProvider('authorizedRoles')]
    public function test_admins_and_finance_staff_can_create_allocations(string $role): void
    {
        $staff = User::factory()->create(['role' => $role]);

        $response = $this->actingAs($staff)->post(route('finance.budgets.store'), [
            'name' => 'Community programs', 'fiscal_year' => 2026, 'allocated_amount' => '12345.67',
            'notes' => 'Program allocation.', 'allocated_cents' => 1, 'recorded_by' => 99999, 'id' => 99999,
        ]);

        $budget = Budget::query()->sole();
        $response->assertRedirectToRoute('finance.budgets.show', $budget)
            ->assertSessionHas('success', 'Budget allocation created successfully.');
        $this->assertSame(1234567, $budget->allocated_cents);
        $this->assertSame($staff->id, $budget->recorded_by);
        $this->assertSame(1, $budget->version);
        $this->assertNotSame(99999, $budget->id);
        $log = $budget->auditLogs()->sole();
        $this->assertSame('budget_created', $log->event_type);
        $this->assertSame(1234567, $log->snapshot['allocated_cents']);
        $this->assertSame($staff->id, $log->user_id);
    }

    public static function authorizedRoles(): array
    {
        return ['admin' => ['admin'], 'finance' => ['finance']];
    }

    public function test_required_budget_fields_are_validated(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);

        $this->actingAs($staff)->post(route('finance.budgets.store'), [])
            ->assertSessionHasErrors(['name', 'fiscal_year', 'allocated_amount']);

        $this->assertDatabaseCount('budgets', 0);
    }

    public function test_invalid_decimal_allocations_are_rejected(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);

        $this->actingAs($staff)->post(route('finance.budgets.store'), [
            'name' => 'Program', 'fiscal_year' => 2026, 'allocated_amount' => '1.005',
        ])->assertSessionHasErrors('allocated_amount');

        $this->assertDatabaseCount('budgets', 0);
        $this->assertDatabaseCount('finance_audit_logs', 0);
    }

    public function test_budget_names_are_unique_within_a_year(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        Budget::factory()->create(['name' => 'Program', 'fiscal_year' => 2026]);

        $this->actingAs($staff)->post(route('finance.budgets.store'), [
            'name' => 'Program', 'fiscal_year' => 2026, 'allocated_amount' => '1000.00',
        ])->assertSessionHasErrors('name');

        $this->assertDatabaseCount('budgets', 1);
    }

    public function test_the_same_program_can_have_allocations_in_different_years(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        Budget::factory()->create(['name' => 'Program', 'fiscal_year' => 2025]);

        $this->actingAs($staff)->post(route('finance.budgets.store'), [
            'name' => 'Program', 'fiscal_year' => 2026, 'allocated_amount' => '1000.00',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('budgets', 2);
    }

    public function test_an_allocation_can_be_updated_with_a_preserved_history(): void
    {
        $author = User::factory()->create(['role' => 'finance']);
        $editor = User::factory()->create(['role' => 'admin']);
        $budget = Budget::factory()->create(['name' => 'Program', 'recorded_by' => $author->id]);
        $budget->logChange($author, 'budget_created');

        $this->actingAs($editor)->put(route('finance.budgets.update', $budget), [
            'name' => 'Program', 'fiscal_year' => $budget->fiscal_year,
            'allocated_amount' => '15000.01', 'expected_version' => 1, 'recorded_by' => $editor->id,
        ])->assertRedirectToRoute('finance.budgets.show', $budget);

        $this->assertSame(1500001, $budget->fresh()->allocated_cents);
        $this->assertSame($author->id, $budget->fresh()->recorded_by);
        $this->assertSame($editor->id, $budget->fresh()->updated_by);
        $this->assertSame(2, $budget->fresh()->version);
        $this->assertSame(2, $budget->auditLogs()->count());
        $this->assertSame(1000000, $budget->auditLogs()->oldest('id')->first()->snapshot['allocated_cents']);
    }

    public function test_allocations_cannot_be_reduced_below_posted_expenses(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['allocated_cents' => 100000]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 80000]);

        $this->actingAs($staff)->put(route('finance.budgets.update', $budget), [
            'name' => $budget->name, 'fiscal_year' => $budget->fiscal_year,
            'allocated_amount' => '799.99', 'expected_version' => 1,
        ])->assertSessionHasErrors(['allocated_amount' => 'The allocation cannot be less than posted expenses of ₱800.00.']);

        $this->assertSame(100000, $budget->fresh()->allocated_cents);
        $this->assertDatabaseCount('finance_audit_logs', 0);
    }

    public function test_budget_years_cannot_change_after_entries_have_been_recorded(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['fiscal_year' => 2025]);
        FinanceTransaction::factory()->expense($budget)->create();

        $this->actingAs($staff)->put(route('finance.budgets.update', $budget), [
            'name' => $budget->name, 'fiscal_year' => 2026, 'allocated_amount' => '10000.00', 'expected_version' => 1,
        ])->assertSessionHasErrors('fiscal_year');

        $this->assertSame(2025, $budget->fresh()->fiscal_year);
    }

    public function test_stale_budget_edits_are_rejected(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['version' => 2]);

        $this->actingAs($staff)->put(route('finance.budgets.update', $budget), [
            'name' => $budget->name, 'fiscal_year' => $budget->fiscal_year, 'allocated_amount' => '1.00', 'expected_version' => 1,
        ])->assertSessionHasErrors('expected_version');

        $this->assertSame(1000000, $budget->fresh()->allocated_cents);
    }

    public function test_budget_details_calculate_posted_expenses_and_show_voided_history(): void
    {
        $staff = User::factory()->create(['role' => 'finance']);
        $budget = Budget::factory()->create(['allocated_cents' => 100000]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 12345]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 54321, 'status' => 'voided']);
        $budget->logChange($staff, 'budget_created');

        $this->actingAs($staff)->get(route('finance.budgets.show', $budget))
            ->assertOk()->assertSeeText('₱123.45')->assertSeeText('₱876.55')
            ->assertSeeText('Voided')->assertSeeText('Change history')
            ->assertSeeText($staff->name);
    }

    public function test_budget_form_and_edit_form_render_money_as_decimal_strings(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);
        $budget = Budget::factory()->create(['allocated_cents' => 123456]);

        $this->actingAs($staff)->get(route('finance.budgets.edit', $budget))
            ->assertOk()->assertSee('value="1234.56"', false)->assertSee('name="expected_version" value="1"', false);
    }

    public function test_budget_search_and_year_filters_remain_combined(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);
        Budget::factory()->create(['name' => 'Health program', 'fiscal_year' => 2026]);
        Budget::factory()->create(['name' => 'Health prior year', 'fiscal_year' => 2025]);
        Budget::factory()->create(['name' => 'Road program', 'fiscal_year' => 2026]);

        $this->actingAs($staff)->get(route('finance.budgets.index', ['q' => 'Health', 'year' => 2026]))
            ->assertOk()->assertSeeText('Health program')->assertDontSeeText('Health prior year')->assertDontSeeText('Road program');
    }

    public function test_budget_lists_are_paginated(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);
        Budget::factory()->count(11)->create(['fiscal_year' => 2026]);

        $this->actingAs($staff)->get(route('finance.budgets.index', ['year' => 2026]))
            ->assertOk()->assertViewHas('budgets', fn ($budgets): bool => $budgets->count() === 10)
            ->assertSee('year=2026&amp;page=2', false);
    }

    public function test_budget_names_and_notes_are_escaped(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);
        $budget = Budget::factory()->create(['name' => '<script>alert(1)</script>', 'notes' => '<b>Budget notes</b>']);

        $this->actingAs($staff)->get(route('finance.budgets.show', $budget))
            ->assertOk()->assertSee($budget->name)->assertDontSee($budget->name, false)
            ->assertSee($budget->notes)->assertDontSee($budget->notes, false);
    }

    public function test_missing_budgets_return_not_found(): void
    {
        $staff = User::factory()->make(['role' => 'finance']);

        $this->actingAs($staff)->get(route('finance.budgets.show', 99999))->assertNotFound();
    }
}
