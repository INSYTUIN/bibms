@extends('layouts.dashboard')
@section('title', 'Resident login')
@section('breadcrumb', 'Resident login')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Verified resident access</p><h1>{{ $resident->full_name }}</h1><p class="dash-page-description">{{ $account ? 'Manage this resident login.' : 'Give this resident a registration ID so they can create their account.' }}</p></div><a class="dash-button dash-button-secondary" href="{{ route('residents.show', $resident) }}">Resident profile</a></header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->has('registration_id'))
        <div class="alert alert-danger" role="alert">{{ $errors->first('registration_id') }}</div>
    @endif
    @unless ($account)
        <section class="dash-panel mb-4">
            <h2 class="h5">Portal registration ID</h2>
            @if ($registrationId)
                <div class="alert alert-success">
                    @if ($registrationQr)
                        <div class="mb-3">
                            <p>Ask {{ $resident->full_name }} to scan this QR code with their phone camera.</p>
                            <x-qr-display :image="$registrationQr" title="Resident account registration"
                                          alt="Private portal registration QR code"
                                          :filename="$resident->reference.'-registration.svg'" :size="280" />
                            @if ($registrationUsesLoopback)
                                <p class="small mb-0 mt-2">This QR points to the address on this computer. Open the barangay site at an address the phone can reach before issuing a QR for phone scanning.</p>
                            @endif
                        </div>
                    @endif
                    <label class="form-label" for="issued-registration-id">Registration ID for manual entry</label>
                    <input class="form-control font-monospace" id="issued-registration-id" value="{{ $registrationId }}" readonly autocomplete="off">
                    <p class="mb-0 mt-2 small">Give the QR code or ID privately to the resident. Both are shown once and expire after 30 days or when used.</p>
                </div>
            @elseif ($resident->portal_registration_expires_at?->isFuture())
                <p>A registration ID is valid until {{ $resident->portal_registration_expires_at->copy()->timezone('Asia/Manila')->format('M j, Y, g:i A') }} Manila time. Issuing a new ID cancels it.</p>
            @endif
            <p>The resident enters this ID on the registration page, confirms their name, then chooses their email and password.</p>
            <form action="{{ route('residents.account.issue-registration', $resident) }}" method="POST">
                @csrf
                <button class="dash-button dash-button-primary" type="submit">{{ $resident->portal_registration_expires_at?->isFuture() ? 'Replace registration ID' : 'Issue registration ID' }}</button>
            </form>
        </section>
    @endunless
    <section class="dash-panel">
        @unless ($account)
            <h2 class="h5">Create an account for the resident</h2>
            <p>Use this option if the resident needs you to set up their login directly.</p>
        @endunless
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