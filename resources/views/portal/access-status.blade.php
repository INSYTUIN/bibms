@extends('layouts.dashboard')
@section('title', 'Resident account request')
@section('breadcrumb', 'Account verification')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Resident access</p><h1>Account verification<span>.</span></h1><p class="dash-page-description">Your registration has been received by the barangay.</p></div></header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <section class="dash-panel">
        <h2>{{ $accessRequest->status === 'approved' && !auth()->user()->can('access-portal') ? 'Portal access suspended' : $accessRequest::STATUS_LABELS[$accessRequest->status] }}</h2>
        <p>Signed in as {{ auth()->user()->email }}. Staff verify requests against the resident register before activating portal access.</p>
        @if ($accessRequest->review_message)<p class="dash-record-prose">{{ $accessRequest->review_message }}</p>@endif
        @if (auth()->user()->can('access-portal'))
            <a class="dash-button dash-button-primary" href="{{ route('portal.index') }}">Open resident portal</a>
        @else
            <p>Check this page for updates. Contact the barangay office if you need help with verification.</p>
            <a class="dash-button dash-button-secondary" href="{{ route('resident-access.status') }}">Check status</a>
        @endif
    </section>
@endsection