@props(['title', 'counts', 'labels' => [], 'emptyText' => 'No records match the current filters.'])
<article class="dash-panel">
    <h2 class="h5">{{ $title }}</h2>
    @if ($counts->isEmpty())
        <p class="text-muted small mb-0">{{ $emptyText }}</p>
    @else
        @php($highestCount = max(1, $counts->max('total')))
        <dl class="dash-live-chart my-3" aria-label="{{ $title }}">
            @foreach ($counts as $entry)
                <div class="dash-live-chart-row">
                    <dt>
                        @isset($entry->url)
                            <a class="dash-record-link" href="{{ $entry->url }}">{{ $entry->label }}</a>
                        @else
                            {{ $labels[$entry->label] ?? $entry->label ?? 'No linked Purok' }}
                        @endisset
                    </dt>
                    <dd>
                        <span class="dash-live-chart-track" aria-hidden="true">
                            <span class="dash-live-chart-bar" style="width: {{ round($entry->total / $highestCount * 100, 2) }}%"></span>
                        </span>
                        <span>{{ number_format($entry->total) }}</span>
                    </dd>
                </div>
            @endforeach
        </dl>
    @endif
</article>
