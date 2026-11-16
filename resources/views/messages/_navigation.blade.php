@pushOnce('styles', 'message-styles')
    <link rel="stylesheet" href="{{ asset('css/bibms-messages.css') }}">
@endPushOnce
@php
    $messageSection = match (true) {
        request()->routeIs('messages.requests.*') => 'requests',
        request()->routeIs('messages.broadcasts.create') => 'broadcast-create',
        request()->routeIs('messages.broadcasts.*') => 'broadcasts',
        request()->routeIs('messages.create') => 'create',
        request()->routeIs('messages.index') && request()->query('tab') === 'broadcasts' => 'broadcasts',
        default => 'inbox',
    };
@endphp
<nav class="message-navigation" aria-label="Messaging">
    <a href="{{ route('messages.index') }}" class="dash-button dash-button-{{ $messageSection === 'inbox' ? 'primary' : 'secondary' }}" aria-current="{{ $messageSection === 'inbox' ? 'page' : 'false' }}">Inbox</a>
    <a href="{{ route('messages.index', ['tab' => 'broadcasts']) }}" class="dash-button dash-button-{{ $messageSection === 'broadcasts' ? 'primary' : 'secondary' }}" aria-current="{{ $messageSection === 'broadcasts' ? 'page' : 'false' }}">Broadcasts</a>
    <a href="{{ route('messages.requests.index') }}" class="dash-button dash-button-{{ $messageSection === 'requests' ? 'primary' : 'secondary' }}" aria-current="{{ $messageSection === 'requests' ? 'page' : 'false' }}">Message requests</a>
    <a href="{{ route('messages.create') }}" class="dash-button dash-button-{{ $messageSection === 'create' ? 'primary' : 'secondary' }}" aria-current="{{ $messageSection === 'create' ? 'page' : 'false' }}">New message</a>
    @can('manage-users')
        <a href="{{ route('messages.broadcasts.create') }}" class="dash-button dash-button-{{ $messageSection === 'broadcast-create' ? 'primary' : 'secondary' }}" aria-current="{{ $messageSection === 'broadcast-create' ? 'page' : 'false' }}">Send a broadcast</a>
    @endcan
</nav>
@if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
