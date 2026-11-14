@extends('layouts.dashboard')
@section('title', $announcement->title)
@section('breadcrumb', 'Announcement')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">{{ $announcement::DEPARTMENTS[$announcement->department] }} · {{ $announcement->published_at ? $announcement::AUDIENCES[$announcement->audience] : 'Draft' }}</p><h1>{{ $announcement->title }}</h1><p class="dash-page-description">{{ $announcement->author?->name ?? 'Barangay staff' }} · {{ ($announcement->published_at ?? $announcement->created_at)->timezone('Asia/Manila')->format('M j, Y, g:i A') }} (Manila)</p></div><a class="dash-button dash-button-secondary" href="{{ route('announcements.index') }}">All announcements</a></header>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <article class="dash-panel">
        <p class="dash-record-prose">{{ $announcement->body }}</p>
        @if($announcement->images->isNotEmpty())
            <div class="announcement-gallery mt-4">
                @foreach($announcement->images as $image)<a href="{{ route('announcements.images.show', [$announcement, $image]) }}" target="_blank" rel="noopener"><img src="{{ route('announcements.images.show', [$announcement, $image]) }}" alt="Announcement attachment {{ $loop->iteration }}" loading="lazy"></a>@endforeach
            </div>
        @endif
    </article>
    @can('update', $announcement)
        <div class="dash-form-actions">
            <a class="dash-button dash-button-primary" href="{{ route('announcements.edit', $announcement) }}">Edit announcement</a>
            <form action="{{ route('announcements.destroy', $announcement) }}" method="POST">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $announcement->version }}"><button class="dash-button dash-button-danger" type="submit">Remove announcement</button></form>
        </div>
    @endcan
@endsection