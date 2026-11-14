@extends('layouts.dashboard')
@section('title', 'Record incident')
@section('breadcrumb', 'Record incident')
@section('content')
    <section class="dash-page-heading" aria-labelledby="incident-create-title">
        <div>
            <p class="dash-eyebrow">Emergency management</p>
            <h1 id="incident-create-title">Record incident<span>.</span></h1>
            <p class="dash-page-description">Keep the barangay response informed and coordinated.</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('emergency.index') }}">Incident register</a>
    </section>
    <form class="dash-panel dash-household-form" action="{{ route('emergency.store') }}" method="POST">
        @csrf
        @include('emergency._form')
        <div class="dash-form-actions">
            <button class="dash-button dash-button-primary" type="submit"><x-bibms-icon name="plus" /> Record incident</button>
            <a class="dash-button dash-button-secondary" href="{{ route('emergency.index') }}">Cancel</a>
        </div>
    </form>
@endsection