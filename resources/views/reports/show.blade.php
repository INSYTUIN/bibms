@extends('layouts.dashboard')

@section('title', $definition['title'])
@section('breadcrumb', 'Reports')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/bibms-reports.css') }}">
@endpush

@section('content')
    <header class="dash-page-heading">
        <div>
            <p class="dash-eyebrow">Barangay reports</p>
            <h1>{{ $definition['title'] }}<span>.</span></h1>
            <p class="dash-page-description">{{ $definition['description'] }}</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('reports.index') }}">All reports</a>
    </header>

    <form class="dash-filter-form report-filters" action="{{ route('reports.show', $report->type) }}" method="GET" aria-label="Report date range">
        <div>
            <label class="form-label" for="report-from">From ({{ $definition['date_label'] }})</label>
            <input class="form-control @error('from') is-invalid @enderror" id="report-from" name="from" type="date" min="1900-01-01" max="9999-12-31" value="{{ old('from', $report->from->toDateString()) }}" required>
            @error('from')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div>
            <label class="form-label" for="report-to">Through (inclusive)</label>
            <input class="form-control @error('to') is-invalid @enderror" id="report-to" name="to" type="date" min="1900-01-01" max="9999-12-31" value="{{ old('to', $report->to->toDateString()) }}" required>
            @error('to')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button class="dash-button dash-button-primary" type="submit">Apply dates</button>
        <a class="dash-button dash-button-secondary" href="{{ route('reports.show', $report->type) }}">This month</a>
    </form>

    <p class="report-period">{{ $report->from->format('M j, Y') }} – {{ $report->to->format('M j, Y') }} <span>· Asia/Manila</span></p>
    @include('reports._summary')
    <p class="report-note">{{ $definition['note'] }}</p>

    <section class="dash-panel dash-register-panel">
        <div class="report-results-heading">
            <p><strong>{{ number_format($records->total()) }}</strong> {{ $records->total() === 1 ? 'record' : 'records' }} in this period</p>
            <div class="dash-form-actions">
                <a class="dash-button dash-button-secondary" href="{{ route('reports.print', ['report' => $report->type, 'from' => $report->from->toDateString(), 'to' => $report->to->toDateString()]) }}">Print summary</a>
                <a class="dash-button dash-button-primary" href="{{ route('reports.export', ['report' => $report->type, 'from' => $report->from->toDateString(), 'to' => $report->to->toDateString()]) }}">Download CSV</a>
            </div>
        </div>
        @include('reports._table')
        @if ($records->hasPages())
            <div class="dash-register-pagination">{{ $records->links('pagination::bootstrap-5') }}</div>
        @endif
    </section>
    <p class="report-note">CSV downloads include every matching record. Printable summaries include up to 500 records. These reports show current records and statuses for the selected period.</p>
@endsection