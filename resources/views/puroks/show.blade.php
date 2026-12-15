@extends('layouts.dashboard')
@section('title', $purok->name)
@section('breadcrumb', 'Puroks / Households')
@section('content')
    <header class="dash-page-heading">
        <div>
            <p class="dash-eyebrow">{{ $purok->reference }}</p>
            <h1 class="text-break">{{ $purok->name }}<span>.</span></h1>
            <a class="dash-panel-link" href="{{ route('puroks.index') }}">All puroks</a>
        </div>
        @can('manage-households')
            <div class="d-flex flex-wrap gap-2">
                <a class="dash-button dash-button-secondary" href="{{ route('puroks.edit', $purok) }}">Edit purok</a>
                <a class="dash-button dash-button-primary" href="{{ route('households.create', ['purok_id' => $purok->id]) }}"><x-bibms-icon name="plus" /> Add household</a>
            </div>
        @endcan
    </header>

    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @error('q')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    <section class="dash-panel mb-4" aria-label="Purok details">
        <dl class="purok-details">
            <div><dt>Purok leader</dt><dd>{{ $purok->leader_name ?? 'Not recorded' }}</dd></div>
            <div><dt>Contact number</dt><dd>{{ $purok->contact_phone ?? 'Not provided' }}</dd></div>
            <div><dt>Households</dt><dd>{{ number_format($purok->households_count) }}</dd></div>
            <div><dt>Residents</dt><dd>{{ number_format($purok->residents_count) }}</dd></div>
        </dl>
        @if ($purok->description)<p class="dash-record-prose">{{ $purok->description }}</p>@endif
        @can('view-residents')
            <a class="dash-panel-link mt-3" href="{{ route('residents.index', ['purok_id' => $purok->id]) }}">View residents in this purok <x-bibms-icon name="arrow-right" /></a>
        @endcan
    </section>

    <form class="dash-panel dash-filter-form" action="{{ route('puroks.show', $purok) }}" role="search" method="GET">
        <div>
            <label for="household-search" class="form-label">Search households in {{ $purok->name }}</label>
            <input id="household-search" class="form-control" type="search" name="q" maxlength="100" value="{{ $search }}" placeholder="Household ID, resident name or ID">
        </div>
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if (array_filter($filters))<a class="dash-button dash-button-secondary" href="{{ route('puroks.show', $purok) }}">Clear filters</a>@endif
    </form>
    @include('households.partials.register', ['parentPurok' => $purok, 'filtered' => $search !== ''])
    @if (! $purok->households_count)
        <div class="mt-4"><x-delete-single type="puroks" :id="$purok->id" label="purok" /></div>
    @endif
@endsection
