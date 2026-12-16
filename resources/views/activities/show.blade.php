@extends('layouts.dashboard')
@section('title', 'Community activity')
@section('breadcrumb', 'Community activity')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">{{ $activity::CATEGORIES[$activity->category]['label'] }}</p><h1>{{ $activity->title }}</h1><p class="dash-page-description">{{ $activity->starts_at->timezone('Asia/Manila')->format('l, M j, Y \a\t g:i A') }}</p></div><a class="dash-button dash-button-secondary" href="{{ route('activities.index') }}">All activities</a></header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @error('activity')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    @include('activities._join-confirmation')
    <section class="dash-panel" id="activity-{{ $activity->id }}">
        <h2>{{ $activity->location }}</h2>
        @if($activity->description)<p class="dash-record-prose mt-3">{{ $activity->description }}</p>@endif
        @include('activities._participation', ['joinFrom' => 'details'])
        @if (! $activity->acceptsSignups())<p class="mt-3">This activity has already started.</p>@endif
        @can('manage-activities')
            <form class="dash-form-actions activity-headcount-form" method="POST" action="{{ route('activities.headcount.update', $activity) }}">
                @csrf
                @method('PATCH')
                <x-form-field name="ideal_headcount" label="Ideal headcount (optional)" type="number" :placeholder="$activity::DEFAULT_IDEAL_HEADCOUNT.' by default'" min="1" max="4294967295" step="1" :value="$activity->ideal_headcount" />
                <button class="dash-button dash-button-secondary mb-3" type="submit">Save headcount</button>
            </form>
        @endcan
    </section>
@endsection
