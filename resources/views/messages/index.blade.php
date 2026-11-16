@extends('layouts.dashboard')
@section('title', 'Messages')
@section('breadcrumb', 'Messages')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Community communication</p><h1>Messages<span>.</span></h1><p class="dash-page-description">Keep in touch with your barangay and follow your conversations here.</p></div></header>
    @include('messages._navigation')
    <div class="message-summary" aria-label="Unread items">
        <span><strong>{{ $counts['conversations'] }}</strong> unread conversations</span>
        <span><strong>{{ $counts['broadcasts'] }}</strong> unread broadcasts</span>
        @if(auth()->user()->role !== 'resident')<a href="{{ route('messages.requests.index') }}">{{ $counts['requests'] }} pending requests</a>@endif
    </div>
    <section class="dash-panel">
        <h2>{{ $tab === 'broadcasts' ? 'Broadcasts' : 'Your conversations' }}</h2>
        @if($tab === 'conversations')
            <form method="GET" action="{{ route('messages.index') }}" class="message-search">
                <label class="visually-hidden" for="q">Search contact names</label>
                <input class="form-control" id="q" name="q" value="{{ $search }}" placeholder="Search contact names" maxlength="100">
                <button class="dash-button dash-button-secondary" type="submit">Search</button>
            </form>
            <div class="message-list">
                @forelse($threads as $thread)
                    @php($contact = $thread->other(auth()->user()))
                    <a class="message-list-item{{ $thread->unreadBy(auth()->user()) ? ' is-unread' : '' }}" href="{{ route('messages.show', $thread) }}">
                        <span class="dash-avatar">{{ mb_strtoupper(mb_substr($contact->name, 0, 1)) }}</span>
                        <span class="message-list-copy"><strong>{{ $contact->name }}</strong><span>{{ $thread->subject }}</span><small>{{ \App\Models\User::ROLE_LABELS[$contact->role] ?? 'Account unavailable' }} · {{ $thread::STATUSES[$thread->status] }}</small></span>
                        <span class="message-list-meta">@if($thread->unreadBy(auth()->user()))<span class="message-unread-dot" aria-label="Unread"></span>@endif<time>{{ ($thread->last_message_at ?? $thread->updated_at)->timezone('Asia/Manila')->format('M j, g:i A') }}</time></span>
                    </a>
                @empty
                    <p class="message-empty">{{ $search ? 'No conversations match this contact name.' : 'Your conversations will appear here. Choose New message to get started.' }}</p>
                @endforelse
            </div>
            {{ $threads->links() }}
        @else
            <p>Replies go privately to the sender. Other recipients cannot see your reply.</p>
            <div class="message-list">
                @forelse($broadcasts as $broadcast)
                    <a class="message-list-item{{ $broadcast->is_unread ? ' is-unread' : '' }}" href="{{ route('messages.broadcasts.show', $broadcast) }}">
                        <span class="message-list-copy"><strong>{{ $broadcast->subject }}</strong><span>{{ $broadcast->sender->name }}{{ $broadcast->sender_id === auth()->id() ? ' · Sent by you' : '' }}</span></span>
                        <span class="message-list-meta">@if($broadcast->is_unread)<span class="message-unread-dot" aria-label="Unread"></span>@endif<time>{{ $broadcast->created_at->timezone('Asia/Manila')->format('M j, g:i A') }}</time></span>
                    </a>
                @empty
                    <p class="message-empty">No broadcasts yet.</p>
                @endforelse
            </div>
            {{ $broadcasts->links() }}
        @endif
    </section>
@endsection
