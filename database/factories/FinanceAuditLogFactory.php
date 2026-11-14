<?php

namespace Database\Factories;

use App\Models\Budget;
use App\Models\FinanceAuditLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FinanceAuditLog> */
class FinanceAuditLogFactory extends Factory
{
    public function definition(): array
    {
        return ['budget_id' => Budget::factory(), 'finance_transaction_id' => null, 'user_id' => null, 'event_type' => 'budget_created', 'snapshot' => ['name' => 'Budget allocation', 'fiscal_year' => 2026, 'allocated_cents' => 1000000, 'notes' => null, 'version' => 1]];
    }
}
