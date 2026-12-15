@extends('layouts.dashboard')
@section('title', 'Evacuations')
@section('breadcrumb', 'Barangay Operations / Evacuations')
@section('content')
    <header class="dash-page-heading">
        <div><h1>Evacuations<span>.</span></h1><p class="dash-page-description">Manage evacuation centers and track arrivals, departures, and occupancy.</p></div>
        <div class="d-flex flex-wrap gap-2">
            <a class="dash-button dash-button-secondary" href="{{ route('reports.show', 'evacuations') }}">Evacuation report</a>
            <a class="dash-button dash-button-primary" href="{{ route('evacuations.create') }}"><x-bibms-icon name="plus" /> Add center</a>
        </div>
    </header>

    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @include('evacuations._chart')

    <form class="dash-panel dash-filter-form mt-4" method="GET" action="{{ route('evacuations.index') }}" role="search" aria-label="Search evacuation centers">
        <div>
            <label class="form-label" for="center-search">Center name, ID, or location</label>
            <input class="form-control" id="center-search" name="q" type="search" maxlength="150" value="{{ $search }}">
        </div>
        <x-record-filter-select name="status" label="Center status" :options="['open' => 'Open for check-in', 'closed' => 'Closed to arrivals']" :selected="$filters['status'] ?? null" placeholder="All statuses" />
        <x-record-filter-select name="occupancy" label="Occupancy" :options="['occupied' => 'With evacuees inside', 'empty' => 'Empty centers']" :selected="$filters['occupancy'] ?? null" placeholder="All centers" />
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if (array_filter($filters))<a class="dash-button dash-button-secondary" href="{{ route('evacuations.index') }}">Clear filters</a>@endif
    </form>

    <section class="dash-panel dash-register-panel mt-4" aria-label="Evacuation centers">
        <div class="dash-register-summary"><x-bibms-icon name="household" /> {{ number_format($centers->total()) }} {{ array_filter($filters) ? 'matching centers' : 'registered centers' }}</div>
        @if ($centers->isNotEmpty())
            <div class="table-responsive" role="region" aria-label="Center register" tabindex="0">
                <table class="table dash-register-table">
                    <thead><tr><th scope="col">Center</th><th scope="col">Status</th><th scope="col">Evacuees inside</th><th scope="col">Capacity</th><th scope="col">Location</th></tr></thead>
                    <tbody>
                        @foreach ($centers as $center)
                            <tr>
                                <th scope="row"><a class="dash-record-link" href="{{ route('evacuations.show', $center) }}">{{ $center->name }}</a><small class="d-block text-muted">{{ $center->reference }}</small></th>
                                <td>{{ $center->is_open ? 'Open for check-in' : 'Closed to arrivals' }}</td>
                                <td>{{ $center->occupants_count }}</td>
                                <td>{{ $center->capacity ?? 'Not set' }}</td>
                                <td><a class="dash-record-link" href="{{ $center->map_url }}" target="_blank" rel="noopener">{{ $center->address }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="dash-empty-state">
                @if (array_filter($filters))
                    <h2>No evacuation centers found.</h2>
                    <p><a class="dash-record-link" href="{{ route('evacuations.index') }}">Show all centers</a></p>
                @else
                    <h2>No evacuation centers registered.</h2>
                    <p>Add a center and pin its location on the map.</p>
                @endif
            </div>
        @endif
        @if ($centers->hasPages())<div class="dash-register-pagination">{{ $centers->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection
