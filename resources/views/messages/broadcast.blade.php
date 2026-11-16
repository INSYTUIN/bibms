@extends('layouts.dashboard')
@section('title', 'Broadcast message')
@section('breadcrumb', 'Broadcast message')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Broadcast from {{ $broadcast->sender->name }}</p><h1>{{ $broadcast->subject }}</h1><p class="dash-page-description">{{ $broadcast->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}@if($sent) · {{ $broadcast->recipient_count }} recipients · {{ $broadcast::AUDIENCES[$broadcast->audience] }}@endif</p></div></header>
    @include('messages._navigation')
    <section class="dash-panel">
        <p class="message-text">{{ $broadcast->body }}</p>
    </section>
    @if($canReply)
        <section class="dash-panel mt-4"><h2>Reply privately</h2><p>Only you and {{ $broadcast->sender->name }} will see this conversation.</p>
            <form action="{{ route('messages.broadcasts.reply', $broadcast) }}" method="POST">
                @csrf<input type="hidden" name="client_token" value="{{ $clientToken }}">
                <x-form-field type="textarea" name="body" label="Your reply" required maxlength="5000" rows="4" />
                <button class="dash-button dash-button-primary" type="submit">Send private reply</button>
            </form>
        </section>
    @endif
@endsection
