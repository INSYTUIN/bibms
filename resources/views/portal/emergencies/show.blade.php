@extends('layouts.dashboard')
@section('title', $incident->reference)
@section('breadcrumb', 'My emergency report')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">{{ $incident->reference }} · {{ $incident::STATUS_LABELS[$incident->status] }}</p><h1>{{ $incident->title }}</h1><p class="dash-page-description">{{ $incident->location }}</p></div></header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <div class="dash-insights-grid">
        <section class="dash-panel"><h2>Report details</h2><p class="dash-record-prose">{{ $incident->description }}</p><p>{{ $incident::CATEGORY_LABELS[$incident->category] }} · {{ $incident->reported_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</p></section>
        <section class="dash-panel"><h2>Barangay updates</h2><ol class="dash-response-history">
            @forelse ($updates as $update)<li><div class="dash-history-heading"><strong>{{ $incident::STATUS_LABELS[$update->status] }}</strong><time>{{ $update->created_at->timezone('Asia/Manila')->format('M j, g:i A') }}</time></div>@if($update->resident_message)<p class="dash-record-prose">{{ $update->resident_message }}</p>@endif</li>@empty<li>Awaiting staff updates.</li>@endforelse
        </ol>{{ $updates->links('pagination::bootstrap-5') }}</section>
    </div>
    <a class="dash-button dash-button-secondary mt-4" href="{{ route('portal.emergencies.index') }}">My reports</a>
@endsection