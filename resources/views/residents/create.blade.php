@extends('layouts.dashboard')
@section('title', 'Register resident')
@section('breadcrumb', 'Register resident')
@section('content')
    <section class="dash-page-heading" aria-labelledby="resident-create-title">
        <div>
            <p class="dash-eyebrow">Community records</p>
            <h1 id="resident-create-title">Register resident<span>.</span></h1>
            <p class="dash-page-description">Choose a household. A permanent resident ID is assigned when you save.</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('residents.index') }}">Resident register</a>
    </section>

    @if ($households->isEmpty())
        <section class="dash-panel dash-empty-state">
            @if ($needsReview)
                <h2>Confirm a survey number first.</h2>
                <a class="dash-button dash-button-primary mt-3" href="{{ route('households.index', ['review' => 1]) }}">Review households</a>
            @else
                <h2>Add a household first.</h2>
                <p>Every resident belongs to a household. Create one to begin registration.</p>
                <a class="dash-button dash-button-primary mt-3" href="{{ route('households.create') }}"><x-bibms-icon name="plus" /> Add household</a>
            @endif
        </section>
    @else
        <form class="dash-panel dash-household-form" action="{{ route('residents.store') }}" method="POST">
            @csrf
            @include('residents._form')
            <div class="dash-form-actions">
                <button type="submit" class="dash-button dash-button-primary"><x-bibms-icon name="plus" /> Register resident</button>
                <a class="dash-button dash-button-secondary" href="{{ $resident->household_id ? route('households.show', $resident->household_id) : route('residents.index') }}">Cancel</a>
            </div>
        </form>
    @endif
@endsection