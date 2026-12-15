@extends('layouts.dashboard')

@section('title', 'Add household')
@section('breadcrumb', 'Add household')

@section('content')
    <section class="dash-page-heading" aria-labelledby="create-household-title">
        <div>
            <p class="dash-eyebrow">Community records</p>
            <h1 id="create-household-title">Add household<span>.</span></h1>
            <p class="dash-page-description">Record the survey house number, purok, and date of survey.</p>
        </div>
        <a href="{{ route('households.index') }}" class="dash-button dash-button-secondary">
            <x-bibms-icon name="household" /> Household register
        </a>
    </section>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
    @endif

    @if ($puroks->isEmpty())
        <section class="dash-panel dash-empty-state">
            <h2>Add a purok first.</h2>
            <p>Every household must belong to a registered purok.</p>
            <a class="dash-button dash-button-primary mt-3" href="{{ route('puroks.create') }}"><x-bibms-icon name="plus" /> Add purok</a>
        </section>
    @else
        <form method="POST" action="{{ route('households.store') }}" class="dash-panel dash-household-form">
            @csrf
            @include('households.partials.form', ['household' => $household])
            <div class="dash-form-actions">
                <button type="submit" class="dash-button dash-button-primary"><x-bibms-icon name="plus" /> Save household</button>
                <a href="{{ $household->purok_id ? route('puroks.show', $household->purok_id) : route('households.index') }}" class="dash-button dash-button-secondary">Cancel</a>
            </div>
        </form>
    @endif
@endsection