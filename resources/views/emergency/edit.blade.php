@extends('layouts.dashboard')
@section('title', 'Edit incident')
@section('breadcrumb', 'Edit incident')
@section('content')
    <section class="dash-page-heading" aria-labelledby="incident-edit-title">
        <div>
            <p class="dash-eyebrow">{{ $incident->reference }}</p>
            <h1 id="incident-edit-title">Edit incident<span>.</span></h1>
            <p class="dash-page-description">Correct the incident details. Use the response panel to change its status.</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('emergency.show', $incident) }}">Back to incident</a>
    </section>
    <form class="dash-panel dash-household-form" action="{{ route('emergency.update', $incident) }}" method="POST">
        @csrf
        @method('PUT')
        @include('emergency._form')
        <div class="dash-form-actions">
            <button class="dash-button dash-button-primary" type="submit">Save details</button>
            <a class="dash-button dash-button-secondary" href="{{ route('emergency.show', $incident) }}">Cancel</a>
        </div>
    </form>
@endsection