@extends('layouts.dashboard')
@section('title', 'Health appointments')
@section('breadcrumb', 'Health appointments')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Resident service requests</p><h1>Health appointments<span>.</span></h1><p class="dash-page-description">Review requests, confirm schedules, and reply to residents.</p></div><a class="dash-button dash-button-secondary" href="{{ route('health.index') }}">Health records</a></header>
    <form class="dash-filter-form" method="GET" action="{{ route('appointments.index') }}">
        <div><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><option value="">All statuses</option>@foreach(\App\Models\HealthAppointment::STATUS_LABELS as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach</select></div>
        <button class="dash-button dash-button-primary" type="submit">Filter</button>
    </form>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <x-delete-selection type="appointments" />
    <section class="dash-panel dash-register-panel"><div class="table-responsive"><table class="table dash-register-table"><thead><tr>@can('delete-records')<th scope="col" data-delete-for="delete-appointments" hidden>Select</th>@endcan<th>Reference</th><th>Resident</th><th>Service</th><th>Preferred date</th><th>Status</th><th></th></tr></thead><tbody>
        @forelse($appointments as $appointment)<tr>@can('delete-records')<td data-delete-for="delete-appointments" hidden><x-delete-choice type="appointments" :id="$appointment->id" :label="$appointment->reference" /></td>@endcan<td>{{ $appointment->reference }}</td><td>{{ $appointment->resident->full_name }}</td><td>{{ \App\Models\HealthRecord::SERVICE_LABELS[$appointment->service_type] }}</td><td>{{ $appointment->preferred_date->format('M j, Y') }}</td><td>{{ $appointment::STATUS_LABELS[$appointment->status] }}</td><td><a class="dash-record-link" href="{{ route('appointments.show', $appointment) }}">Review</a></td></tr>@empty<tr><td colspan="6">No appointment requests found.</td></tr>@endforelse
    </tbody></table></div><div class="dash-register-pagination">{{ $appointments->links('pagination::bootstrap-5') }}</div></section>
@endsection