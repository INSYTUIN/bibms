@extends('layouts.dashboard')
@section('title', $center->exists ? 'Edit evacuation center' : 'Add evacuation center')
@section('breadcrumb', 'Evacuations / Center details')
@section('content')
    <header class="dash-page-heading">
        <div>
            @if ($center->exists)<p class="dash-eyebrow">{{ $center->reference }}</p>@endif
            <h1>{{ $center->exists ? 'Edit evacuation center' : 'Add evacuation center' }}<span>.</span></h1>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ $center->exists ? route('evacuations.show', $center) : route('evacuations.index') }}">Cancel</a>
    </header>
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="dash-panel dash-household-form" method="POST" action="{{ $center->exists ? route('evacuations.update', $center) : route('evacuations.store') }}">
        @csrf
        @if ($center->exists) @method('PUT') @endif
        <div class="dash-field-grid">
            <x-form-field name="name" label="Center name" :value="$center->name" required maxlength="150" />
            <x-form-field name="address" label="Address or landmark" :value="$center->address" required maxlength="255" />
            <x-form-field name="capacity" label="Capacity (optional)" :value="$center->capacity" type="number" min="1" max="100000" />
            <div>
                <input type="hidden" name="is_open" value="0">
                <label class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" name="is_open" value="1" @checked(old('is_open', $center->is_open))>
                    Open for check-in
                </label>
            </div>
        </div>
        <h2 class="h5">Map location</h2>
        <p class="small text-muted">Tap the center’s location to place the pin. Drag it to adjust the location, or enter the coordinates below.</p>
        @include('evacuations._map', ['markers' => [], 'picker' => true])
        <div class="dash-field-grid mt-3">
            <x-form-field name="latitude" label="Latitude" :value="$center->latitude" type="number" min="-85.051129" max="85.051129" step="0.000001" required />
            <x-form-field name="longitude" label="Longitude" :value="$center->longitude" type="number" min="-180" max="180" step="0.000001" required />
        </div>
        <button type="submit" class="dash-button dash-button-primary">{{ $center->exists ? 'Save center' : 'Register center' }}</button>
    </form>
@endsection
