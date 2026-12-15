@if ($reviewCount)
    <div class="alert alert-warning" role="status">
        <strong>{{ number_format($reviewCount) }} {{ $reviewCount === 1 ? 'household needs' : 'households need' }} a confirmed survey number.</strong>
        @can('manage-households')Check the survey and edit each household before adding new residents.@endcan
        <a class="alert-link" href="{{ route('households.index', ['review' => 1]) }}">View records for review</a>
    </div>
@endif
