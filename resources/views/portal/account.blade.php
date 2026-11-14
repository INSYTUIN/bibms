@extends('layouts.dashboard')
@section('title', 'My account')
@section('breadcrumb', 'My account')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Resident portal</p><h1>My account<span>.</span></h1><p class="dash-page-description">{{ auth()->user()->email }}</p></div></header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <section class="dash-panel"><h2>Change password</h2><p>To update your name, email, or resident record, contact the barangay office.</p>
        <form action="{{ route('portal.password.update') }}" method="POST">@csrf @method('PUT')
            <x-form-field type="password" name="current_password" label="Current password" autocomplete="current-password" required />
            <div class="dash-field-grid"><x-form-field type="password" name="password" label="New password (at least 8 characters)" autocomplete="new-password" required minlength="8" maxlength="255" /><x-form-field type="password" name="password_confirmation" label="Confirm new password" autocomplete="new-password" required /></div>
            <button class="dash-button dash-button-primary" type="submit">Update password</button>
        </form>
    </section>
@endsection