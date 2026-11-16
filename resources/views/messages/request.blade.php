@extends('layouts.dashboard')
@section('title', 'Review message request')
@section('breadcrumb', 'Message request')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Permission to connect</p><h1>Message request<span>.</span></h1><p class="dash-page-description">{{ $conversation->userOne->name }} ↔ {{ $conversation->userTwo->name }}</p></div><span class="dash-status">{{ $conversation::STATUSES[$conversation->status] }}</span></header>
    @include('messages._navigation')
    <section class="dash-panel">
        <h2>{{ $conversation->subject }}</h2>
        <p class="small">Requested {{ $conversation->requested_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>
        <p class="message-text">{{ $conversation->request_reason }}</p>
        @if($conversation->review_note)<h3>Review note</h3><p class="message-text">{{ $conversation->review_note }}</p>@endif
        @include('messages._review')
        @if($conversation->includes(auth()->user()))
            <a class="dash-record-link d-inline-block mt-4" href="{{ route('messages.show', $conversation) }}">Open conversation</a>
        @endif
    </section>
@endsection
