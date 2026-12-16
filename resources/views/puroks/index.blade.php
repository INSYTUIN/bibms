@extends('layouts.dashboard')
@section('title', 'Puroks')
@section('breadcrumb', 'Puroks')
@section('content')
    <header class="dash-page-heading">
        <div>
            <p class="dash-eyebrow">Community records</p>
            <h1>Puroks<span>.</span></h1>
            <p class="dash-page-description">Choose a purok to see its households and residents.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="dash-button dash-button-secondary" href="{{ route('reports.show', 'puroks') }}">Purok report</a>
            @can('manage-households')
                <a class="dash-button dash-button-primary" href="{{ route('puroks.create') }}"><x-bibms-icon name="plus" /> Add purok</a>
            @endcan
        </div>
    </header>

    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <section class="dash-metrics" aria-label="Barangay totals">
        @foreach (['Registered puroks' => $purokCount, 'Households' => $householdCount, 'Residents' => $residentCount, 'Households without residents' => $emptyHouseholds] as $label => $count)
            <article class="dash-metric-card"><span class="dash-metric-label">{{ $label }}</span><p class="dash-metric-value">{{ number_format($count) }}</p></article>
        @endforeach
    </section>
    @include('households.partials.review')

    @if ($purokCount)
        <x-chart-disclosure title="Purok charts" class="mb-4">
            <section class="row g-3" aria-label="Purok rankings">
                @foreach ($rankings as $relation => $ranking)
                    <div class="col-12 col-lg-6">
                        <article class="dash-panel h-100">
                            <h2 class="h5">{{ $ranking['label'] }}</h2>
                            @if ($ranking['puroks']->isEmpty())
                                <p class="text-muted mb-0">No {{ $relation }} registered yet.</p>
                            @else
                                @php($countField = $relation.'_count')
                                <dl class="dash-live-chart my-3" aria-label="{{ $ranking['label'] }}">
                                    @foreach ($ranking['puroks'] as $rankedPurok)
                                        <div class="dash-live-chart-row">
                                            <dt><a class="dash-record-link" href="{{ route('puroks.show', $rankedPurok) }}">{{ $rankedPurok->name }}</a></dt>
                                            <dd>
                                                <span class="dash-live-chart-track" aria-hidden="true"><span class="dash-live-chart-bar" style="width: {{ round($rankedPurok->$countField / $ranking['puroks']->first()->$countField * 100, 2) }}%"></span></span>
                                                <span>{{ number_format($rankedPurok->$countField) }}</span>
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif
                        </article>
                    </div>
                @endforeach
            </section>
        </x-chart-disclosure>
    @endif

    @if ($purokCount || array_filter($filters))
        <form class="dash-panel dash-filter-form" action="{{ route('puroks.index') }}" method="GET" role="search">
            <div>
                <label for="purok-search" class="form-label">Search puroks</label>
                <input id="purok-search" class="form-control" name="q" type="search" maxlength="100" value="{{ $search }}" placeholder="Purok name, ID, or leader">
            </div>
            <x-record-filter-select name="households" label="Households" :options="['with' => 'With households', 'without' => 'Without households']" :selected="$filters['households'] ?? null" placeholder="All puroks" />
            <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
            <button class="dash-button dash-button-primary" type="submit">Search</button>
            @if (array_filter($filters))<a class="dash-button dash-button-secondary" href="{{ route('puroks.index') }}">Clear filters</a>@endif
        </form>
    @endif

    @if ($puroks->isNotEmpty())
        <x-delete-selection type="puroks" />
        <section class="purok-directory" aria-label="Purok directory">
            @foreach ($puroks as $purok)
                <article class="dash-panel purok-card">
                    @if (! $purok->households_count)
                        <x-delete-choice type="puroks" :id="$purok->id" :label="$purok->name" />
                    @endif
                    <div class="d-flex gap-3 align-items-center">
                        <span class="dash-icon-tile dash-icon-green"><x-bibms-icon name="pin" /></span>
                        <div>
                            <p class="dash-eyebrow">{{ $purok->reference }}</p>
                            <h2>{{ $purok->name }}</h2>
                        </div>
                    </div>
                    @if ($purok->leader_name || $purok->contact_phone)
                        <p class="small text-muted">{{ $purok->leader_name }}{{ $purok->leader_name && $purok->contact_phone ? ' · ' : '' }}{{ $purok->contact_phone }}</p>
                    @endif
                    <dl class="purok-totals">
                        <div><dt>Households</dt><dd>{{ number_format($purok->households_count) }}</dd></div>
                        <div><dt>Residents</dt><dd>{{ number_format($purok->residents_count) }}</dd></div>
                    </dl>
                    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
                        <a class="dash-panel-link" href="{{ route('puroks.show', $purok) }}" aria-label="Open {{ $purok->name }}">Open purok <x-bibms-icon name="arrow-right" /></a>
                        @can('manage-households')
                            <a class="dash-button dash-button-secondary" href="{{ route('households.create', ['purok_id' => $purok->id]) }}" aria-label="Add household to {{ $purok->name }}"><x-bibms-icon name="plus" /> Add household</a>
                        @endcan
                    </div>
                </article>
            @endforeach
        </section>
    @else
        <section class="dash-panel dash-empty-state">
            <span class="dash-empty-icon"><x-bibms-icon name="pin" /></span>
            @if ($purokCount)
                <h2>No puroks found.</h2><p><a class="dash-record-link" href="{{ route('puroks.index') }}">Show all puroks</a></p>
            @else
                <h2>No puroks registered yet.</h2>
                @can('manage-households')<p>Start by adding a purok. You can then register households and add their residents.</p>@endcan
            @endif
        </section>
    @endif
    @if ($puroks->hasPages())<div class="dash-register-pagination">{{ $puroks->links('pagination::bootstrap-5') }}</div>@endif
@endsection
