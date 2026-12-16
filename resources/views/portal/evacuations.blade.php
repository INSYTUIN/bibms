@extends('layouts.dashboard')
@section('title', 'Evacuation centers')
@section('breadcrumb', 'Resident portal / Evacuation centers')
@section('content')
    <header class="dash-page-heading">
        <div><h1>Evacuation centers<span>.</span></h1><p class="dash-page-description">Find a registered center and record your arrival or departure.</p></div>
    </header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @if ($stay)
        <p class="alert alert-info" role="status">You’re checked in at <strong>{{ $stay->evacuationCenter->name }}</strong>. Scan the center’s sign-out code before leaving.</p>
    @endif

    <section class="dash-panel mb-4" aria-labelledby="attendance-title" data-evacuation-scanner>
        <h2 class="h5" id="attendance-title">Scan an attendance code</h2>
        <p>Scan the arrival QR when you enter. Scan the separate sign-out QR before you leave.</p>
        <div class="evacuation-scan-controls d-flex flex-wrap gap-2 mb-3" hidden>
            <button class="dash-button dash-button-primary" type="button" data-scan-start>Start camera</button>
            <button class="dash-button dash-button-secondary" type="button" data-scan-stop hidden>Stop camera</button>
            <input class="visually-hidden" id="evacuation-code-photo" type="file" accept="image/*" data-scan-photo>
            <label class="dash-button dash-button-secondary" for="evacuation-code-photo">Choose barcode photo</label>
        </div>
        <p class="small text-muted mb-2" data-scan-status role="status"></p>
        <video class="evacuation-camera mb-3" data-scan-video playsinline muted hidden aria-label="Barcode scanner camera preview"></video>
        <form class="dash-filter-form mb-0" action="{{ route('portal.evacuations.review') }}" method="GET" data-scan-form>
            <div>
                <label class="form-label" for="evacuation-code">Enter code manually</label>
                <input class="form-control" id="evacuation-code" name="code" type="text" maxlength="60" required autocomplete="off" spellcheck="false">
            </div>
            <button class="dash-button dash-button-secondary" type="submit">Review attendance</button>
        </form>
    </section>

    @if ($centers->isNotEmpty())
        <section class="dash-panel mb-4" aria-labelledby="evacuation-locations-title" data-evacuation-directions>
            <h2 class="h5" id="evacuation-locations-title">Center locations</h2>
            <div class="mb-3" data-location-controls hidden>
                <div class="d-flex flex-wrap gap-2">
                    <button class="dash-button dash-button-secondary" type="button" data-location-start>Show my location</button>
                    <button class="dash-button dash-button-secondary" type="button" data-location-stop hidden>Stop tracking and hide location</button>
                </div>
                <p class="small text-muted mt-2 mb-1">Location access is optional. Track sends your location to <a class="dash-record-link" href="https://routing.openstreetmap.de/about.html" target="_blank" rel="noopener">FOSSGIS</a> to calculate driving directions. The provider logs route requests.</p>
                <p class="small mb-0" data-location-status role="status" tabindex="-1"></p>
            </div>
            @include('evacuations._map', ['markers' => $centers->map(fn ($center) => [
                'name' => $center->name, 'latitude' => $center->latitude, 'longitude' => $center->longitude, 'open' => $center->is_open,
            ])->values()->all()])

            <div class="border-top pt-3 mt-3" data-route-panel hidden>
                <h3 class="h6" data-route-title></h3>
                <p class="small mb-2" data-route-status role="status"></p>
                <ol class="small mb-3" data-route-steps hidden></ol>
                <button class="dash-button dash-button-secondary" type="button" data-route-refresh disabled>Refresh route</button>
                <p class="small text-muted mt-3 mb-0">Follow barangay evacuation instructions. Routes may miss road closures and current hazards.</p>
                <p class="small text-muted mb-0">Routing by <a class="dash-record-link" href="https://routing.openstreetmap.de/about.html" target="_blank" rel="noopener">FOSSGIS</a> with <a class="dash-record-link" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap data</a>.</p>
            </div>
        </section>
    @endif
    <section class="evacuation-grid" aria-label="Registered evacuation centers">
        @forelse ($centers as $center)
            <article class="dash-panel">
                <p class="dash-eyebrow">{{ $center->reference }}</p>
                <h2 class="h5">{{ $center->name }}</h2>
                <p>{{ $center->address }}</p>
                <p><strong>{{ $center->is_open ? 'Open for check-in' : 'Closed to arrivals' }}</strong></p>
                <p>{{ number_format($center->occupants_count) }} currently inside
                    @if ($center->capacity) · Capacity {{ number_format($center->capacity) }} @endif
                </p>
                <div class="d-flex flex-wrap gap-3 mt-2">
                    <a class="dash-record-link" href="{{ $center->map_url }}" target="_blank" rel="noopener">Open on OpenStreetMap <x-bibms-icon name="arrow-up-right" /></a>
                    <a class="dash-record-link" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($center->latitude.','.$center->longitude) }}" target="_blank" rel="noopener">Directions in Google Maps <x-bibms-icon name="arrow-up-right" /></a>
                </div>
            </article>
        @empty
            <div class="dash-panel dash-empty-state"><h2>No centers registered yet.</h2><p>Centers will appear here when the barangay adds them.</p></div>
        @endforelse
    </section>
@endsection
