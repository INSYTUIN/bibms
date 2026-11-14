@extends('layouts.dashboard')
@section('title', 'Request appointment')
@section('breadcrumb', 'Request appointment')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Health center</p><h1>Request an appointment<span>.</span></h1><p class="dash-page-description">Choose a preferred date within the next 180 days. Staff will confirm the available schedule.</p></div></header>
    <section class="dash-panel"><form action="{{ route('portal.appointments.store') }}" method="POST">@csrf
        <x-form-field type="select" name="service_type" label="Health service" required><option value="">Select a service</option>@foreach (\App\Models\HealthRecord::SERVICE_LABELS as $value => $label)<option value="{{ $value }}" @selected(old('service_type') === $value)>{{ $label }}</option>@endforeach</x-form-field>
        <div class="dash-field-grid">
            <x-form-field type="date" name="preferred_date" label="Preferred date" :min="now('Asia/Manila')->toDateString()" :max="now('Asia/Manila')->addDays(180)->toDateString()" required />
            <x-form-field type="select" name="preferred_period" label="Preferred period" required>@foreach (\App\Models\HealthAppointment::PERIOD_LABELS as $value => $label)<option value="{{ $value }}" @selected(old('preferred_period') === $value)>{{ $label }}</option>@endforeach</x-form-field>
        </div>
        <x-form-field type="tel" name="contact_phone" label="Contact number" :value="auth()->user()->resident->contact_phone" required maxlength="30" />
        <x-form-field type="textarea" name="appointment_reason" label="Reason for visit (optional)" rows="4" maxlength="2000" />
        <p class="form-text">Your reason is visible only to you and authorized health staff. If the form needs corrections, please re-enter it.</p>
        <div class="dash-form-actions"><button class="dash-button dash-button-primary" type="submit">Send appointment request</button><a class="dash-button dash-button-secondary" href="{{ route('portal.appointments.index') }}">My appointments</a></div>
    </form></section>
@endsection