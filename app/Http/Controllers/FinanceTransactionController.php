<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\FinanceTransaction;
use App\Money;
use App\RecordDateRange;
use App\RecordOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class FinanceTransactionController extends Controller
{
    public function index(Request $request): View
    {
        $order = new RecordOrder([
            'newest' => ['Newest transaction date', ['transaction_date' => 'desc', 'id' => 'desc']],
            'oldest' => ['Oldest transaction date', ['transaction_date' => 'asc', 'id' => 'asc']],
            'highest_amount' => ['Highest amount', ['amount_cents' => 'desc', 'id' => 'desc']],
            'lowest_amount' => ['Lowest amount', ['amount_cents' => 'asc', 'id' => 'asc']],
        ]);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'], 'year' => ['nullable', 'integer', 'between:1900,9999'],
            'type' => ['nullable', Rule::in(array_keys(FinanceTransaction::TYPE_LABELS))],
            'status' => ['nullable', Rule::in(array_keys(FinanceTransaction::STATUS_LABELS))],
            'budget_id' => ['nullable', 'integer', 'exists:budgets,id'],
            'sort' => ['nullable', $order->rule()],
            ...RecordDateRange::rules($request),
        ]);
        $query = FinanceTransaction::query()->with('budget');
        $search = trim($filters['q'] ?? '');
        foreach (['type', 'status', 'budget_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['year'])) {
            $query->forYear((int) $filters['year']);
        }
        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query->whereLike('description', '%'.$search.'%')->orWhereLike('party_name', '%'.$search.'%')->orWhereLike('reference_no', '%'.$search.'%');
                if (preg_match('/^FT-(\d+)$/i', $search, $matches)) {
                    $query->orWhereKey((int) $matches[1]);
                }
            });
        }
        RecordDateRange::apply($query, 'transaction_date', $filters);
        $entries = $order->apply($query, $filters['sort'] ?? null)->paginate(10)->withQueryString();
        $budgets = Budget::withTrashed()->orderByDesc('fiscal_year')->orderBy('name')->get(['id', 'name', 'fiscal_year', 'deleted_at']);

        return view('finance.transactions.index', compact('entries', 'search', 'filters', 'order', 'budgets'));
    }

    public function create(Request $request): View
    {
        $selection = $request->validate(['budget_id' => ['nullable', 'integer', 'exists:budgets,id']]);
        $budgets = Budget::query()->withExpenseTotals()->orderByDesc('fiscal_year')->orderBy('name')->get();
        $selectedBudgetId = $selection['budget_id'] ?? null;

        $entryToken = (string) Str::uuid();

        return view('finance.transactions.create', compact('budgets', 'selectedBudgetId', 'entryToken'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(FinanceTransaction::TYPE_LABELS))],
            'transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'entry_token' => ['required', 'uuid'],
            'amount' => ['required', 'string', 'max:20'],
            'budget_id' => [$request->input('type') === 'expense' ? 'required' : 'nullable', 'integer', 'exists:budgets,id'],
            'description' => ['required', 'string', 'max:255'],
            'party_name' => ['nullable', 'string', 'max:150'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['budget_id' => 'budget']);
        try {
            $cents = Money::parse($data['amount']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['amount' => $exception->getMessage()]);
        }
        if ($data['type'] === 'income' && ! empty($data['budget_id'])) {
            throw ValidationException::withMessages(['budget_id' => 'Budget allocations apply to expenses. Leave the budget blank for a collection.']);
        }

        try {
            $transaction = DB::transaction(function () use ($request, $data, $cents): FinanceTransaction {
                $budget = null;
                if ($data['type'] === 'expense') {
                    $budget = Budget::query()->lockForUpdate()->findOrFail($data['budget_id']);
                }
                $existing = FinanceTransaction::query()->where('entry_token', $data['entry_token'])->lockForUpdate()->first();
                if ($existing !== null) {
                    if (! $this->matchesSubmission($existing, $request, $data, $cents)) {
                        throw ValidationException::withMessages(['amount' => 'This form has already been used for another entry. Open a new entry form.']);
                    }

                    return $existing;
                }
                if ($budget !== null) {
                    if ($budget->fiscal_year !== (int) substr($data['transaction_date'], 0, 4)) {
                        throw ValidationException::withMessages(['budget_id' => 'The expense date must fall within the selected budget year.']);
                    }
                    $spent = (int) $budget->transactions()->postedExpenses()->sum('amount_cents');
                    if ($cents > $budget->allocated_cents - $spent) {
                        throw ValidationException::withMessages(['amount' => 'This expense exceeds the remaining budget of '.Money::format($budget->allocated_cents - $spent).'.']);
                    }
                }
                $entry = new FinanceTransaction(Arr::except($data, ['amount', 'budget_id', 'entry_token']));
                $entry->entry_token = $data['entry_token'];
                $entry->budget_id = $budget?->id;
                $entry->amount_cents = $cents;
                $entry->recorded_by = $request->user()->id;
                $entry->save();
                $entry->logChange($request->user(), 'transaction_posted');

                return $entry;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = FinanceTransaction::query()->where('entry_token', $data['entry_token'])->first();
            if ($existing === null) {
                throw $exception;
            }
            if (! $this->matchesSubmission($existing, $request, $data, $cents)) {
                throw ValidationException::withMessages(['amount' => 'This form has already been used for another entry. Open a new entry form.']);
            }
            $transaction = $existing;
        }

        return redirect()->route('finance.transactions.show', $transaction)->with('success', $transaction->wasRecentlyCreated ? 'Ledger entry posted successfully.' : 'This submission was already recorded. Showing the original entry.');
    }

    /** @param array<string, mixed> $data */
    private function matchesSubmission(FinanceTransaction $entry, Request $request, array $data, int $cents): bool
    {
        return $entry->recorded_by === $request->user()->id
            && $entry->amount_cents === $cents && $entry->type === $data['type']
            && ($entry->budget_id === null ? null : (int) $entry->budget_id) === (isset($data['budget_id']) ? (int) $data['budget_id'] : null)
            && $entry->transaction_date->toDateString() === $data['transaction_date']
            && $entry->description === $data['description']
            && $entry->party_name === ($data['party_name'] ?? null)
            && $entry->reference_no === ($data['reference_no'] ?? null)
            && $entry->notes === ($data['notes'] ?? null);
    }

    public function show(FinanceTransaction $transaction): View
    {
        $transaction->load(['budget', 'recordedBy', 'voidedBy']);
        $logs = $transaction->auditLogs()->with('user')->latest('id')->get();

        return view('finance.transactions.show', compact('transaction', 'logs'));
    }
}
