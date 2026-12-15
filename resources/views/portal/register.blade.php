@extends('layouts.auth')
@section('title', 'Resident registration')
@section('content')
    <div class="auth-form-wrap">
        <header class="auth-form-heading">
            <h1>Create your resident account<span>.</span></h1>
            @isset($resident)
                <p>Check that this is your barangay record before choosing your sign-in details.</p>
            @else
                <p>Enter the full registration ID the barangay gave you.</p>
            @endisset
        </header>
        @isset($resident)
            <div class="dash-panel mb-4">
                <dl class="dash-profile-details mb-0">
                    <div><dt>Registered name</dt><dd class="text-break">{{ $resident->full_name }}</dd></div>
                    <div><dt>Resident ID</dt><dd>{{ $resident->reference }}</dd></div>
                </dl>
            </div>
            @error('registration_confirmation')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
            <form action="{{ route('resident-register.store') }}" method="POST">
                @csrf
                <input type="hidden" name="registration_confirmation" value="{{ $confirmation }}">
                <x-form-field name="email" label="Email address" type="email" required maxlength="255" autocomplete="email" />
                <x-form-field name="password" label="Password (at least 8 characters)" type="password" required minlength="8" maxlength="72" autocomplete="new-password" />
                @unless ($scanned)
                    <x-form-field name="password_confirmation" label="Confirm password" type="password" required maxlength="72" autocomplete="new-password" />
                @endunless
                <button class="dash-button dash-button-primary auth-submit" type="submit">Confirm and create account</button>
            </form>
            <p class="mt-3"><a class="auth-text-link" href="{{ route('resident-register') }}">Use a different registration ID</a></p>
        @else
            <form action="{{ route('resident-register.check') }}" method="POST" data-registration-scan="{{ route('resident-register.scan') }}">
                @csrf
                <x-form-field name="registration_id" label="Resident registration ID" type="password" required maxlength="50" autocomplete="off" spellcheck="false" />
                <button class="dash-button dash-button-primary auth-submit" type="submit">Check my record</button>
            </form>
            @pushOnce('scripts', 'resident-registration-scan')
                <script src="{{ asset('js/bibms-registration-scan.js') }}" defer></script>
            @endPushOnce
            <p class="mt-3">Need a registration ID? Ask the barangay office for one.</p>
        @endisset
        <p class="mt-3">Already have an account? <a class="auth-text-link" href="{{ route('login') }}">Sign in</a></p>
    </div>
@endsection
