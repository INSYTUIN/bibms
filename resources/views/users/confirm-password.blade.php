@extends('layouts.dashboard')
@section('title', 'Confirm admin password')
@section('breadcrumb', 'Staff accounts / Confirm access')
@section('content')
    <header class="dash-page-heading">
        <div><p class="dash-eyebrow">Account security</p><h1>Confirm your password<span>.</span></h1><p class="dash-page-description">Enter your current admin password to {{ $action === 'create' ? 'open staff registration' : ($user->is(auth()->user()) ? 'edit your admin account' : 'edit a staff account') }}.</p></div>
        <a class="dash-button dash-button-secondary" href="{{ route('users.index') }}">Cancel</a>
    </header>
    <form class="dash-panel dash-household-form" method="POST" action="{{ route('users.confirm.store', ['action' => $action, 'user' => $user?->id]) }}">
        @csrf
        <label class="form-label" for="current_password">Your current admin password</label>
        <x-password-input id="current_password" name="current_password" label="current admin password" required maxlength="255"
                          autofocus autocomplete="current-password" class="{{ $errors->has('current_password') ? 'is-invalid' : '' }}"
                          aria-invalid="{{ $errors->has('current_password') ? 'true' : 'false' }}"
                          aria-describedby="admin-password-help{{ $errors->has('current_password') ? ' current-password-error' : '' }}" />
        @error('current_password')<div class="invalid-feedback d-block" id="current-password-error">{{ $message }}</div>@enderror
        <p class="form-text" id="admin-password-help">After confirmation, you can complete this one {{ $action === 'create' ? 'registration' : 'account edit' }} within five minutes. Opening another account requires a new password check.</p>
        <div class="dash-form-actions"><button class="dash-button dash-button-primary" type="submit">Confirm and continue</button><a class="dash-button dash-button-secondary" href="{{ route('users.index') }}">Cancel</a></div>
    </form>
@endsection