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
        <input type="hidden" name="access_token" value="{{ $accessToken }}">
        @include('users._form')
        <div class="dash-form-actions">
            <button class="dash-button dash-button-primary" type="submit">Save changes</button>
            <a class="dash-button dash-button-secondary" href="{{ route('users.index') }}">Cancel</a>
        </div>
    </form>
    <div class="mt-4"><x-delete-single type="users" :id="$user->id" label="account" /></div>
@endsection