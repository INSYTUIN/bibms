@extends('layouts.dashboard')
@section('title', 'Maps')
@section('breadcrumb', 'Resident portal / Maps')
@section('content')
    <header class="dash-page-heading">
        <div>
            <p class="dash-eyebrow">Emergency preparedness</p>
            <h1>Maps<span>.</span></h1>
            <p class="dash-page-description">Find local geohazard maps and registered evacuation center locations.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="dash-button dash-button-secondary" href="{{ route('portal.evacuations.index') }}"><x-bibms-icon name="pin" /> Evacuation centers</a>
            <a class="dash-button dash-button-secondary" href="{{ route('portal.index') }}">Back to overview</a>
        </div>
    </header>

    @include('portal._geohazards')
@endsection
