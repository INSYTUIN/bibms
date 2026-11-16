@extends('layouts.dashboard')
@section('title', 'Announcements')
@section('breadcrumb', 'Announcements')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Barangay communications</p><h1>Announcements<span>.</span></h1><p class="dash-page-description">Notices shared with you by barangay administration and service departments.</p></div>@can('create', \App\Models\Announcement::class)<a class="dash-button dash-button-primary" href="{{ route('announcements.create') }}"><x-bibms-icon name="plus" /> Post announcement</a>@endcan</header>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <x-delete-selection type="announcements" />
    <div class="announcement-grid">
        @forelse($announcements as $announcement)
            <article class="dash-panel announcement-card">
                <x-delete-choice type="announcements" class="mb-3" :id="$announcement->id" :label="$announcement->title" />
                @if($announcement->images->isNotEmpty())<a href="{{ route('announcements.show', $announcement) }}" tabindex="-1" aria-hidden="true"><img class="announcement-cover" src="{{ route('announcements.images.show', [$announcement, $announcement->images->first()]) }}" alt="" loading="lazy"></a>@endif
                <div class="announcement-meta"><span>{{ $announcement::DEPARTMENTS[$announcement->department] }}</span><span>{{ $announcement->published_at ? $announcement::AUDIENCES[$announcement->audience] : 'Draft' }}</span></div>
                <h2><a class="dash-record-link" href="{{ route('announcements.show', $announcement) }}">{{ $announcement->title }}</a></h2>
                <p>{{ \Illuminate\Support\Str::limit($announcement->body, 180) }}</p>
                <p class="form-text">{{ $announcement->author?->name ?? 'Barangay staff' }} · {{ ($announcement->published_at ?? $announcement->created_at)->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</p>
                @can('update', $announcement)<a class="dash-button dash-button-secondary" href="{{ route('announcements.edit', $announcement) }}">Edit announcement</a>@endcan
            </article>
        @empty
            <section class="dash-panel"><p>No announcements available for your account yet.</p></section>
        @endforelse
    </div>
    <div class="mt-4">{{ $announcements->links('pagination::bootstrap-5') }}</div>
@endsection