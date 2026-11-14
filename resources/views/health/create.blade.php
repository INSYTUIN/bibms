@extends('layouts.dashboard')
@section('title', 'Record health visit')
@section('breadcrumb', 'Record health visit')
@section('content')
    <section class="dash-page-heading" aria-labelledby="health-create-title">
        <div><p class="dash-eyebrow">Community health</p><h1 id="health-create-title">Record health visit<span>.</span></h1><p class="dash-page-description">Connect care records and follow-up dates to a resident.</p></div>
        <a class="dash-button dash-button-secondary" href="{{ route('health.index') }}">Health records</a>
    </section>
    @if ($residents->isEmpty())
        <section class="dash-panel dash-empty-state">
            <h2>A registered resident is needed first.</h2>
            <p>Ask your barangay administrator to register the resident before recording a visit.</p>
            @can('manage-residents')<a class="dash-button dash-button-primary mt-3" href="{{ route('residents.create') }}">Register resident</a>@endcan
        </section>
    @else
        <form class="dash-panel dash-household-form" action="{{ route('health.store') }}" method="POST">
            @csrf
            @include('health._form')
            <div class="dash-form-actions">
                <button class="dash-button dash-button-primary" type="submit"><x-bibms-icon name="plus" /> Record visit</button>
                <a class="dash-button dash-button-secondary" href="{{ route('health.index') }}">Cancel</a>
            </div>
        </form>
    @endif
@endsection