<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Money;
use App\RecordOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class BudgetController extends Controller
{
    public function index(Request $request): View
    {
        $order = new RecordOrder([
            'year' => ['Newest fiscal year', ['fiscal_year' => 'desc', 'name' => 'asc', 'id' => 'asc']],
            'name' => ['Budget name A–Z', ['name' => 'asc', 'fiscal_year' => 'desc', 'id' => 'asc']],
            'highest_allocation' => ['Highest allocation', ['allocated_cents' => 'desc', 'id' => 'asc']],
            'highest_spending' => ['Highest posted spending', ['spent_cents' => 'desc', 'id' => 'asc']],
        ]);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:1900,9999'], 'q' => ['nullable', 'string', 'max:150'],
            'sort' => ['nullable', $order->rule()],
        ]);
        $year = $filters['year'] ?? null;
        $search = trim($filters['q'] ?? '');
        $query = Budget::query()->withExpenseTotals()
            ->when($year !== null, fn (Builder $query): Builder => $query->where('fiscal_year', $year))
            ->when($search !== '', fn (Builder $query): Builder => $query->whereLike('name', '%'.$search.'%'));
        $budgets = $order->apply($query, $filters['sort'] ?? null)->paginate(10)->withQueryString();

        return view('finance.budgets.index', compact('budgets', 'year', 'search', 'order', 'filters'));
    }

    public function create(): View
    {
        return view('finance.budgets.create', ['budget' => new Budget(['fiscal_year' => now('Asia/Manila')->year])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $budget = DB::transaction(function () use ($request, $data): Budget {
            $budget = new Budget(Arr::only($data, ['name', 'fiscal_year', 'notes']));
            $budget->allocated_cents = $data['allocated_cents'];
            $budget->recorded_by = $request->user()->id;
            $budget->updated_by = $request->user()->id;
            $budget->save();
            $budget->logChange($request->user(), 'budget_created');

            return $budget;
        });

        return redirect()->route('finance.budgets.show', $budget)->with('success', 'Budget allocation created successfully.');
    }

    public function show(Budget $budget): View
    {
        $budget = Budget::query()->withExpenseTotals()->with('recordedBy')->findOrFail($budget->id);
        $entries = $budget->transactions()->orderByDesc('transaction_date')->orderByDesc('id')->paginate(10, ['*'], 'entries_page')->withQueryString();
        $logs = $budget->auditLogs()->with('user')->latest('id')->paginate(10, ['*'], 'history_page')->withQueryString();

        return view('finance.budgets.show', compact('budget', 'entries', 'logs'));
    }

    public function edit(Budget $budget): View
    {
        return view('finance.budgets.edit', compact('budget'));
    }

    public function update(Request $request, Budget $budget): RedirectResponse
    {
        $data = $this->validatedData($request, $budget);
        DB::transaction(function () use ($request, $budget, $data): void {
            $record = Budget::query()->lockForUpdate()->findOrFail($budget->id);
            if ($record->version !== (int) $data['expected_version']) {
                throw ValidationException::withMessages(['expected_version' => 'This budget changed. Review the latest version before saving.']);
            }
            if ($record->fiscal_year !== (int) $data['fiscal_year'] && $record->transactions()->exists()) {
                throw ValidationException::withMessages(['fiscal_year' => 'The budget year cannot change after ledger entries have been recorded.']);
            }
            $spent = (int) $record->transactions()->postedExpenses()->sum('amount_cents');
            if ($data['allocated_cents'] < $spent) {
                throw ValidationException::withMessages(['allocated_amount' => 'The allocation cannot be less than posted expenses of '.Money::format($spent).'.']);
            }
            $record->fill(Arr::only($data, ['name', 'fiscal_year', 'notes']));
            $record->allocated_cents = $data['allocated_cents'];
            $record->updated_by = $request->user()->id;
            $record->version++;
            $record->save();
            $record->logChange($request->user(), 'budget_updated');
        }, 3);

        return redirect()->route('finance.budgets.show', $budget)->with('success', 'Budget allocation updated successfully.');
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request, ?Budget $budget = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:150', Rule::unique('budgets')->where('fiscal_year', $request->integer('fiscal_year'))->ignore($budget?->id)],
            'fiscal_year' => ['required', 'integer', 'between:1900,9999'],
            'allocated_amount' => ['required', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
        if ($budget !== null) {
            $rules['expected_version'] = ['required', 'integer', 'min:1'];
        }
        $data = $request->validate($rules);
        try {
            $data['allocated_cents'] = Money::parse($data['allocated_amount']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['allocated_amount' => $exception->getMessage()]);
        }

        return $data;
    }
}
