@extends('layouts.dashboard')
@section('title', 'Resident portal')
@section('breadcrumb', 'Resident portal')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Connected to your barangay</p><h1>Hello, {{ auth()->user()->name }}<span>.</span></h1><p class="dash-page-description">Request services, follow updates, and see where barangay funds go.</p></div></header>
    @error('activity')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    @include('activities._join-confirmation')
    <div class="portal-services mb-4" id="resident-service-shortcuts">
        @foreach ([
            ['portal.emergencies.index', 'shield', 'Report an emergency', 'View your emergency reports, follow replies, or report an incident.', $alertCount.' active reports'],
            ['portal.appointments.index', 'heart', 'Visit the health center', 'View your appointments or request a health center visit.', $appointmentCount.' active requests'],
            ['portal.evacuations.index', 'household', 'Evacuation centers', 'Find center locations and scan an attendance code.', 'Open evacuation dashboard'],
        ] as [$route, $icon, $title, $description, $foot])
            <a class="dash-panel portal-service" href="{{ route($route) }}"><span class="portal-service-icon"><x-bibms-icon :name="$icon" /></span><h2>{{ $title }}</h2><p>{{ $description }}</p><strong>{{ $foot }} <x-bibms-icon name="arrow-right" /></strong></a>
        @endforeach
    </div>

    @include('announcements._preview')
    <div class="mb-4">@include('activities._upcoming')</div>

    <details class="dash-panel portal-disclosure mb-4" data-projects-disclosure open>
        <summary class="portal-disclosure-toggle" id="barangay-projects" aria-controls="barangay-projects-content">
            <span>
                <strong>Barangay projects</strong>
                <span class="portal-disclosure-subtitle">Published projects, progress, and budget totals.</span>
            </span>
            <span class="portal-disclosure-toggle-label">
                <span class="portal-disclosure-show">Show projects</span>
                <span class="portal-disclosure-hide">Hide projects</span>
                <x-bibms-icon name="chevron-down" />
            </span>
        </summary>
        <div class="portal-disclosure-content" id="barangay-projects-content">
            @include('projects._cards', ['staffView' => false])
        </div>
    </details>
    @pushOnce('scripts', 'portal-projects-disclosure')
        <script src="{{ asset('js/bibms-projects-disclosure.js').'?v='.filemtime(public_path('js/bibms-projects-disclosure.js')) }}" defer></script>
    @endPushOnce

    <details class="dash-panel portal-news portal-disclosure" data-news-disclosure open>
        <summary class="portal-disclosure-toggle" id="local-news-title" aria-controls="local-news-content">
            <span>
                <strong>Local news</strong>
                <span class="portal-disclosure-subtitle">Davao del Sur · Mindanao, Philippines</span>
            </span>
            <span class="portal-disclosure-toggle-label">
                <span class="portal-disclosure-show">Show news</span>
                <span class="portal-disclosure-hide">Hide news</span>
                <x-bibms-icon name="chevron-down" />
            </span>
        </summary>
        <div class="portal-disclosure-content" id="local-news-content">
            <a class="dash-record-link portal-news-more" href="{{ \App\LocalNews::SEARCH_URL }}" target="_blank" rel="noopener noreferrer">More local news <x-bibms-icon name="arrow-up-right" /></a>
            <div data-local-news="{{ route('portal.news') }}" aria-live="polite"></div>
            <noscript><p class="portal-news-note">Use “More local news” to read current local coverage.</p></noscript>
        </div>
    </details>
    @pushOnce('scripts', 'portal-news')
        <script src="{{ asset('js/bibms-news.js').'?v='.filemtime(public_path('js/bibms-news.js')) }}" defer></script>
    @endPushOnce
@endsection
