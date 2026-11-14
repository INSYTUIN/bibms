@extends('layouts.dashboard')
@section('title', $appointment->reference)
@section('breadcrumb', 'My appointment')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Health center</p><h1>{{ $appointment->reference }}</h1><p class="dash-page-description">Check this page for your confirmed schedule and health center replies.</p></div></header>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @include('appointments._details')
    <div class="dash-form-actions">
        <a class="dash-button dash-button-secondary" href="{{ route('portal.appointments.index') }}">My appointments</a>
        @if(in_array($appointment->status, ['requested', 'confirmed'], true))
            <form action="{{ route('portal.appointments.update', $appointment) }}" method="POST">@csrf @method('PUT')<input type="hidden" name="version" value="{{ $appointment->version }}"><button class="dash-button dash-button-danger" type="submit">Cancel this appointment</button></form>
        @endif
    </div>
@endsection