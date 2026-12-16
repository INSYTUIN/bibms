@php($headcount = $activity->ideal_headcount ?? $activity::DEFAULT_IDEAL_HEADCOUNT)
<div class="activity-participation">
    <div class="activity-participation-stats">
        <strong>{{ number_format($activity->participants_count) }} joined</strong>
        <span>Goal {{ number_format($headcount) }}{{ $activity->ideal_headcount === null ? ' (default)' : '' }}</span>
        @if ($activity->participants_count >= $headcount)
            <span class="activity-joined">Goal reached</span>
        @endif
    </div>
    <progress class="activity-progress" value="{{ min($activity->participants_count, $headcount) }}"
              max="{{ $headcount }}" aria-label="Signups for {{ $activity->title }}"
              aria-valuetext="{{ number_format($activity->participants_count) }} joined, goal {{ number_format($headcount) }}"></progress>
    @can('access-portal')
        @if ($activity->has_joined)
            <span class="activity-joined">You joined</span>
        @elseif ($activity->acceptsSignups())
            <form method="POST" action="{{ route('portal.activities.join', $activity) }}">
                @csrf
                <input type="hidden" name="return_to" value="{{ $joinFrom }}">
                @isset($joinPage)<input type="hidden" name="page" value="{{ $joinPage }}">@endisset
                <button class="dash-button dash-button-primary" type="submit" aria-label="Join {{ $activity->title }}">Join</button>
            </form>
        @endif
    @endcan
</div>
