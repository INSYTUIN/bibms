<section class="dash-panel dash-agenda-panel" aria-labelledby="agenda-title">
    <div class="dash-panel-heading">
        <div><h2 id="agenda-title">Upcoming activities</h2><p>Ahead in the community.</p></div>
        @can('manage-activities')
            <a class="dash-button dash-button-secondary dash-agenda-add" href="{{ route('activities.create') }}"><x-bibms-icon name="plus" /> Add activity</a>
        @else
            <span class="dash-agenda-calendar"><x-bibms-icon name="calendar" /></span>
        @endcan
    </div>
    <ol class="dash-agenda-list">
        @forelse ($upcomingActivities as $activity)
            <li id="activity-{{ $activity->id }}">
                <span class="dash-agenda-marker dash-agenda-marker-{{ $activity::CATEGORIES[$activity->category]['tone'] }}"><x-bibms-icon :name="$activity::CATEGORIES[$activity->category]['icon']" /></span>
                <div class="dash-agenda-content">
                    <span class="dash-agenda-category">{{ $activity::CATEGORIES[$activity->category]['label'] }}</span>
                    <h3>{{ $activity->title }}</h3>
                    <p>
                        <span><x-bibms-icon name="clock" /><time datetime="{{ $activity->starts_at->toIso8601String() }}">{{ $activity->starts_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</time></span>
                        <span><x-bibms-icon name="pin" /> {{ $activity->location }}</span>
                    </p>
                    @can('access-portal')
                        @include('activities._participation', ['joinFrom' => 'overview'])
                    @endcan
                </div>
            </li>
        @empty
            <li><p>No upcoming activities scheduled.</p></li>
        @endforelse
    </ol>
    <a class="dash-panel-link" href="{{ route('activities.index') }}">{{ auth()->user()->can('manage-activities') ? 'Manage activities' : 'View all activities' }} <x-bibms-icon name="arrow-right" /></a>
    <div class="dash-agenda-foot"><span class="dash-small-dot"></span> All dates and times are in Manila.</div>
</section>