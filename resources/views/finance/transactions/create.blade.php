@extends('layouts.dashboard')
@section('title', 'Record ledger entry')
@section('breadcrumb', 'Record ledger entry')
@section('content')
    <section class="dash-page-heading"><div><p class="dash-eyebrow">Barangay finance</p><h1>Record ledger entry<span>.</span></h1><p class="dash-page-description">Enter a collection or an expense in Philippine pesos.</p></div><a class="dash-button dash-button-secondary" href="{{ route('finance.transactions.index') }}">Finance ledger</a></section>
    <form class="dash-panel dash-household-form" action="{{ route('finance.transactions.store') }}" method="POST">
        @csrf
        <input type="hidden" name="entry_token" value="{{ $entryToken }}">
        @if ($errors->any())<div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>@endif
        <p class="dash-form-intro">Posted entries retain their original details. To correct an entry, void it with a reason and record a replacement.</p>
        <div class="dash-field-grid">
            <div><label class="form-label" for="type">Entry type</label><select class="form-select @error('type') is-invalid @enderror" id="type" name="type" required>
                @foreach (\App\Models\FinanceTransaction::TYPE_LABELS as $value => $label)<option value="{{ $value }}" @selected(old('type', $selectedBudgetId ? 'expense' : 'income') === $value)>{{ $label }}</option>@endforeach
            </select>@error('type')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div><label class="form-label" for="transaction_date">Transaction date (Manila)</label><input class="form-control @error('transaction_date') is-invalid @enderror" id="transaction_date" name="transaction_date" type="date" value="{{ old('transaction_date', now('Asia/Manila')->toDateString()) }}" max="{{ now('Asia/Manila')->toDateString() }}" required>@error('transaction_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div><label class="form-label" for="amount">Amount (₱)</label><input class="form-control @error('amount') is-invalid @enderror" id="amount" name="amount" inputmode="decimal" value="{{ old('amount') }}" placeholder="1000.00" maxlength="20" required aria-describedby="amount-help{{ $errors->has('amount') ? ' amount-error' : '' }}"><div class="form-text" id="amount-help">Use up to two decimal places, without commas.</div>@error('amount')<div class="invalid-feedback" id="amount-error">{{ $message }}</div>@enderror</div>
            <div data-expense-budget><label class="form-label" for="budget_id">Expense budget</label>
                <select class="form-select @error('budget_id') is-invalid @enderror" id="budget_id" name="budget_id" aria-describedby="budget-help{{ $errors->has('budget_id') ? ' budget-error' : '' }}">
                    <option value="">Select a budget for an expense</option>
                    @foreach ($budgets as $budget)<option value="{{ $budget->id }}" @selected((string) old('budget_id', $selectedBudgetId) === (string) $budget->id)>{{ $budget->fiscal_year }} · {{ $budget->name }} · {{ \App\Money::format($budget->allocated_cents - (int) $budget->spent_cents) }} available</option>@endforeach
                </select>
                <div class="form-text" id="budget-help">The expense date must fall within the budget year.</div>
                @error('budget_id')<div class="invalid-feedback" id="budget-error">{{ $message }}</div>@enderror
                @if ($budgets->isEmpty())<a class="dash-record-link" href="{{ route('finance.budgets.create') }}">Create a budget first</a>@endif
            </div>
            @foreach (['description' => ['Description / purpose', 255, true], 'party_name' => ['Payer / payee (optional)', 150, false], 'reference_no' => ['Receipt / voucher reference (optional)', 100, false]] as $field => [$label, $max, $required])
                <div @class(['dash-field-wide' => $field === 'description'])>
                    <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                    <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" value="{{ old($field) }}" maxlength="{{ $max }}" @required($required)
                           aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" @if ($errors->has($field)) aria-describedby="{{ $field }}-error" @endif>
                    @error($field)<div class="invalid-feedback" id="{{ $field }}-error">{{ $message }}</div>@enderror
                </div>
            @endforeach
            <div class="dash-field-wide"><label class="form-label" for="notes">Notes (optional)</label><textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="4" maxlength="2000">{{ old('notes') }}</textarea>@error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        </div>
        <div class="dash-form-actions"><button class="dash-button dash-button-primary" type="submit">Post entry</button><a class="dash-button dash-button-secondary" href="{{ route('finance.transactions.index') }}">Cancel</a></div>
    </form>
    <script src="{{ asset('js/bibms-finance.js') }}" defer></script>
@endsection