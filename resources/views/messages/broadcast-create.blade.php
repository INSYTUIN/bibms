@extends('layouts.dashboard')
@section('title', 'Send a broadcast')
@section('breadcrumb', 'Broadcast message')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Barangay administration</p><h1>Send a broadcast<span>.</span></h1><p class="dash-page-description">Reach everyone or choose an audience. Each account receives a private copy in their inbox.</p></div></header>
    @include('messages._navigation')
    <section class="dash-panel">
        <form action="{{ route('messages.broadcasts.store') }}" method="POST">
            @csrf
            <input type="hidden" name="client_token" value="{{ $clientToken }}">
            <x-form-field type="select" name="audience" label="Send to" required>@foreach(\App\Models\MessageBroadcast::AUDIENCES as $value => $label)<option value="{{ $value }}" @selected(old('audience') === $value)>{{ $label }}</option>@endforeach</x-form-field>
            <x-form-field name="subject" label="Subject" required maxlength="120" />
            <x-form-field type="textarea" name="body" label="Message" required maxlength="5000" rows="7" />
            <p class="small">Only active accounts at the time of sending receive this broadcast. Recipients can reply to you privately.</p>
            <button class="dash-button dash-button-primary" type="submit">Send broadcast</button>
        </form>
    </section>
@endsection
