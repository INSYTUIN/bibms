@extends('layouts.dashboard')
@section('title', 'Health records')
@section('breadcrumb', 'Health services')
@section('content')
    <section class="dash-page-heading" aria-labelledby="health-title">
        <div><p class="dash-eyebrow">Community health</p><h1 id="health-title">Health records<span>.</span></h1><p class="dash-page-description">Resident visits, care records, and follow-up dates.</p></div>
        <a class="dash-button dash-button-primary" href="{{ route('health.create', $selectedResident ? ['resident_id' => $selectedResident->id] : []) }}"><x-bibms-icon name="plus" /> Record health visit</a>
    </section>
    <nav class="dash-subnav" aria-label="Health navigation"><a class="dash-button dash-button-primary" href="{{ route('health.index') }}">Health records</a><a class="dash-button dash-button-secondary" href="{{ route('appointments.index') }}">Appointment requests</a></nav>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <section class="dash-metrics" aria-label="Health totals across all records">
        @foreach (['Recorded visits' => [$recordCount, route('health.index')], 'Pending follow-ups' => [$pendingCount, route('health.index', ['follow_up' => 'pending'])], 'Overdue follow-ups' => [$overdueCount, route('health.index', ['follow_up' => 'overdue'])]] as $label => [$total, $link])
            <article class="dash-metric-card"><span class="dash-metric-label">{{ $label }}</span><p class="dash-metric-value">{{ number_format($total) }}</p><a class="dash-metric-foot" href="{{ $link }}">View records <x-bibms-icon name="arrow-right" /></a></article>
        @endforeach
    </section>
    @if ($selectedResident)<div class="alert alert-light border">Showing records for <strong>{{ $selectedResident->full_name }}</strong>. <a class="dash-record-link" href="{{ route('health.index') }}">View all residents</a></div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="dash-panel dash-filter-form" action="{{ route('health.index') }}" method="GET" role="search" aria-label="Search health records">
        @if ($selectedResident)<input type="hidden" name="resident_id" value="{{ $selectedResident->id }}">@endif
        <div><label class="form-label" for="health-search">Resident name or record reference</label><input class="form-control" type="search" id="health-search" name="q" value="{{ $search }}" maxlength="100" placeholder="Find a resident or HR reference"></div>
        <div>
            <label class="form-label" for="service-filter">Service type</label>
            <select class="form-select" id="service-filter" name="service_type"><option value="">All services</option>
                @foreach (\App\Models\HealthRecord::SERVICE_LABELS as $value => $label)<option value="{{ $value }}" @selected($serviceType === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="follow-up-filter">Follow-up</label>
            <select class="form-select" id="follow-up-filter" name="follow_up"><option value="">All follow-ups</option>
                @foreach (\App\Models\HealthRecord::FILTER_LABELS as $value => $label)<option value="{{ $value }}" @selected($followUp === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <x-record-filter-select name="purok_id" label="Purok" :options="$puroks" :selected="$filters['purok_id'] ?? null" placeholder="All puroks" />
        <x-record-date-filters :$filters label="Visit date" />
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if (array_filter($filters))<a class="dash-button dash-button-secondary" href="{{ route('health.index') }}">Clear filters</a>@endif
    </form>
    <x-chart-disclosure title="Health service charts" class="mb-4">
        <p class="text-muted small">Charts reflect the filters above. Purok counts use each resident’s current household.</p>
        <div class="dash-insights-grid">
            <x-record-breakdown-chart title="Visits by Purok" :counts="$purokCounts" />
            <x-record-breakdown-chart title="Visits by service" :counts="$serviceCounts" :labels="\App\Models\HealthRecord::SERVICE_LABELS" />
        </div>
    </x-chart-disclosure>
    <x-delete-selection type="health" />
    <section class="dash-panel dash-register-panel" aria-label="Health visit records">
        <div class="dash-register-summary"><x-bibms-icon name="heart" /><span><strong>{{ number_format($records->total()) }}</strong> {{ $records->total() === 1 ? 'visit' : 'visits' }} listed</span></div>
        @if ($records->isNotEmpty())
            <div class="table-responsive" role="region" aria-label="Health visit records" tabindex="0">
                <table class="table dash-register-table">
                    <caption class="visually-hidden">Health record references, residents, services, visit dates, and follow-up status.</caption>
                    <thead><tr>@can('delete-records')<th scope="col" data-delete-for="delete-health" hidden>Select</th>@endcan<th scope="col">Record</th><th scope="col">Resident</th><th scope="col">Service</th><th scope="col">Visit date</th><th scope="col">Follow-up</th></tr></thead>
                    <tbody>
                        @foreach ($records as $record)
                            <tr>
                                @can('delete-records')<td data-delete-for="delete-health" hidden><x-delete-choice type="health" :id="$record->id" :label="$record->reference" /></td>@endcan
                                <th scope="row"><a class="dash-record-link" href="{{ route('health.show', $record) }}">{{ $record->reference }}</a></th>
                                <td><a class="dash-record-link" href="{{ route('residents.show', $record->resident) }}">{{ $record->resident->full_name }}</a></td>
                                <td>{{ $record::SERVICE_LABELS[$record->service_type] }}</td>
                                <td>{{ $record->visited_on->format('M j, Y') }}</td>
                                <td>
                                    <span class="dash-status">{{ $record::FOLLOW_UP_LABELS[$record->follow_up_status] }}</span>
                                    @if ($record->follow_up_on)<span class="dash-record-subtitle">{{ $record->follow_up_on->format('M j, Y') }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="dash-empty-state"><span class="dash-empty-icon"><x-bibms-icon name="heart" /></span><h2>No health visits found.</h2><p>Record a resident visit or adjust your search filters.</p></div>
        @endif
        @if ($records->hasPages())<div class="dash-register-pagination">{{ $records->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection