@extends('layouts.dashboard')
@section('title', 'Edit staff account')
@section('breadcrumb', 'Edit staff account')
@section('content')
    <section class="dash-page-heading" aria-labelledby="staff-edit-title">
        <div>
            <p class="dash-eyebrow">Administration</p>
            <h1 id="staff-edit-title">Edit staff account<span>.</span></h1>
            <p class="dash-page-description">{{ $user->name }}</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('users.index') }}">Staff accounts</a>
    </section>
    <form class="dash-panel dash-household-form" action="{{ route('users.update', $user) }}" method="POST">
        @csrf
        @method('PUT')
        @include('users._form')
        <div class="dash-form-actions">
            <button class="dash-button dash-button-primary" type="submit">Save changes</button>
            <a class="dash-button dash-button-secondary" href="{{ route('users.index') }}">Cancel</a>
        </div>
    </form>
@endsection