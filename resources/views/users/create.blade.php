@extends('layouts.dashboard')
@section('title', 'Create staff account')
@section('breadcrumb', 'Create staff account')
@section('content')
    <section class="dash-page-heading" aria-labelledby="staff-create-title">
        <div>
            <p class="dash-eyebrow">Administration</p>
            <h1 id="staff-create-title">Create staff account<span>.</span></h1>
            <p class="dash-page-description">Give barangay staff a login and the access they need.</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('users.index') }}">Staff accounts</a>
    </section>
    <form class="dash-panel dash-household-form" action="{{ route('users.store') }}" method="POST">
        @csrf
        <input type="hidden" name="access_token" value="{{ $accessToken }}">
        @include('users._form')
        <div class="dash-form-actions">
            <button class="dash-button dash-button-primary" type="submit"><x-bibms-icon name="plus" /> Create account</button>
            <a class="dash-button dash-button-secondary" href="{{ route('users.index') }}">Cancel</a>
        </div>
    </form>
@endsection