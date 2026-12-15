@extends('layouts.dashboard')
@section('title', 'Resident profile')
@section('breadcrumb', 'Resident profile')
@section('content')
    <section class="dash-page-heading" aria-labelledby="resident-profile-title">
        <div>
            <p class="dash-eyebrow">Resident ID · {{ $resident->reference }}</p>
            <h1 id="resident-profile-title">{{ $resident->full_name }}</h1>
            <p class="dash-page-description">{{ $resident->household->number_label }} · {{ $resident->household->purok->name }}</p>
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
                <div><dt>Household number</dt><dd>{{ $resident->household->number_label }}</dd></div>
                <div><dt>Purok</dt><dd><a class="dash-record-link" href="{{ route('puroks.show', $resident->household->purok) }}">{{ $resident->household->purok->name }} · {{ $resident->household->purok->reference }}</a></dd></div>
                <div><dt>Barangay</dt><dd>Balutakay</dd></div>
                <div><dt>Househead</dt><dd>{{ $resident->household->househead?->full_name ?? 'Unassigned' }}</dd></div>
            </dl>
            <a class="dash-panel-link" href="{{ route('households.show', $resident->household) }}">View household profile and members <x-bibms-icon name="arrow-right" /></a>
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
            @if ($resident->account)<x-delete-single type="users" :id="$resident->account->id" label="resident login account" />@endif
            <a class="dash-button dash-button-primary" href="{{ route('residents.account.edit', $resident) }}">{{ $resident->account ? 'Manage resident login' : 'Set up portal access' }}</a>
        </section>
    @endcan
    <a class="dash-button dash-button-secondary mt-4" href="{{ route('residents.index') }}">Back to resident register</a>
    <div class="mt-4"><x-delete-single type="residents" :id="$resident->id" label="resident" /></div>
@endsection