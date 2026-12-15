@extends('layouts.dashboard')
@section('title', $center->name)
@section('breadcrumb', 'Evacuations / Center')
@section('content')
    <header class="dash-page-heading">
        <div><p class="dash-eyebrow">{{ $center->reference }}</p><h1>{{ $center->name }}<span>.</span></h1>
            <p class="dash-page-description">{{ $center->is_open ? 'Open for check-in' : 'Closed to arrivals' }} · {{ $center->address }}</p></div>
        <div class="d-flex flex-wrap gap-2">
            <a class="dash-button dash-button-secondary" href="{{ route('evacuations.index') }}">All centers</a>
            <a class="dash-button dash-button-primary" href="{{ route('evacuations.edit', $center) }}">Edit center</a>
        </div>
    </header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    @include('evacuations._chart', ['totals' => ['Evacuees inside' => $center->occupants_count, 'Capacity' => $center->capacity ?? '—']])
    @if ($center->capacity && $center->occupants_count >= $center->capacity)
        <p class="alert alert-warning" role="status">This center is at or above its recorded capacity.</p>
    @endif

    <div class="evacuation-grid mb-4">
        @foreach ($codes as $action => $entry)
            <section class="dash-panel evacuation-code">
                <h2 class="h5">{{ $entry['label'] }} QR</h2>
                <p class="small text-muted">{{ $action === 'in' ? 'Display this code at the entrance.' : 'Have evacuees scan this code before leaving.' }}</p>
                @if ($entry['qr'])
                    <x-qr-display :image="$entry['qr']" :title="$entry['label'].' · '.$center->name"
                                  :alt="$entry['label'].' QR for '.$center->name"
                                  :filename="$center->reference.'-'.$action.'.svg'" />
                @endif
                <label class="form-label mt-3" for="code-{{ $action }}">Manual code</label>
                <input class="form-control font-monospace" id="code-{{ $action }}" type="text" value="{{ $entry['code'] }}" readonly>
            </section>
        @endforeach
    </div>

    <section class="dash-panel mb-4">
        <h2 class="h5">Staff-assisted attendance</h2>
        <p class="small text-muted">Use the resident’s registered ID when they cannot scan. Confirm they are present before recording attendance.</p>
        <form class="dash-filter-form mb-3" method="POST" action="{{ route('evacuations.record', $center) }}">
            @csrf
            <div>
                <label class="form-label" for="resident-reference">Resident ID</label>
                <input class="form-control" id="resident-reference" name="resident_reference" placeholder="RES-000001" maxlength="24" required value="{{ is_string(old('resident_reference')) ? old('resident_reference') : '' }}">
            </div>
            <button class="dash-button dash-button-primary" name="action" value="in" type="submit">Check in</button>
            <button class="dash-button dash-button-secondary" name="action" value="out" type="submit">Sign out</button>
        </form>
        <form method="POST" action="{{ route('evacuations.rotate', $center) }}">
            @csrf
            <button type="submit" class="dash-button dash-button-secondary">Replace both codes</button>
            <p class="form-text mb-0">Replace the arrival and departure signs together. Replacing codes does not change attendance.</p>
        </form>
    </section>

    <form class="dash-panel dash-filter-form" method="GET" action="{{ route('evacuations.show', $center) }}#attendance-log" role="search" aria-label="Search attendance">
        <div>
            <label class="form-label" for="attendance-search">Resident name or ID</label>
            <input class="form-control" id="attendance-search" name="q" type="search" maxlength="100" value="{{ $search }}">
        </div>
        <x-record-filter-select name="status" label="Attendance status" :options="['inside' => 'Currently inside', 'departed' => 'Signed out']" :selected="$filters['status'] ?? null" placeholder="All attendance" />
        <x-record-date-filters :$filters label="Check-in date" />
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if (array_filter($filters))<a class="dash-button dash-button-secondary" href="{{ route('evacuations.show', $center) }}#attendance-log">Clear filters</a>@endif
    </form>

    <section class="dash-panel dash-register-panel" id="attendance-log" aria-label="Attendance log">
        <div class="dash-register-summary"><x-bibms-icon name="people" /> Attendance log</div>
        <div class="table-responsive" role="region" aria-label="Attendance records" tabindex="0">
            <table class="table dash-register-table">
                <thead><tr><th scope="col">Resident</th><th scope="col">Arrival</th><th scope="col">Departure</th></tr></thead>
                <tbody>
                    @forelse ($stays as $stay)
                        <tr>
                            <th scope="row">{{ $stay->resident->full_name }}<small class="d-block text-muted">{{ $stay->resident->reference }}</small></th>
                            <td>{{ $stay->checked_in_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</td>
                            <td>{{ $stay->checked_out_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? 'Currently inside' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3">{{ array_filter($filters) ? 'No attendance records matched your filters.' : 'No attendance recorded yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($stays->hasPages())<div class="dash-register-pagination">{{ $stays->links('pagination::bootstrap-5') }}</div>@endif
    </section>
    <section class="dash-panel mt-4">
        <h2 class="h5">Center location</h2>
        @include('evacuations._map', ['markers' => [[
            'name' => $center->name, 'latitude' => $center->latitude, 'longitude' => $center->longitude, 'open' => $center->is_open,
        ]]])
        <a class="dash-record-link" href="{{ $center->map_url }}" target="_blank" rel="noopener">Open on OpenStreetMap</a>
    </section>
@endsection
