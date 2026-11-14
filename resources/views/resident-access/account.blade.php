@extends('layouts.dashboard')
@section('title', 'Resident login')
@section('breadcrumb', 'Resident login')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Verified resident access</p><h1>{{ $resident->full_name }}</h1><p class="dash-page-description">{{ $account ? 'Manage this resident login.' : 'Issue a login linked to this resident record.' }}</p></div><a class="dash-button dash-button-secondary" href="{{ route('residents.show', $resident) }}">Resident profile</a></header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <section class="dash-panel">
        <p>Give account credentials directly to the verified resident. Residents can change their password after signing in.</p>
        <form action="{{ route($account ? 'residents.account.update' : 'residents.account.store', $resident) }}" method="POST">@csrf @if($account) @method('PUT') @endif
            <x-form-field name="email" type="email" label="Sign-in email" :value="$account?->email" required maxlength="255" autocomplete="off" />
            @if ($account)
                <x-form-field type="select" name="access" label="Portal access" required><option value="active" @selected(old('access', $account->role === 'resident' ? 'active' : 'suspended') === 'active')>Active</option><option value="suspended" @selected(old('access', $account->role === 'resident' ? 'active' : 'suspended') === 'suspended')>Suspended</option></x-form-field>
            @endif
            <div class="dash-field-grid">
                <x-form-field name="password" type="password" :label="$account ? 'New password (leave blank to keep current)' : 'Initial password'" :required="!$account" minlength="8" maxlength="255" autocomplete="new-password" />
                <x-form-field name="password_confirmation" type="password" label="Confirm password" :required="!$account" autocomplete="new-password" />
            </div>
            <button class="dash-button dash-button-primary" type="submit">{{ $account ? 'Update account' : 'Create resident login' }}</button>
        </form>
    </section>
@endsection