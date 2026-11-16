@extends('layouts.dashboard')
@section('title', 'Conversation')
@section('breadcrumb', 'Messages')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">{{ \App\Models\User::ROLE_LABELS[$contact->role] ?? 'Account unavailable' }}</p><h1>{{ $contact->name }}</h1><p class="dash-page-description">{{ $conversation->subject }}</p></div><span class="dash-status" data-message-status>{{ $conversation::STATUSES[$conversation->status] }}</span></header>
    @include('messages._navigation')
    @if($conversation->requested_at)
        <details class="dash-panel mb-3"><summary>Message request details</summary><p class="message-text mt-3">{{ $conversation->request_reason }}</p>@if($conversation->review_note)<p class="message-text">{{ $conversation->review_note }}</p>@endif
            @if($canReview)<a class="dash-record-link" href="{{ route('messages.requests.show', $conversation) }}">Review message permission</a>@endif
        </details>
    @endif
    <section class="dash-panel message-conversation" @if($latestPage) data-message-thread data-feed-url="{{ route('messages.feed', $conversation) }}" data-read-url="{{ route('messages.read', $conversation) }}" data-last-id="{{ $lastId }}" @endif>
        @if(!$latestPage)<p>You are viewing earlier messages. <a href="{{ route('messages.show', $conversation) }}">Return to the latest messages</a></p>@endif
        <div class="message-log" data-message-log role="log" aria-label="Conversation messages" aria-live="polite" tabindex="0">
            @forelse($messages->getCollection()->reverse() as $message)
                <article class="message-bubble{{ $message->kind === 'system' ? ' is-system' : ($message->sender_id === auth()->id() ? ' is-mine' : '') }}" data-message-id="{{ $message->id }}">
                    <div class="message-bubble-meta"><strong>{{ $message->sender?->name ?? 'System' }}</strong><time>{{ $message->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</time></div>
                    <p class="message-text">{{ $message->body }}</p>
                </article>
            @empty
                <p class="message-empty" data-message-empty>{{ $conversation->status === 'pending' ? 'Your request is awaiting approval. No chat messages have been sent.' : 'Your messages will appear here.' }}</p>
            @endforelse
        </div>
        {{ $messages->links() }}
        @if($latestPage)
            <p class="small message-connection" data-message-connection role="status">Messages refresh automatically.</p>
            <p class="small" data-message-locked @if($canSend) hidden @endif>Sending is unavailable while permission is pending, withdrawn, or either account is inactive.</p>
            <form action="{{ route('messages.send', $conversation) }}" method="POST">
                @csrf
                <input type="hidden" name="client_token" value="{{ $clientToken }}">
                <fieldset data-message-composer @disabled(!$canSend)>
                    <x-form-field type="textarea" name="body" label="Your message" required maxlength="5000" rows="3" />
                    <button class="dash-button dash-button-primary" type="submit">Send message</button>
                </fieldset>
            </form>
        @endif
    </section>
@endsection
