<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\FinanceTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceTransactionVoidController extends Controller
{
    public function store(Request $request, FinanceTransaction $transaction): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $transaction, $data): void {
            if ($transaction->budget_id !== null) {
                Budget::query()->lockForUpdate()->findOrFail($transaction->budget_id);
            }
            $entry = FinanceTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            if ($entry->status === 'voided') {
                throw ValidationException::withMessages(['reason' => 'This entry has already been voided.']);
            }
            $entry->status = 'voided';
            $entry->voided_by = $request->user()->id;
            $entry->voided_at = now();
            $entry->void_reason = $data['reason'];
            $entry->save();
            $entry->logChange($request->user(), 'transaction_voided');
        }, 3);

        return redirect()->route('finance.transactions.show', $transaction)->with('success', 'Entry voided. The original entry remains in the ledger.');
    }
}
