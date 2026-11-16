@extends('layouts.dashboard')
@section('title', 'New message')
@section('breadcrumb', 'New message')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Community communication</p><h1>Start a conversation<span>.</span></h1><p class="dash-page-description">{{ auth()->user()->role === 'resident' ? 'Choose a staff member or administrator and request permission to message them.' : 'Choose a contact to send a private message.' }}</p></div></header>
    @include('messages._navigation')
    <div class="message-compose-grid">
        <section class="dash-panel">
            <h2>Choose a contact</h2>
            <form method="GET" action="{{ route('messages.create') }}" class="message-search">
                <label class="visually-hidden" for="q">Search names</label><input id="q" class="form-control" name="q" value="{{ $search }}" placeholder="Search names" maxlength="100">
                <button type="submit" class="dash-button dash-button-secondary">Search</button>
            </form>
            <div class="message-list">
                @forelse($contacts as $contact)
                    <a class="message-list-item{{ $recipient?->id === $contact->id ? ' is-chosen' : '' }}" href="{{ route('messages.create', ['recipient' => $contact->id, 'q' => $search]) }}">
                        <span class="dash-avatar">{{ mb_strtoupper(mb_substr($contact->name, 0, 1)) }}</span>
                        <span class="message-list-copy"><strong>{{ $contact->name }}</strong><small>{{ \App\Models\User::ROLE_LABELS[$contact->role] }}</small></span>
                    </a>
                @empty
                    <p class="message-empty">No eligible contacts found.</p>
                @endforelse
            </div>
            {{ $contacts->links() }}
            @if(auth()->user()->role === 'finance')<p class="small mt-3">Residents appear after their message request to you is approved.</p>@endif
            @if(auth()->user()->role === 'emergency')<p class="small mt-3">Resident contacts include emergency report submitters and residents with approved requests.</p>@endif
            @if(auth()->user()->role === 'health')<p class="small mt-3">Resident contacts include patients with appointments or health records and residents with approved requests.</p>@endif
        </section>
        <section class="dash-panel align-self-start">
            @if($recipient)
                <h2>{{ $recipient->name }}</h2><p>{{ \App\Models\User::ROLE_LABELS[$recipient->role] }}</p>
                @if($existing)<p><a class="dash-record-link" href="{{ route('messages.show', $existing) }}">Open existing conversation</a></p>@endif
                @if(auth()->user()->role === 'resident' && in_array($existing?->status, ['pending', 'approved'], true))
                    <p>{{ $existing->status === 'pending' ? 'Your request is awaiting approval. You can send messages when it is approved.' : 'You already have permission to message this contact. Open your conversation to reply.' }}</p>
                @else
                    <form method="POST" action="{{ route('messages.store') }}">
                        @csrf
                        <input type="hidden" name="recipient_id" value="{{ $recipient->id }}">
                        <input type="hidden" name="client_token" value="{{ $clientToken }}">
                        <x-form-field name="subject" label="Subject" :value="$subject" required maxlength="120" />
                        @if(auth()->user()->role === 'resident')
                            <p class="small">Explain why you want to get in touch. This request can be reviewed by the recipient and administrators. Chat messages stay locked until approval. Please wait 24 hours between repeated requests.</p>
                            <x-form-field type="textarea" name="request_reason" label="Reason for requesting a conversation" required minlength="5" maxlength="1000" rows="5" />
                            <button class="dash-button dash-button-primary" type="submit">Send message request</button>
                        @else
                            @if($recipient->role === 'resident')<p class="small">Starting this conversation gives this resident permission to reply to you.</p>@endif
                            <x-form-field type="textarea" name="body" label="Message" required maxlength="5000" rows="6" />
                            <button class="dash-button dash-button-primary" type="submit">Send message</button>
                        @endif
                    </form>
                @endif
            @else
                <h2>Your next conversation</h2><p>Select a contact to write a message.</p>
            @endif
        </section>
    </div>
@endsection
