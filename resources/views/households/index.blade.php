@extends('layouts.dashboard')

@section('title', 'Households')
@section('breadcrumb', 'Households')

@section('content')
    <section class="dash-page-heading" aria-labelledby="households-title">
        <div>
            <p class="dash-eyebrow">Community records</p>
            <h1 id="households-title">Household register<span>.</span></h1>
            <p class="dash-page-description">Find a household, view its members, and keep its details current.</p>
        </div>
        @can('manage-households')
            <a href="{{ route('households.create') }}" class="dash-button dash-button-primary"><x-bibms-icon name="plus" /> Add household</a>
        @endcan
    </section>

    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="dash-metrics" aria-label="Totals across the household register">
        @foreach (['Registered households' => $householdCount, 'Registered residents' => $residentCount, 'Households without residents' => $withoutResidentsCount] as $label => $count)
            <article class="dash-metric-card"><span class="dash-metric-label">{{ $label }}</span><p class="dash-metric-value">{{ number_format($count) }}</p></article>
        @endforeach
    </section>

    <form class="dash-panel dash-filter-form" action="{{ route('households.index') }}" method="GET" role="search" aria-label="Search households">
        <div>
            <label class="form-label" for="household-search">Search households</label>
            <input class="form-control" id="household-search" name="q" type="search" value="{{ $search }}" maxlength="100" placeholder="Household no., address, phone, or resident name">
        </div>
        <div>
            <label class="form-label" for="purok-filter">Purok / Sitio</label>
            <select class="form-select" id="purok-filter" name="purok">
                <option value="">All puroks / sitios</option>
                @foreach ($puroks as $option)<option value="{{ $option }}" @selected($purok === $option)>{{ $option }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="member-filter">Registered members</label>
            <select class="form-select" id="member-filter" name="members">
                <option value="">All households</option>
                <option value="with" @selected($memberFilter === 'with')>With registered residents</option>
                <option value="without" @selected($memberFilter === 'without')>Without registered residents</option>
            </select>
        </div>
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if ($search !== '' || $purok !== '' || $memberFilter !== '')<a class="dash-button dash-button-secondary" href="{{ route('households.index') }}">Clear filters</a>@endif
    </form>

    <x-delete-selection type="households" />
    <section class="dash-panel dash-register-panel" aria-label="Registered households">
        <div class="dash-register-summary">
            <x-bibms-icon name="household" />
            <span><strong>{{ number_format($households->total()) }}</strong> {{ $households->total() === 1 ? 'household' : 'households' }} {{ $search !== '' || $purok !== '' || $memberFilter !== '' ? 'found' : 'registered' }}</span>
        </div>

        @if ($households->isNotEmpty())
            <div class="table-responsive" role="region" aria-label="Household records" tabindex="0">
                <table class="table dash-register-table">
                    <caption class="visually-hidden">Registered household numbers, puroks, addresses, contacts, members, and profile links.</caption>
                    <thead><tr>@can('delete-records')<th scope="col" data-delete-for="delete-households" hidden>Select</th>@endcan<th scope="col">Household number</th><th scope="col">Purok / Sitio</th><th scope="col">Address</th><th scope="col">Contact number</th><th scope="col">Residents</th><th scope="col">Profile</th></tr></thead>
                    <tbody>
                        @foreach ($households as $household)
                            <tr>
                                @can('delete-records')<td data-delete-for="delete-households" hidden><x-delete-choice type="households" :id="$household->id" :label="$household->household_no" /></td>@endcan
                                <th scope="row"><a class="dash-record-link" href="{{ route('households.show', $household) }}">{{ $household->household_no }}</a></th>
                                <td>{{ $household->purok }}</td>
                                <td>{{ $household->address }}</td>
                                <td>{{ $household->contact_phone ?? 'Not provided' }}</td>
                                <td>
                                    @can('view-residents')
                                        <a class="dash-record-link" href="{{ route('residents.index', ['household_id' => $household->id]) }}">{{ $household->residents_count }} {{ $household->residents_count === 1 ? 'resident' : 'residents' }}</a>
                                    @endcan
                                    @can('manage-residents')
                                        <a class="dash-record-link d-block mt-1" href="{{ route('residents.create', ['household_id' => $household->id]) }}">Register resident</a>
                                    @endcan
                                </td>
                                <td><a class="dash-record-link" href="{{ route('households.show', $household) }}" aria-label="View profile of {{ $household->household_no }}">View profile</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="dash-empty-state">
                <span class="dash-empty-icon"><x-bibms-icon name="household" /></span>
                @if ($search !== '' || $purok !== '' || $memberFilter !== '')
                    <h2>No households found.</h2>
                    <p>Try another search or <a class="dash-record-link" href="{{ route('households.index') }}">clear the filters</a>.</p>
                @elseif ($households->total() === 0)
                    <h2>No households recorded yet.</h2>
                    @can('manage-households')<p>Add the first household to start building your community register.</p>@else<p>Households added by your barangay administrator will appear here.</p>@endcan
                @else
                    <h2>No households on this page.</h2>
                    <p><a class="dash-panel-link" href="{{ route('households.index') }}">Return to the household register <x-bibms-icon name="arrow-right" /></a></p>
                @endif
            </div>
        @endif
        @if ($households->hasPages())<div class="dash-register-pagination">{{ $households->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection