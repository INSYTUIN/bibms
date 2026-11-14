<section class="dash-panel announcement-preview" aria-labelledby="announcements-title">
    <div class="dash-panel-heading"><div><h2 id="announcements-title">Barangay announcements</h2><p>Notices shared with you.</p></div><a class="dash-record-link" href="{{ route('announcements.index') }}">View all</a></div>
    @forelse($latestAnnouncements as $announcement)
        <a class="announcement-preview-item" href="{{ route('announcements.show', $announcement) }}">
            @if($announcement->images->isNotEmpty())<img src="{{ route('announcements.images.show', [$announcement, $announcement->images->first()]) }}" alt="" loading="lazy">@endif
            <span><small>{{ $announcement::DEPARTMENTS[$announcement->department] }} · {{ $announcement::AUDIENCES[$announcement->audience] }}</small><strong>{{ $announcement->title }}</strong><small>{{ $announcement->published_at->timezone('Asia/Manila')->format('M j, Y') }}</small></span>
        </a>
    @empty
        <p class="form-text mt-3">No announcements shared with you yet.</p>
    @endforelse
    @can('create', \App\Models\Announcement::class)<a class="dash-panel-link" href="{{ route('announcements.create') }}">Post announcement <x-bibms-icon name="plus" /></a>@endcan
</section>