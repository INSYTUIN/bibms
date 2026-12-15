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
        <section class="dash-panel mb-4" aria-labelledby="evacuation-locations-title">
            <h2 class="h5" id="evacuation-locations-title">Center locations</h2>
            @include('evacuations._map', ['markers' => $centers->map(fn ($center) => [
                'name' => $center->name, 'latitude' => $center->latitude, 'longitude' => $center->longitude, 'open' => $center->is_open,
            ])->values()->all()])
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
                <a class="dash-record-link" href="{{ $center->map_url }}" target="_blank" rel="noopener">Open on OpenStreetMap <x-bibms-icon name="arrow-up-right" /></a>
            </article>
        @empty
            <div class="dash-panel dash-empty-state"><h2>No centers registered yet.</h2><p>Centers will appear here when the barangay adds them.</p></div>
        @endforelse
    </section>
@endsection
