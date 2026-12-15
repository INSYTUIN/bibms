@extends('layouts.dashboard')
@section('title', 'Edit resident')
@section('breadcrumb', 'Edit resident')
@section('content')
    <section class="dash-page-heading" aria-labelledby="resident-edit-title">
        <div>
            <p class="dash-eyebrow">Resident ID · {{ $resident->reference }}</p>
            <h1 id="resident-edit-title">Edit resident<span>.</span></h1>
            <p class="dash-page-description">{{ $resident->full_name }}</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('residents.show', $resident) }}">Back to profile</a>
    </section>

    <form class="dash-panel dash-household-form" action="{{ route('residents.update', $resident) }}" method="POST">
        @csrf
        @method('PUT')
        @include('residents._form')
        <div class="dash-form-actions">
            <button type="submit" class="dash-button dash-button-primary">Save changes</button>
            <a class="dash-button dash-button-secondary" href="{{ route('residents.show', $resident) }}">Cancel</a>
        </div>
    </form>
@endsection