@extends('layouts.dashboard')
@section('title', 'My appointments')
@section('breadcrumb', 'Health appointments')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Health center</p><h1>My appointments<span>.</span></h1><p class="dash-page-description">Appointment requests become bookings after the health center confirms a schedule.</p></div><a class="dash-button dash-button-primary" href="{{ route('portal.appointments.create') }}">Request appointment</a></header>
    <section class="dash-panel">
        @forelse ($appointments as $appointment)
            <a class="portal-list-item" href="{{ route('portal.appointments.show', $appointment) }}"><strong>{{ \App\Models\HealthRecord::SERVICE_LABELS[$appointment->service_type] }}</strong><span>{{ $appointment->reference }} · {{ $appointment::STATUS_LABELS[$appointment->status] }} · Preferred {{ $appointment->preferred_date->format('M j, Y') }}</span></a>
        @empty<p>No appointment requests yet.</p>@endforelse
        {{ $appointments->links('pagination::bootstrap-5') }}
    </section>
@endsection