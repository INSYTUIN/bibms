@extends('layouts.dashboard')
@section('title', 'Community activities')
@section('breadcrumb', 'Community activities')
@section('content')
    <header class="dash-page-heading">
        <div><p class="dash-eyebrow">Ahead in the community</p><h1>Community activities<span>.</span></h1><p class="dash-page-description">Barangay schedules and venues. All dates and times are in Manila.</p></div>
        @can('manage-activities')<a class="dash-button dash-button-primary" href="{{ route('activities.create') }}"><x-bibms-icon name="plus" /> Add activity</a>@endcan
    </header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @include('activities._join-confirmation')
    <nav class="dash-subnav" aria-label="Activity period">
        @foreach (['upcoming' => 'Upcoming', 'past' => 'Past activities'] as $value => $label)
            <a @class(['dash-button', 'dash-button-primary' => $period === $value, 'dash-button-secondary' => $period !== $value]) href="{{ route('activities.index', ['period' => $value]) }}" @if ($period === $value) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <x-delete-selection type="activities" />
    <section class="dash-panel">
        <ol class="dash-activity-register">
            @forelse ($activities as $activity)
                <li id="activity-{{ $activity->id }}">
                    <div class="dash-activity-content">
                        <span class="dash-agenda-category">{{ $activity::CATEGORIES[$activity->category]['label'] }}</span>
                        <h2><a class="dash-record-link" href="{{ route('activities.show', $activity) }}">{{ $activity->title }}</a></h2>
                        <p><time datetime="{{ $activity->starts_at->toIso8601String() }}">{{ $activity->starts_at->timezone('Asia/Manila')->format('D, M j, Y · g:i A') }}</time> · {{ $activity->location }}</p>
                        @if ($activity->description)<p class="dash-record-prose">{{ $activity->description }}</p>@endif
                        @include('activities._participation', ['joinFrom' => 'schedule', 'joinPage' => $activities->currentPage()])
                    </div>
                    <x-delete-choice type="activities" :id="$activity->id" :label="$activity->title" />
                </li>
            @empty
                <li><p>{{ $period === 'past' ? 'No past activities found.' : 'No upcoming activities scheduled.' }}</p></li>
            @endforelse
        </ol>
        {{ $activities->links('pagination::bootstrap-5') }}
    </section>
@endsection