@extends('layouts.auth')

@section('title', 'Reset password')

@section('content')
    <div class="auth-form-wrap">
        <span class="auth-access-label"><x-bibms-icon name="lock" /> Account recovery</span>
        <header class="auth-form-heading">
            <p class="dash-eyebrow">Your barangay workspace</p>
            <h1>A fresh start<span>.</span></h1>
            <p>Choose a new password for your barangay account and confirm it below.</p>
        </header>

        <form method="POST" action="{{ route('password.update') }}" class="auth-form">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div class="auth-field">
                <label for="email">Email address</label>
                <div class="auth-input-wrap">
                    <span class="auth-input-icon"><x-bibms-icon name="mail" /></span>
                    <input id="email" type="email" name="email" value="{{ old('email', $email ?? '') }}"
                           @class(['auth-input', 'is-invalid' => $errors->has('email')])
                           placeholder="you@example.com" required autocomplete="email" autofocus
                           aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                           @if ($errors->has('email')) aria-describedby="email-error" @endif>
                </div>
                @error('email')<p class="auth-field-error" id="email-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="auth-field">
                <label for="password">New password</label>
                <div class="auth-input-wrap">
                    <span class="auth-input-icon"><x-bibms-icon name="lock" /></span>
                    <input id="password" type="password" name="password"
                           @class(['auth-input', 'auth-password-input', 'is-invalid' => $errors->has('password')])
                           placeholder="Enter a new password" required autocomplete="new-password"
                           aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                           @if ($errors->has('password')) aria-describedby="password-error" @endif>
                    <button class="auth-password-toggle" type="button" data-password-toggle data-password-label="new password"
                            aria-label="Show new password" aria-controls="password" aria-pressed="false" hidden>
                        <span data-password-show><x-bibms-icon name="eye" /></span>
                        <span data-password-hide hidden><x-bibms-icon name="eye-off" /></span>
                    </button>
                </div>
                @error('password')<p class="auth-field-error" id="password-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="auth-field">
                <label for="password-confirm">Confirm new password</label>
                <div class="auth-input-wrap">
                    <span class="auth-input-icon"><x-bibms-icon name="lock" /></span>
                    <input id="password-confirm" type="password" name="password_confirmation"
                           @class(['auth-input', 'auth-password-input', 'is-invalid' => $errors->has('password_confirmation')])
                           placeholder="Repeat your new password" required autocomplete="new-password"
                           aria-invalid="{{ $errors->has('password_confirmation') ? 'true' : 'false' }}"
                           @if ($errors->has('password_confirmation')) aria-describedby="password-confirm-error" @endif>
                    <button class="auth-password-toggle" type="button" data-password-toggle data-password-label="password confirmation"
                            aria-label="Show password confirmation" aria-controls="password-confirm" aria-pressed="false" hidden>
                        <span data-password-show><x-bibms-icon name="eye" /></span>
                        <span data-password-hide hidden><x-bibms-icon name="eye-off" /></span>
                    </button>
                </div>
                @error('password_confirmation')<p class="auth-field-error" id="password-confirm-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="auth-form-options">
                <a class="auth-text-link" href="{{ route('login') }}">Back to sign in</a>
            </div>
            <button type="submit" class="dash-button dash-button-primary auth-submit">
                Reset password <x-bibms-icon name="arrow-right" />
            </button>
        </form>

        <div class="auth-account-help">
            <span class="auth-help-icon"><x-bibms-icon name="help" /></span>
            <p><strong>Link expired?</strong><br><a class="auth-text-link" href="{{ route('password.request') }}">Request a new reset link</a> and use the most recent email.</p>
        </div>
        <p class="auth-form-footnote"><span></span> Working together for Barangay Balutakay.</p>
    </div>
@endsection
