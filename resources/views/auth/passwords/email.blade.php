@extends('layouts.auth')

@section('title', 'Forgot password')

@section('content')
    <div class="auth-form-wrap">
        <span class="auth-access-label"><x-bibms-icon name="lock" /> Account recovery</span>
        <header class="auth-form-heading">
            <p class="dash-eyebrow">Your barangay workspace</p>
            <h1>Forgot password<span>?</span></h1>
            <p>Enter your account's email address and we'll send you a link to reset your password.</p>
        </header>

        @if (session('status'))
            <div class="auth-notice" role="status">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="auth-form">
            @csrf
            <div class="auth-field">
                <label for="email">Email address</label>
                <div class="auth-input-wrap">
                    <span class="auth-input-icon"><x-bibms-icon name="mail" /></span>
                    <input id="email" type="email" name="email" value="{{ old('email') }}"
                           @class(['auth-input', 'is-invalid' => $errors->has('email')])
                           placeholder="you@example.com" required autocomplete="email" autofocus
                           aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                           @if ($errors->has('email')) aria-describedby="email-error" @endif>
                </div>
                @error('email')<p class="auth-field-error" id="email-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="auth-form-options">
                <a class="auth-text-link" href="{{ route('login') }}">Back to sign in</a>
            </div>
            <button type="submit" class="dash-button dash-button-primary auth-submit">
                Send reset link <x-bibms-icon name="arrow-right" />
            </button>
        </form>

        <div class="auth-account-help">
            <span class="auth-help-icon"><x-bibms-icon name="mail" /></span>
            <p><strong>Check your inbox.</strong><br>If the email doesn't arrive, check your spam folder and make sure you entered your registered email address.</p>
        </div>
        <p class="auth-form-footnote"><span></span> Working together for Barangay Balutakay.</p>
    </div>
@endsection
