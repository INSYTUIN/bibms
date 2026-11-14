@extends('layouts.dashboard')
@section('title', 'My emergency reports')
@section('breadcrumb', 'My emergency reports')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Community safety</p><h1>My emergency reports<span>.</span></h1><p class="dash-page-description">Track your alerts and replies from the barangay.</p></div><a class="dash-button dash-button-primary" href="{{ route('portal.emergencies.create') }}">Report emergency</a></header>
    <section class="dash-panel">
        @forelse ($incidents as $incident)<a class="portal-list-item" href="{{ route('portal.emergencies.show', $incident) }}"><strong>{{ $incident->title }}</strong><span>{{ $incident->reference }} · {{ $incident::STATUS_LABELS[$incident->status] }} · {{ $incident->reported_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</span></a>@empty<p>No emergency reports yet.</p>@endforelse
        {{ $incidents->links('pagination::bootstrap-5') }}
    </section>
@endsection