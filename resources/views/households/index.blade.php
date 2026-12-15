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
            @if ($puroks->isEmpty())
                <a href="{{ route('puroks.create') }}" class="dash-button dash-button-primary"><x-bibms-icon name="plus" /> Add purok</a>
            @else
                <a href="{{ route('households.create', array_filter(['purok_id' => $purokId])) }}" class="dash-button dash-button-primary"><x-bibms-icon name="plus" /> Add household</a>
            @endif
        @endcan
    </section>

    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="dash-metrics" aria-label="Totals across the household register">
        @foreach (['Registered households' => $householdCount, 'Registered residents' => $residentCount, 'Households without residents' => $withoutResidentsCount] as $label => $count)
            <article class="dash-metric-card"><span class="dash-metric-label">{{ $label }}</span><p class="dash-metric-value">{{ number_format($count) }}</p></article>
        @endforeach
    </section>

    @include('households.partials.review')
    <form class="dash-panel dash-filter-form" action="{{ route('households.index') }}" method="GET" role="search" aria-label="Search households">
        @if ($review)<input type="hidden" name="review" value="1">@endif
        <div>
            <label class="form-label" for="household-search">{{ $review ? 'Search records for review' : 'Search households' }}</label>
            <input class="form-control" id="household-search" name="q" type="search" value="{{ $search }}" maxlength="100" placeholder="Household ID, purok, or resident name">
        </div>
        <div>
            <label class="form-label" for="purok-filter">Purok</label>
            <select class="form-select" id="purok-filter" name="purok_id">
                <option value="">All puroks</option>
                @foreach ($puroks as $option)<option value="{{ $option->id }}" @selected((int) $purokId === $option->id)>{{ $option->name }} · {{ $option->reference }}</option>@endforeach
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
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if ($filtered)<a class="dash-button dash-button-secondary" href="{{ route('households.index') }}">Clear filters</a>@endif
    </form>

    @include('households.partials.register', ['parentPurok' => null])
@endsection