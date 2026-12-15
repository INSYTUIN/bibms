@extends('layouts.dashboard')
@section('title', $appointment->reference)
@section('breadcrumb', 'Appointment review')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">{{ $appointment->reference }}</p><h1>{{ $appointment->resident->full_name }}</h1><p class="dash-page-description">{{ $appointment->resident->household->number_label }} · {{ $appointment->resident->household->purok->name }}</p></div><a class="dash-button dash-button-secondary" href="{{ route('appointments.index') }}">All appointments</a></header>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @include('messages._contact', ['messageSubject' => 'Health appointment '.$appointment->reference])
    <div class="dash-insights-grid"><div>@include('appointments._details')</div>
        @if(count($appointment::TRANSITIONS[$appointment->status]) > 0)
            <section class="dash-panel align-self-start"><h2>Reply and update schedule</h2><p>Messages in this form are visible to the resident.</p>
                <form action="{{ route('appointments.update', $appointment) }}" method="POST">@csrf @method('PUT')
                    <input type="hidden" name="version" value="{{ $appointment->version }}">
                    <x-form-field type="select" name="status" label="New status" required>@foreach($appointment::TRANSITIONS[$appointment->status] as $value)<option value="{{ $value }}" @selected(old('status') === $value)>{{ $appointment::STATUS_LABELS[$value] }}</option>@endforeach</x-form-field>
                    <x-form-field type="datetime-local" name="scheduled_at" label="Schedule in Manila (required when confirming)" :value="$appointment->scheduled_at?->timezone('Asia/Manila')->format('Y-m-d\TH:i')" />
                    <x-form-field type="textarea" name="resident_message" label="Message to resident" required maxlength="2000" rows="5" />
                    <button class="dash-button dash-button-primary" type="submit">Save and send portal update</button>
                </form>
            </section>
        @endif
    </div>
    <div class="mt-4"><x-delete-single type="appointments" :id="$appointment->id" label="appointment" /></div>
@endsection