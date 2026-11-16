@extends('layouts.dashboard')

@section('title', 'Add household')
@section('breadcrumb', 'Add household')

@section('content')
    <section class="dash-page-heading" aria-labelledby="create-household-title">
        <div>
            <p class="dash-eyebrow">Community records</p>
            <h1 id="create-household-title">Add household<span>.</span></h1>
            <p class="dash-page-description">Start with the household's location and a way to stay in touch.</p>
        </div>
        <a href="{{ route('households.index') }}" class="dash-button dash-button-secondary">
            <x-bibms-icon name="household" /> Household register
        </a>
    </section>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
    @endif

    <form method="POST" action="{{ route('households.store') }}" class="dash-panel dash-household-form">
        @csrf
        @include('households.partials.form', ['household' => $household])
        <div class="dash-form-actions">
            <button type="submit" class="dash-button dash-button-primary"><x-bibms-icon name="plus" /> Save household</button>
            <a href="{{ route('households.index') }}" class="dash-button dash-button-secondary">Cancel</a>
        </div>
    </form>
@endsection