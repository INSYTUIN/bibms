@extends('layouts.dashboard')
@section('title', 'Emergency incidents')
@section('breadcrumb', 'Emergency')
@section('content')
    <section class="dash-page-heading" aria-labelledby="incidents-title">
        <div>
            <p class="dash-eyebrow">Emergency management</p>
            <h1 id="incidents-title">Incident register<span>.</span></h1>
            <p class="dash-page-description">Track reports, response actions, and resolutions in one place.</p>
        </div>
        <a class="dash-button dash-button-primary" href="{{ route('emergency.create') }}"><x-bibms-icon name="plus" /> Record incident</a>
    </section>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <section class="dash-metrics" aria-label="Live incident totals across all records">
        @foreach (\App\Models\EmergencyIncident::STATUS_LABELS as $value => $label)
            <article class="dash-metric-card">
                <div class="dash-metric-top"><span class="dash-metric-label">{{ $label }} incidents</span><span class="dash-status dash-status-{{ $value }}">{{ $label }}</span></div>
                <p class="dash-metric-value">{{ number_format($statusCounts[$value] ?? 0) }}</p>
                <a class="dash-metric-foot" href="{{ route('emergency.index', ['status' => $value]) }}">View {{ strtolower($label) }} incidents</a>
            </article>
        @endforeach
    </section>
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="dash-panel dash-filter-form" action="{{ route('emergency.index') }}" method="GET" role="search" aria-label="Search incidents">
        <div>
            <label class="form-label" for="incident-search">Search incidents</label>
            <input class="form-control" id="incident-search" name="q" type="search" maxlength="150" value="{{ $search }}" placeholder="Reference, title, location, or household">
        </div>
        <x-record-filter-select name="status" label="Status" :options="\App\Models\EmergencyIncident::STATUS_LABELS" :selected="$status" placeholder="All statuses" />
        <x-record-filter-select name="priority" label="Priority" :options="\App\Models\EmergencyIncident::PRIORITY_LABELS" :selected="$priority" placeholder="All priorities" />
        <x-record-filter-select name="category" label="Category" :options="\App\Models\EmergencyIncident::CATEGORY_LABELS" :selected="$filters['category'] ?? null" placeholder="All categories" />
        <x-record-filter-select name="purok_id" label="Purok" :options="$puroks" :selected="$filters['purok_id'] ?? null" placeholder="All puroks" />
        <x-record-date-filters :$filters label="Reported" />
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if (array_filter($filters, 'filled'))<a class="dash-button dash-button-secondary" href="{{ route('emergency.index') }}">Clear filters</a>@endif
    </form>
    <x-chart-disclosure title="Emergency charts" class="mb-4">
        <p class="text-muted small">Charts reflect the filters above. Purok counts use the household linked to each incident.</p>
        <div class="dash-insights-grid">
            <x-record-breakdown-chart title="Incidents by Purok" :counts="$purokCounts" />
            <x-record-breakdown-chart title="Incidents by category" :counts="$categoryCounts" :labels="\App\Models\EmergencyIncident::CATEGORY_LABELS" />
        </div>
    </x-chart-disclosure>
    <x-delete-selection type="emergency" />
    <section class="dash-panel dash-register-panel" aria-label="Incident records">
        <div class="dash-register-summary"><x-bibms-icon name="shield" /><span><strong>{{ number_format($incidents->total()) }}</strong> {{ $incidents->total() === 1 ? 'incident' : 'incidents' }} listed</span></div>
        @if ($incidents->isNotEmpty())
            <div class="table-responsive" role="region" aria-label="Incident records" tabindex="0">
                <table class="table dash-register-table">
                    <caption class="visually-hidden">Incident reference, title, location, priority, status, and reported time.</caption>
                    <thead><tr>@can('delete-records')<th scope="col" data-delete-for="delete-emergency" hidden>Select</th>@endcan<th scope="col">Incident</th><th scope="col">Location</th><th scope="col">Priority</th><th scope="col">Status</th><th scope="col">Reported at</th></tr></thead>
                    <tbody>
                        @foreach ($incidents as $incident)
                            <tr>
                                @can('delete-records')<td data-delete-for="delete-emergency" hidden><x-delete-choice type="emergency" :id="$incident->id" :label="$incident->reference" /></td>@endcan
                                <th scope="row">
                                    <a class="dash-record-link" href="{{ route('emergency.show', $incident) }}">{{ $incident->reference }}</a>
                                    <span class="dash-record-subtitle">{{ $incident->title }}</span>
                                </th>
                                <td>{{ $incident->location }}</td>
                                <td><span class="dash-status dash-priority-{{ $incident->priority }}">{{ $incident::PRIORITY_LABELS[$incident->priority] }}</span></td>
                                <td><span class="dash-status dash-status-{{ $incident->status }}">{{ $incident::STATUS_LABELS[$incident->status] }}</span></td>
                                <td>{{ $incident->reported_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="dash-empty-state">
                <span class="dash-empty-icon"><x-bibms-icon name="shield" /></span>
                <h2>{{ array_filter($filters, 'filled') || $incidents->currentPage() > 1 ? 'No matching incidents.' : 'No incidents recorded yet.' }}</h2>
                <p>Use Record incident to add a report, or adjust the search filters.</p>
            </div>
        @endif
        @if ($incidents->hasPages())<div class="dash-register-pagination">{{ $incidents->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection