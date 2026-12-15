@extends('layouts.dashboard')
@section('title', 'Finance & budget')
@section('breadcrumb', 'Finance & budget')
@section('content')
    <section class="dash-page-heading" aria-labelledby="finance-title">
        <div><p class="dash-eyebrow">Barangay finance</p><h1 id="finance-title">Finance &amp; budget<span>.</span></h1><p class="dash-page-description">Budget allocations, collections, and expenses for {{ $year }}.</p></div>
        <a class="dash-button dash-button-primary" href="{{ route('finance.transactions.create') }}"><x-bibms-icon name="plus" /> Record ledger entry</a>
    </section>
    @include('finance._nav')
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="dash-panel dash-filter-form" method="GET" action="{{ route('finance.index') }}">
        <div><label class="form-label" for="finance-year">Budget year</label><input class="form-control" id="finance-year" name="year" type="number" min="1900" max="9999" value="{{ $year }}" required></div>
        <x-record-filter-select name="budget_sort" label="Sort budget allocations" :options="$budgetOrder->labels()" :selected="$filters['budget_sort'] ?? null" />
        <x-record-filter-select name="ledger_sort" label="Sort ledger entries" :options="$ledgerOrder->labels()" :selected="$filters['ledger_sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Apply</button>
    </form>
    <section class="dash-metrics" aria-label="Finance totals for the selected year">
        @foreach (['Allocated budget' => $allocated, 'Posted collections' => $collections, 'Posted expenses' => $expenses, 'Available budget' => $available] as $label => $amount)
            <article class="dash-metric-card"><span class="dash-metric-label">{{ $label }}</span><p class="dash-metric-value dash-finance-value">{{ \App\Money::format($amount) }}</p></article>
        @endforeach
    </section>
    <p class="dash-form-intro">Available budget is the allocation less posted expenses. Collections are tracked separately. Voided entries are excluded from posted totals.</p>
    <section class="dash-panel dash-register-panel" aria-label="Budget allocations">
        <div class="dash-register-summary"><strong>Budget allocations · {{ $year }}</strong><a class="dash-record-link ms-auto" href="{{ route('finance.budgets.create') }}">Create budget</a></div>
        @include('finance._budget-table')
        <div class="dash-register-summary"><a class="dash-record-link" href="{{ route('finance.budgets.index', ['year' => $year]) }}">View all allocations</a></div>
    </section>
    <section class="dash-panel dash-register-panel mt-4" aria-label="Ledger entries">
        <div class="dash-register-summary"><strong>Ledger entries · {{ $year }}</strong></div>
        @include('finance._entries')
        <div class="dash-register-summary"><a class="dash-record-link" href="{{ route('finance.transactions.index', ['year' => $year]) }}">Open full ledger</a></div>
    </section>
@endsection