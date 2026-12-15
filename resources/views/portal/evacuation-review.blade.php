@extends('layouts.dashboard')
@section('title', $action === 'in' ? 'Confirm check-in' : 'Confirm sign-out')
@section('breadcrumb', 'Evacuation centers / Confirm attendance')
@section('content')
    <header class="dash-page-heading">
        <div><h1>{{ $action === 'in' ? 'Confirm check-in' : 'Confirm sign-out' }}<span>.</span></h1></div>
        <a class="dash-button dash-button-secondary" href="{{ route('portal.evacuations.index') }}">Back to centers</a>
    </header>
    <section class="dash-panel">
        <p class="dash-eyebrow">{{ $center->reference }}</p>
        <h2 class="h5">{{ $center->name }}</h2>
        <p>{{ $center->address }}</p>
        @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        @if ($action === 'in' && ! $center->is_open)
            <p role="status">This center is currently closed to new arrivals.</p>
        @else
            <form method="POST" action="{{ route('portal.evacuations.record') }}">
                @csrf
                <input type="hidden" name="code" value="{{ $code }}">
                <button class="dash-button dash-button-primary" type="submit">{{ $action === 'in' ? 'Record my arrival' : 'Record my departure' }}</button>
            </form>
        @endif
    </section>
@endsection
