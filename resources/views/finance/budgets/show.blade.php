@extends('layouts.dashboard')
@section('title', $budget->name)
@section('breadcrumb', 'Budget details')
@section('content')
    <section class="dash-page-heading"><div><p class="dash-eyebrow">Budget year {{ $budget->fiscal_year }}</p><h1>{{ $budget->name }}</h1><p class="dash-page-description">Recorded by {{ $budget->recordedBy?->name ?? 'Staff account unavailable' }}.</p></div><a class="dash-button dash-button-secondary" href="{{ route('finance.budgets.edit', $budget) }}">Edit allocation</a></section>
    @include('finance._nav')
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <section class="dash-metrics" aria-label="Budget totals">
        @foreach (['Allocated amount' => $budget->allocated_cents, 'Posted expenses' => (int) $budget->spent_cents, 'Available budget' => $budget->allocated_cents - (int) $budget->spent_cents] as $label => $amount)
            <article class="dash-metric-card"><span class="dash-metric-label">{{ $label }}</span><p class="dash-metric-value dash-finance-value">{{ \App\Money::format($amount) }}</p></article>
        @endforeach
    </section>
    @if ($budget->notes)<section class="dash-panel mb-4" aria-label="Budget notes"><p class="dash-record-prose">{{ $budget->notes }}</p></section>@endif
    <section class="dash-panel dash-register-panel">
        <div class="dash-register-summary"><strong>Budget ledger</strong><a class="dash-record-link ms-auto" href="{{ route('finance.transactions.create', ['budget_id' => $budget->id]) }}">Record expense</a></div>
        @include('finance._entries')
        @if ($entries->hasPages())<div class="dash-register-pagination">{{ $entries->links('pagination::bootstrap-5') }}</div>@endif
    </section>
    <section class="dash-panel mt-4"><div class="dash-panel-heading"><h2>Change history</h2></div>@include('finance._history'){{ $logs->links('pagination::bootstrap-5') }}</section>
    <div class="mt-4"><x-delete-single type="budgets" :id="$budget->id" label="budget" /></div>
@endsection