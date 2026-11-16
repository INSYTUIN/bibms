@extends('layouts.dashboard')
@section('title', 'Community activity')
@section('breadcrumb', 'Community activity')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">{{ $activity::CATEGORIES[$activity->category]['label'] }}</p><h1>{{ $activity->title }}</h1><p class="dash-page-description">{{ $activity->starts_at->timezone('Asia/Manila')->format('l, M j, Y \a\t g:i A') }} (Manila)</p></div><a class="dash-button dash-button-secondary" href="{{ route('activities.index') }}">All activities</a></header>
    <section class="dash-panel">
        <h2>{{ $activity->location }}</h2>
        @if($activity->description)<p class="dash-record-prose mt-3">{{ $activity->description }}</p>@endif
        @if($activity->starts_at->isPast())<p class="mt-3">This activity has already started.</p>@endif
    </section>
@endsection
