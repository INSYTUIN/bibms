@extends('layouts.dashboard')
@section('title', 'Resident profile')
@section('breadcrumb', 'Resident profile')
@section('content')
    <section class="dash-page-heading" aria-labelledby="resident-profile-title">
        <div>
            <p class="dash-eyebrow">Resident #{{ $resident->id }}</p>
            <h1 id="resident-profile-title">{{ $resident->full_name }}</h1>
            <p class="dash-page-description">{{ $resident->household->household_no }} · {{ $resident->household->purok }}</p>
        </div>
        @can('manage-residents')<a class="dash-button dash-button-primary" href="{{ route('residents.edit', $resident) }}">Edit resident</a>@endcan
    </section>

    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <div class="dash-insights-grid">
        <section class="dash-panel" aria-labelledby="resident-details-title">
            <div class="dash-panel-heading"><h2 id="resident-details-title">Personal details</h2></div>
            <dl class="dash-profile-details">
                @foreach ([
                    'First name' => $resident->first_name,
                    'Middle name' => $resident->middle_name,
                    'Last name' => $resident->last_name,
                    'Suffix' => $resident->suffix,
                    'Date of birth' => $resident->birth_date?->format('F j, Y'),
                    'Sex' => $resident->sex,
                    'Civil status' => $resident->civil_status,
                    'Contact number' => $resident->contact_phone,
                ] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value ?? 'Not recorded' }}</dd></div>
                @endforeach
            </dl>
        </section>
        <section class="dash-panel" aria-labelledby="resident-household-title">
            <div class="dash-panel-heading"><h2 id="resident-household-title">Household details</h2></div>
            <dl class="dash-profile-details">
                <div><dt>Household number</dt><dd>{{ $resident->household->household_no }}</dd></div>
                <div><dt>Purok / Sitio</dt><dd>{{ $resident->household->purok }}</dd></div>
                <div><dt>Address</dt><dd>{{ $resident->household->address }}</dd></div>
                <div><dt>Household contact</dt><dd>{{ $resident->household->contact_phone ?? 'Not provided' }}</dd></div>
            </dl>
            <a class="dash-panel-link" href="{{ route('residents.index', ['household_id' => $resident->household_id]) }}">View household members <x-bibms-icon name="arrow-right" /></a>
        </section>
    </div>
    @can('access-health')
        <div class="dash-form-actions">
            <a class="dash-button dash-button-primary" href="{{ route('health.create', ['resident_id' => $resident->id]) }}">Record health visit</a>
            <a class="dash-button dash-button-secondary" href="{{ route('health.index', ['resident_id' => $resident->id]) }}">Resident health history</a>
        </div>
    @endcan
    @can('manage-users')
        <section class="dash-panel mt-4"><div class="dash-panel-heading"><h2>Resident portal account</h2></div>
            <p>{{ $resident->account ? $resident->account->email.' · '.($resident->account->role === 'resident' ? 'Active' : 'Suspended') : 'This resident does not have a portal login yet.' }}</p>
            <a class="dash-button dash-button-primary" href="{{ route('residents.account.edit', $resident) }}">{{ $resident->account ? 'Manage resident login' : 'Create resident login' }}</a>
        </section>
    @endcan
    <a class="dash-button dash-button-secondary mt-4" href="{{ route('residents.index') }}">Back to resident register</a>
@endsection