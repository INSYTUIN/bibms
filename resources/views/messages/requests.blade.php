@extends('layouts.dashboard')
@section('title', 'Message requests')
@section('breadcrumb', 'Message requests')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Permission to connect</p><h1>Message requests<span>.</span></h1><p class="dash-page-description">{{ auth()->user()->role === 'admin' ? 'Review resident requests across the barangay. Private conversations remain visible to their participants.' : (auth()->user()->role === 'resident' ? 'Track your requests to contact staff and administrators.' : 'Approve or decline resident requests addressed to you.') }}</p></div></header>
    @include('messages._navigation')
    <section class="dash-panel">
        <form method="GET" class="message-search" action="{{ route('messages.requests.index') }}">
            <label class="visually-hidden" for="status">Request status</label>
            <select class="form-select" id="status" name="status">@foreach(['pending' => 'Awaiting approval', 'approved' => 'Approved', 'declined' => 'Declined', 'revoked' => 'Permission withdrawn', 'all' => 'All requests'] as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach</select>
            <button class="dash-button dash-button-secondary" type="submit">Filter</button>
        </form>
        <div class="message-list">
            @forelse($requests as $item)
                <a class="message-list-item" href="{{ route('messages.requests.show', $item) }}">
                    <span class="message-list-copy"><strong>{{ $item->userOne->name }} ↔ {{ $item->userTwo->name }}</strong><span>{{ $item->subject }}</span><small>{{ $item::STATUSES[$item->status] }}</small></span>
                    <time>{{ $item->requested_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</time>
                </a>
            @empty
                <p class="message-empty">No requests in this category.</p>
            @endforelse
        </div>
        {{ $requests->links() }}
    </section>
@endsection
