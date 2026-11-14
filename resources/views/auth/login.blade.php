@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')
    <div class="auth-form-wrap">
        <span class="auth-access-label"><x-bibms-icon name="lock" /> Staff &amp; resident access</span>
        <header class="auth-form-heading">
            <p class="dash-eyebrow">Your barangay workspace</p>
            <h1>Welcome back<span>.</span></h1>
            <p>Sign in to connect with your barangay.</p>
        </header>

        @if (session('status'))
            <div class="auth-notice" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="auth-notice auth-notice-error" role="alert">Please check your sign-in details and try again.</div>
        @endif

        <form method="POST" action="{{ route('login') }}" class="auth-form">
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
                @error('email')<p class="auth-field-error" id="email-error">{{ $message }}</p>@enderror
            </div>

            <div class="auth-field">
                <label for="password">Password</label>
                <div class="auth-input-wrap">
                    <span class="auth-input-icon"><x-bibms-icon name="lock" /></span>
                    <input id="password" type="password" name="password"
                           @class(['auth-input', 'auth-password-input', 'is-invalid' => $errors->has('password')])
                           placeholder="Enter your password" required autocomplete="current-password"
                           aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                           @if ($errors->has('password')) aria-describedby="password-error" @endif>
                    <button class="auth-password-toggle" type="button" data-password-toggle
                            aria-label="Show password" aria-controls="password" hidden>
                        <span data-password-show><x-bibms-icon name="eye" /></span>
                        <span data-password-hide hidden><x-bibms-icon name="eye-off" /></span>
                    </button>
                </div>
                @error('password')<p class="auth-field-error" id="password-error">{{ $message }}</p>@enderror
            </div>

            <div class="auth-form-options">
                <label class="auth-remember" for="remember">
                    <input type="checkbox" name="remember" id="remember" @checked(old('remember'))>
                    <span>Remember me</span>
                </label>
                @if (Route::has('password.request'))
                    <a class="auth-text-link" href="{{ route('password.request') }}">Forgot password?</a>
                @endif
            </div>

            <button type="submit" class="dash-button dash-button-primary auth-submit">
                Sign in <x-bibms-icon name="arrow-right" />
            </button>
        </form>

        <div class="auth-account-help">
            <span class="auth-help-icon"><x-bibms-icon name="help" /></span>
            <p><strong>Need access to the workspace?</strong><br>Ask the barangay for an account or <a class="auth-text-link" href="{{ route('resident-register') }}">register as a resident</a>.</p>
        </div>
        <p class="auth-form-footnote"><span></span> Working together for Barangay Balutakay.</p>
    </div>
@endsection