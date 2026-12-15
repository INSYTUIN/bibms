@extends('layouts.dashboard')
@section('title', 'Residents')
@section('breadcrumb', 'Residents')
@section('content')
    <section class="dash-page-heading" aria-labelledby="residents-title">
        <div>
            <p class="dash-eyebrow">Community records</p>
            <h1 id="residents-title">Resident register<span>.</span></h1>
            <p class="dash-page-description">The people at the heart of our community.</p>
        </div>
        @can('manage-residents')
            @if ($householdId && ! $selectedHousehold?->household_no)
                <a class="dash-button dash-button-secondary" href="{{ route('households.edit', $householdId) }}">Confirm survey number</a>
            @else
                <a class="dash-button dash-button-primary" href="{{ route('residents.create', array_filter(['household_id' => $householdId])) }}"><x-bibms-icon name="plus" /> Register resident</a>
            @endif
        @endcan
    </section>

    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="dash-panel dash-filter-form" action="{{ route('residents.index') }}" method="GET" role="search" aria-label="Search residents">
        <div>
            <label for="resident-search" class="form-label">Search residents</label>
            <input class="form-control" id="resident-search" name="q" type="search" value="{{ $search }}" maxlength="100" placeholder="Name, resident or household ID">
        </div>
        <div>
            <label for="purok-filter" class="form-label">Purok</label>
            <select class="form-select" name="purok_id" id="purok-filter">
                <option value="">All puroks</option>
                @foreach ($puroks as $purok)
                    <option value="{{ $purok->id }}" @selected((int) $purokId === $purok->id)>{{ $purok->name }} · {{ $purok->reference }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="household-filter" class="form-label">Household</label>
            <select class="form-select" name="household_id" id="household-filter">
                <option value="">All households</option>
                @foreach ($puroks as $purok)
                    @if ($householdsByPurok->has($purok->id))
                        <optgroup label="{{ $purok->name }}">
                            @foreach ($householdsByPurok[$purok->id] as $household)
                                <option value="{{ $household->id }}" @selected((int) $householdId === $household->id)>{{ $household->number_label }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                @endforeach
            </select>
        </div>
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if (array_filter($filters))<a class="dash-button dash-button-secondary" href="{{ route('residents.index') }}">Clear filters</a>@endif
    </form>

    <x-delete-selection type="residents" />
    <section class="dash-panel dash-register-panel" aria-label="Registered residents">
        <div class="dash-register-summary"><x-bibms-icon name="people" /><span><strong>{{ number_format($residents->total()) }}</strong> {{ $residents->total() === 1 ? 'resident' : 'residents' }} {{ array_filter($filters) ? 'found' : 'registered' }}</span></div>
        @if ($residents->isNotEmpty())
            <div class="table-responsive" role="region" aria-label="Resident records" tabindex="0">
                <table class="table dash-register-table">
                    <caption class="visually-hidden">Resident names, households, puroks, and contact numbers.</caption>
                    <thead><tr>@can('delete-records')<th scope="col" data-delete-for="delete-residents" hidden>Select</th>@endcan<th scope="col">Resident</th><th scope="col">Household</th><th scope="col">Purok</th><th scope="col">Contact number</th></tr></thead>
                    <tbody>
                        @foreach ($residents as $resident)
                            <tr>
                                @can('delete-records')<td data-delete-for="delete-residents" hidden><x-delete-choice type="residents" :id="$resident->id" :label="$resident->full_name" /></td>@endcan
                                <th scope="row"><a class="dash-record-link" href="{{ route('residents.show', $resident) }}">{{ $resident->full_name }}</a><small class="registry-id">{{ $resident->reference }}</small></th>
                                <td>{{ $resident->household->number_label }} <a class="registry-icon ms-2" href="{{ route('households.show', $resident->household_id) }}" aria-label="View profile of {{ $resident->household->number_label }}" title="View household profile"><x-bibms-icon name="eye" /></a></td>
                                <td>{{ $resident->household->purok->name }}</td>
                                <td>{{ $resident->contact_phone ?? 'Not provided' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="dash-empty-state">
                <span class="dash-empty-icon"><x-bibms-icon name="people" /></span>
                @if (array_filter($filters) || $residents->currentPage() > 1)
                    <h2>No residents found.</h2>
                    <p>Try another search or <a class="dash-record-link" href="{{ route('residents.index') }}">return to all residents</a>.</p>
                @else
                    <h2>No residents registered yet.</h2>
                    <p>Residents registered by your barangay administrator will appear here.</p>
                @endif
            </div>
        @endif
        @if ($residents->hasPages())<div class="dash-register-pagination">{{ $residents->links('pagination::bootstrap-5') }}</div>@endif
    </section>
    @if ($requests?->total())
        @include('resident-access.index')
    @endif
@endsection