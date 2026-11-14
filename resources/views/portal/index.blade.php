@extends('layouts.dashboard')
@section('title', 'Resident portal')
@section('breadcrumb', 'Resident portal')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Connected to your barangay</p><h1>Hello, {{ auth()->user()->name }}<span>.</span></h1><p class="dash-page-description">Request services, follow updates, and see where barangay funds go.</p></div></header>
    <section class="dash-panel portal-news" aria-labelledby="local-news-title">
        <div class="dash-panel-heading">
            <div><p class="dash-eyebrow">Around our community</p><h2 id="local-news-title">Local news</h2><p>Davao del Sur · Mindanao, Philippines</p></div>
            <a class="dash-record-link" href="{{ \App\LocalNews::SEARCH_URL }}" target="_blank" rel="noopener noreferrer">More local news <x-bibms-icon name="arrow-up-right" /></a>
        </div>
        <div data-local-news="{{ route('portal.news') }}" aria-busy="true" aria-live="polite">
            <p class="portal-news-note">Loading local headlines…</p>
        </div>
        <noscript><p class="portal-news-note">Use “More local news” to read current local coverage.</p></noscript>
    </section>
    @pushOnce('scripts', 'portal-news')
        <script src="{{ asset('js/bibms-news.js') }}" defer></script>
    @endPushOnce
    @include('announcements._preview')
    <div class="portal-services">
        @foreach ([
            ['portal.emergencies.create', 'shield', 'Report an emergency', 'Send an alert with your location and track the barangay response.', $alertCount.' active reports'],
            ['portal.appointments.create', 'heart', 'Visit the health center', 'Request an appointment and receive your confirmed schedule.', $appointmentCount.' active requests'],
            ['portal.projects.index', 'wallet', 'Barangay projects', 'See published projects, progress, budget allocations, and spending.', 'Community transparency'],
        ] as [$route, $icon, $title, $description, $foot])
            <a class="dash-panel portal-service" href="{{ route($route) }}"><span class="portal-service-icon"><x-bibms-icon :name="$icon" /></span><h2>{{ $title }}</h2><p>{{ $description }}</p><strong>{{ $foot }} <x-bibms-icon name="arrow-right" /></strong></a>
        @endforeach
    </div>
    <div class="dash-insights-grid mt-4">
        <section class="dash-panel"><div class="dash-panel-heading"><h2>My recent reports</h2></div>
            @forelse ($incidents as $incident)<a class="portal-list-item" href="{{ route('portal.emergencies.show', $incident) }}"><strong>{{ $incident->title }}</strong><span>{{ $incident->reference }} · {{ $incident::STATUS_LABELS[$incident->status] }}</span></a>@empty<p class="text-muted">You have no emergency reports.</p>@endforelse
        </section>
        <section class="dash-panel"><div class="dash-panel-heading"><h2>My appointments</h2></div>
            @forelse ($appointments as $appointment)<a class="portal-list-item" href="{{ route('portal.appointments.show', $appointment) }}"><strong>{{ \App\Models\HealthRecord::SERVICE_LABELS[$appointment->service_type] }}</strong><span>{{ $appointment->reference }} · {{ $appointment::STATUS_LABELS[$appointment->status] }}</span></a>@empty<p class="text-muted">You have no appointment requests.</p>@endforelse
        </section>
    </div>
    <div class="mt-4">@include('activities._upcoming')</div>
@endsection