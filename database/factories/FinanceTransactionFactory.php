<?php

namespace Database\Factories;

use App\Models\Budget;
use App\Models\FinanceTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<FinanceTransaction> */
class FinanceTransactionFactory extends Factory
{
    public function definition(): array
    {
        return ['entry_token' => (string) Str::uuid(), 'budget_id' => null, 'type' => 'income', 'transaction_date' => now('Asia/Manila')->toDateString(), 'amount_cents' => 10000, 'description' => 'Recorded collection.', 'party_name' => null, 'reference_no' => null, 'notes' => null, 'status' => 'posted', 'recorded_by' => null, 'voided_by' => null, 'voided_at' => null, 'void_reason' => null];
    }

    public function expense(Budget $budget): static
    {
        return $this->state(fn (): array => ['budget_id' => $budget->id, 'type' => 'expense', 'transaction_date' => sprintf('%04d-01-01', $budget->fiscal_year), 'description' => 'Recorded expense.']);
    }
}
