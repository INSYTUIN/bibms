@extends('layouts.dashboard')
@section('title', 'Notifications')
@section('breadcrumb', 'Notifications')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Stay connected</p><h1>Notifications<span>.</span></h1><p class="dash-page-description">{{ $unread }} unread {{ $unread === 1 ? 'notification' : 'notifications' }}. Updates for your barangay account, all in one place.</p></div>
        @if($unread)<form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="dash-button dash-button-secondary" type="submit">Mark all as read</button></form>@endif
    </header>
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    <nav class="dash-subnav" aria-label="Notification filter">
        @foreach(['all' => 'All notifications', 'unread' => 'Unread'] as $value => $label)
            <a class="dash-button dash-button-{{ $filter === $value ? 'primary' : 'secondary' }}" href="{{ route('notifications.index', ['filter' => $value]) }}" @if($filter === $value) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="dash-panel">
        @forelse($items as $notification)
            <article class="dash-notification-row{{ $notification->read_at === null ? ' is-unread' : '' }}">
                <form method="POST" action="{{ route('notifications.open', $notification->id) }}">
                    @csrf
                    <button class="dash-notification-open" type="submit">
                        <span class="dash-notification-row-copy"><strong>{{ $notification->data['title'] }}@if($notification->read_at === null)<span class="dash-notification-dot" aria-label="Unread"></span>@endif</strong><span>{{ $displayMessages[$notification->id] }}</span><time>{{ $notification->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</time></span>
                        <x-bibms-icon name="arrow-right" />
                    </button>
                </form>
                @if($notification->read_at === null)
                    <form method="POST" action="{{ route('notifications.read', $notification->id) }}">@csrf<button class="dash-notification-mark" type="submit">Mark as read</button></form>
                @endif
            </article>
        @empty
            <p class="dash-notification-empty">{{ $filter === 'unread' ? 'You are all caught up. No unread notifications.' : 'Your notifications will appear here when there are new updates.' }}</p>
        @endforelse
        {{ $items->links() }}
    </section>
@endsection
