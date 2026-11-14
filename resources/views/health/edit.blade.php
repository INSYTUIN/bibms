@extends('layouts.dashboard')
@section('title', 'Edit health visit')
@section('breadcrumb', 'Edit health visit')
@section('content')
    <section class="dash-page-heading" aria-labelledby="health-edit-title">
        <div><p class="dash-eyebrow">{{ $record->reference }}</p><h1 id="health-edit-title">Edit health visit<span>.</span></h1><p class="dash-page-description">Earlier versions remain in the record history.</p></div>
        <a class="dash-button dash-button-secondary" href="{{ route('health.show', $record) }}">Back to visit</a>
    </section>
    <form class="dash-panel dash-household-form" action="{{ route('health.update', $record) }}" method="POST">
        @csrf
        @method('PUT')
        @include('health._form')
        <div class="dash-form-actions">
            <button class="dash-button dash-button-primary" type="submit">Save visit</button>
            <a class="dash-button dash-button-secondary" href="{{ route('health.show', $record) }}">Cancel</a>
        </div>
    </form>
@endsection