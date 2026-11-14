@extends('layouts.dashboard')
@section('title', 'Report an emergency')
@section('breadcrumb', 'Report emergency')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Community safety</p><h1>Report an emergency<span>.</span></h1><p class="dash-page-description">Tell the barangay what happened and where help is needed.</p></div></header>
    <div class="alert alert-warning" role="note">For immediate danger, contact emergency responders directly. Online reports require staff review and do not guarantee immediate dispatch.</div>
    <section class="dash-panel"><form action="{{ route('portal.emergencies.store') }}" method="POST">@csrf
        <x-form-field name="title" label="What happened?" required maxlength="150" placeholder="Brief description of the emergency" />
        <div class="dash-field-grid">
            <x-form-field type="select" name="category" label="Emergency type" required><option value="">Select a type</option>@foreach (\App\Models\EmergencyIncident::CATEGORY_LABELS as $value => $label)<option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>@endforeach</x-form-field>
            <x-form-field type="tel" name="contact_phone" label="Contact number" :value="auth()->user()->resident->contact_phone" required maxlength="30" />
        </div>
        <x-form-field name="location" label="Exact location / nearby landmark" required maxlength="255" />
        <x-form-field type="textarea" name="description" label="Details (what help is needed?)" required rows="5" maxlength="5000" />
        <div class="dash-form-actions"><button class="dash-button dash-button-danger" type="submit">Submit emergency report</button><a class="dash-button dash-button-secondary" href="{{ route('portal.emergencies.index') }}">Back to my reports</a></div>
    </form></section>
@endsection