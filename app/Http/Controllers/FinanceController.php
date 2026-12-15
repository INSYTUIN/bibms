<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\FinanceTransaction;
use App\RecordOrder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(Request $request): View
    {
        $budgetOrder = new RecordOrder([
            'name' => ['Budget name A–Z', ['name' => 'asc', 'id' => 'asc']],
            'allocation' => ['Highest allocation', ['allocated_cents' => 'desc', 'id' => 'asc']],
            'spending' => ['Highest posted spending', ['spent_cents' => 'desc', 'id' => 'asc']],
        ]);
        $ledgerOrder = new RecordOrder([
            'newest' => ['Newest transaction date', ['transaction_date' => 'desc', 'id' => 'desc']],
            'oldest' => ['Oldest transaction date', ['transaction_date' => 'asc', 'id' => 'asc']],
            'amount' => ['Highest amount', ['amount_cents' => 'desc', 'id' => 'desc']],
        ]);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:1900,9999'],
            'budget_sort' => ['nullable', $budgetOrder->rule()],
            'ledger_sort' => ['nullable', $ledgerOrder->rule()],
        ]);
        $year = (int) ($filters['year'] ?? now('Asia/Manila')->year);
        $allocated = (int) Budget::query()->where('fiscal_year', $year)->sum('allocated_cents');
        $collections = (int) FinanceTransaction::posted()->forYear($year)->where('type', 'income')->sum('amount_cents');
        $expenses = (int) FinanceTransaction::postedExpenses()->forYear($year)->sum('amount_cents');
        $available = $allocated - $expenses;
        $budgets = $budgetOrder->apply(Budget::query()->where('fiscal_year', $year)->withExpenseTotals(), $filters['budget_sort'] ?? null)->limit(8)->get();
        $entries = $ledgerOrder->apply(FinanceTransaction::query()->forYear($year)->with('budget'), $filters['ledger_sort'] ?? null)->limit(8)->get();

        return view('finance.index', compact('year', 'allocated', 'collections', 'expenses', 'available', 'budgets', 'entries', 'budgetOrder', 'ledgerOrder', 'filters'));
    }
}
