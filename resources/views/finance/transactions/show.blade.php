@extends('layouts.dashboard')
@section('title', $transaction->reference)
@section('breadcrumb', 'Ledger entry')
@section('content')
    <section class="dash-page-heading"><div><p class="dash-eyebrow">{{ $transaction->reference }} · {{ $transaction::TYPE_LABELS[$transaction->type] }}</p><h1>{{ \App\Money::format($transaction->amount_cents) }}</h1><p class="dash-page-description">{{ $transaction->description }}</p></div><span class="dash-status">{{ $transaction::STATUS_LABELS[$transaction->status] }}</span></section>
    @include('finance._nav')
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="dash-insights-grid">
        <section class="dash-panel">
            <div class="dash-panel-heading"><h2>Entry details</h2></div>
            <dl class="dash-profile-details">
                <div><dt>Date</dt><dd>{{ $transaction->transaction_date->format('F j, Y') }}</dd></div>
                <div><dt>Payer / payee</dt><dd>{{ $transaction->party_name ?? 'Not recorded' }}</dd></div>
                <div><dt>Receipt / voucher reference</dt><dd>{{ $transaction->reference_no ?? 'Not recorded' }}</dd></div>
                <div><dt>Budget</dt><dd>@if ($transaction->budget)<a class="dash-record-link" href="{{ route('finance.budgets.show', $transaction->budget) }}">{{ $transaction->budget->name }} · {{ $transaction->budget->fiscal_year }}</a>@else Not applicable for a collection @endif</dd></div>
                <div><dt>Recorded by</dt><dd>{{ $transaction->recordedBy?->name ?? 'Staff account unavailable' }}</dd></div>
                @if ($transaction->notes)<div><dt>Notes</dt><dd class="dash-record-prose">{{ $transaction->notes }}</dd></div>@endif
            </dl>
        </section>
        <section class="dash-panel">
            @if ($transaction->status === 'posted')
                <div class="dash-panel-heading"><h2>Void an incorrect entry</h2></div>
                <p class="dash-form-intro mt-3">Voiding excludes this entry from posted totals. For an expense, its amount becomes available in the budget again. The original entry and reason remain recorded.</p>
                <form action="{{ route('finance.transactions.void', $transaction) }}" method="POST">
                    @csrf
                    <label class="form-label" for="reason">Reason for voiding</label>
                    <textarea class="form-control @error('reason') is-invalid @enderror" id="reason" name="reason" rows="4" maxlength="2000" required aria-invalid="{{ $errors->has('reason') ? 'true' : 'false' }}" @if ($errors->has('reason')) aria-describedby="reason-error" @endif>{{ old('reason') }}</textarea>
                    @error('reason')<div class="invalid-feedback" id="reason-error">{{ $message }}</div>@enderror
                    <button class="dash-button dash-button-danger mt-3" type="submit">Void entry</button>
                </form>
            @else
                <div class="dash-panel-heading"><h2>Void details</h2></div>
                <dl class="dash-profile-details">
                    <div><dt>Voided by</dt><dd>{{ $transaction->voidedBy?->name ?? 'Staff account unavailable' }}</dd></div>
                    <div><dt>Voided (Manila)</dt><dd>{{ $transaction->voided_at?->timezone('Asia/Manila')->format('F j, Y · g:i A') }}</dd></div>
                    <div><dt>Reason</dt><dd class="dash-record-prose">{{ $transaction->void_reason }}</dd></div>
                </dl>
                <a class="dash-button dash-button-secondary mt-4" href="{{ route('finance.transactions.create') }}">Record replacement entry</a>
            @endif
        </section>
    </div>
    <section class="dash-panel mt-4"><div class="dash-panel-heading"><h2>Entry history</h2></div>@include('finance._history')</section>
    <div class="mt-4"><x-delete-single type="finance" :id="$transaction->id" label="ledger entry" /></div>
@endsection