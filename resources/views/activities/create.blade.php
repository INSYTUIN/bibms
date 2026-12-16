@extends('layouts.dashboard')
@section('title', 'Add activity')
@section('breadcrumb', 'Community activities')
@section('content')
    <header class="dash-page-heading">
        <div><p class="dash-eyebrow">Community schedule</p><h1>Add activity<span>.</span></h1><p class="dash-page-description">Saved activities appear on staff and resident dashboards.</p></div>
        <a class="dash-button dash-button-secondary" href="{{ route('activities.index') }}">All activities</a>
    </header>
    <section class="dash-panel">
        @if ($errors->any())<div class="alert alert-danger" role="alert">Please check the highlighted fields.</div>@endif
        <form method="POST" action="{{ route('activities.store') }}">
            @csrf
            <x-form-field name="title" label="Activity title" required maxlength="150" />
            <div class="dash-field-grid">
                <x-form-field name="category" label="Category" type="select" required>
                    <option value="">Select a category</option>
                    @foreach (\App\Models\Activity::CATEGORIES as $value => $category)
                        <option value="{{ $value }}" @selected(old('category') === $value)>{{ $category['label'] }}</option>
                    @endforeach
                </x-form-field>
                <x-form-field name="starts_at" label="Date and time" type="datetime-local" :min="now('Asia/Manila')->format('Y-m-d\TH:i')" required />
            </div>
            <div class="dash-field-grid">
                <x-form-field name="location" label="Venue / location" required maxlength="255" />
                <x-form-field name="ideal_headcount" label="Ideal headcount (optional)" type="number" :placeholder="\App\Models\Activity::DEFAULT_IDEAL_HEADCOUNT.' by default'" min="1" max="4294967295" step="1" />
            </div>
            <x-form-field name="description" label="Details for the community (optional)" type="textarea" rows="4" maxlength="3000" />
            <p class="form-text">Activities are visible to staff and verified residents. Keep details suitable for the community.</p>
            <div class="dash-form-actions">
                <button class="dash-button dash-button-primary" type="submit">Add activity</button>
                <a class="dash-button dash-button-secondary" href="{{ route('activities.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection