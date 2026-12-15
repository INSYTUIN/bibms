@extends('layouts.dashboard')
@section('title', 'Budget allocations')
@section('breadcrumb', 'Budgets')
@section('content')
    <section class="dash-page-heading"><div><p class="dash-eyebrow">Barangay finance</p><h1>Budget allocations<span>.</span></h1><p class="dash-page-description">See allocations, posted spending, and available funds by program.</p></div><a class="dash-button dash-button-primary" href="{{ route('finance.budgets.create') }}">Create budget</a></section>
    @include('finance._nav')
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="dash-panel dash-filter-form" method="GET" action="{{ route('finance.budgets.index') }}" role="search" aria-label="Search budget allocations">
        <div><label class="form-label" for="budget-search">Budget name</label><input class="form-control" type="search" name="q" id="budget-search" value="{{ $search }}" maxlength="150"></div>
        <div><label class="form-label" for="budget-year">Year (optional)</label><input class="form-control" type="number" name="year" id="budget-year" min="1900" max="9999" value="{{ $year }}" placeholder="All years"></div>
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if (array_filter($filters))<a class="dash-button dash-button-secondary" href="{{ route('finance.budgets.index') }}">Clear filters</a>@endif
    </form>
    <x-delete-selection type="budgets" />
    <section class="dash-panel dash-register-panel">
        <div class="dash-register-summary"><strong>{{ number_format($budgets->total()) }}</strong> {{ $budgets->total() === 1 ? 'allocation' : 'allocations' }} listed</div>
        @include('finance._budget-table', ['deletable' => true])
        @if ($budgets->hasPages())<div class="dash-register-pagination">{{ $budgets->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection