@extends('layouts.dashboard')
@section('title', 'Finance ledger')
@section('breadcrumb', 'Finance ledger')
@section('content')
    <section class="dash-page-heading"><div><p class="dash-eyebrow">Barangay finance</p><h1>Finance ledger<span>.</span></h1><p class="dash-page-description">Collections, expenses, and their original references.</p></div><a class="dash-button dash-button-primary" href="{{ route('finance.transactions.create') }}">Record entry</a></section>
    @include('finance._nav')
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="dash-panel dash-filter-form" action="{{ route('finance.transactions.index') }}" method="GET" role="search" aria-label="Search finance ledger">
        <div><label class="form-label" for="ledger-search">Reference, description, or payer / payee</label><input class="form-control" type="search" id="ledger-search" name="q" value="{{ $search }}" maxlength="150"></div>
        <div><label class="form-label" for="ledger-year">Year (optional)</label><input class="form-control" type="number" id="ledger-year" name="year" min="1900" max="9999" value="{{ $filters['year'] ?? '' }}" placeholder="All years"></div>
        @foreach (['type' => ['Type', \App\Models\FinanceTransaction::TYPE_LABELS], 'status' => ['Status', \App\Models\FinanceTransaction::STATUS_LABELS]] as $field => [$label, $options])
            <div><label class="form-label" for="filter-{{ $field }}">{{ $label }}</label><select class="form-select" id="filter-{{ $field }}" name="{{ $field }}"><option value="">All</option>
                @foreach ($options as $value => $option)<option value="{{ $value }}" @selected(($filters[$field] ?? null) === $value)>{{ $option }}</option>@endforeach
            </select></div>
        @endforeach
        <div>
            <label class="form-label" for="ledger-budget">Budget</label>
            <select class="form-select" id="ledger-budget" name="budget_id">
                <option value="">All budgets</option>
                @foreach ($budgets as $budget)
                    <option value="{{ $budget->id }}" @selected((int) ($filters['budget_id'] ?? 0) === $budget->id)>{{ $budget->name }} · {{ $budget->fiscal_year }}{{ $budget->trashed() ? ' · Archived' : '' }}</option>
                @endforeach
            </select>
        </div>
        <x-record-date-filters :$filters label="Transaction date" />
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        <a class="dash-button dash-button-secondary" href="{{ route('finance.transactions.index') }}">Clear filters</a>
    </form>
    <x-delete-selection type="finance" />
    <section class="dash-panel dash-register-panel">
        <div class="dash-register-summary"><strong>{{ number_format($entries->total()) }}</strong> {{ $entries->total() === 1 ? 'entry' : 'entries' }} listed</div>
        @include('finance._entries', ['deletable' => true])
        @if ($entries->hasPages())<div class="dash-register-pagination">{{ $entries->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection