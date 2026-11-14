<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\FinanceTransaction;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['year' => ['nullable', 'integer', 'between:1900,9999']]);
        $year = (int) ($filters['year'] ?? now('Asia/Manila')->year);
        $allocated = (int) Budget::query()->where('fiscal_year', $year)->sum('allocated_cents');
        $collections = (int) FinanceTransaction::posted()->forYear($year)->where('type', 'income')->sum('amount_cents');
        $expenses = (int) FinanceTransaction::postedExpenses()->forYear($year)->sum('amount_cents');
        $available = $allocated - $expenses;
        $budgets = Budget::query()->where('fiscal_year', $year)->withExpenseTotals()->orderBy('name')->limit(8)->get();
        $entries = FinanceTransaction::query()->forYear($year)->with('budget')->orderByDesc('transaction_date')->orderByDesc('id')->limit(8)->get();

        return view('finance.index', compact('year', 'allocated', 'collections', 'expenses', 'available', 'budgets', 'entries'));
    }
}
