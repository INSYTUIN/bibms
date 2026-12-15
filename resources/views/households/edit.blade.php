@extends('layouts.dashboard')
@section('title', 'Edit household')
@section('breadcrumb', 'Households / Edit')
@section('content')
    <header class="dash-page-heading">
        <div><p class="dash-eyebrow">Community records</p><h1>Edit household<span>.</span></h1><p class="dash-page-description">Update the survey number, purok, or survey date for {{ $household->number_label }}.</p></div>
        <a class="dash-button dash-button-secondary" href="{{ route('households.show', $household) }}">Back to household profile</a>
    </header>
    @if ($errors->any())<div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>@endif
    <form method="POST" action="{{ route('households.update', $household) }}" class="dash-panel dash-household-form">
        @csrf @method('PUT')
        @include('households.partials.form', ['household' => $household])
        <div class="dash-form-actions">
            <button class="dash-button dash-button-primary" type="submit">Save changes</button>
            <a class="dash-button dash-button-secondary" href="{{ route('households.show', $household) }}">Cancel</a>
        </div>
    </form>
@endsection