@extends('layouts.auth')
@section('title', 'Resident registration')
@section('content')
    <div class="auth-form-wrap">
        <span class="auth-access-label"><x-bibms-icon name="people" /> Resident access</span>
        <header class="auth-form-heading"><h1>Join your community<span>.</span></h1><p>Create an account request. Barangay staff will verify your details before activating your portal.</p></header>
        @if ($errors->any())<div class="alert alert-danger" role="alert">Please check your details below.</div>@endif
        <form action="{{ route('resident-register.store') }}" method="POST">
            @csrf
            <x-form-field name="name" label="Full name as registered with the barangay" required maxlength="255" autocomplete="name" />
            <x-form-field name="email" label="Email address" type="email" required maxlength="255" autocomplete="email" />
            <x-form-field name="birth_date" label="Date of birth (helps staff verify your record)" type="date" :max="now('Asia/Manila')->toDateString()" />
            <x-form-field name="address" label="Home address / Purok" required maxlength="255" autocomplete="street-address" />
            <x-form-field name="contact_phone" label="Contact number" type="tel" required maxlength="30" autocomplete="tel" />
            <x-form-field name="password" label="Password (at least 8 characters)" type="password" required minlength="8" maxlength="255" autocomplete="new-password" />
            <x-form-field name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />
            <button class="dash-button dash-button-primary auth-submit" type="submit">Request resident access</button>
        </form>
        <p class="mt-4">Already have a barangay-issued account? <a class="auth-text-link" href="{{ route('login') }}">Sign in</a></p>
    </div>
@endsection