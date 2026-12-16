@php
    $today = $daily[array_key_last($daily)];
    $peak = max(1, max(array_column($daily, 'arrivals')), max(array_column($daily, 'departures')));
@endphp
<section class="dash-metrics" aria-label="Evacuation statistics">
    @foreach ($totals + ['Arrivals today' => $today['arrivals'], 'Departures today' => $today['departures']] as $label => $count)
        <article class="dash-metric-card"><span class="dash-metric-label">{{ $label }}</span><p class="dash-metric-value">{{ is_int($count) ? number_format($count) : $count }}</p></article>
    @endforeach
</section>
<x-chart-disclosure title="Evacuation chart" class="mb-4">
    <section class="dash-panel" aria-label="Arrivals and departures graph">
        <div class="dash-panel-heading"><div><h2>Arrivals and departures</h2><p>Last 7 days</p></div></div>
        <div class="evacuation-chart">
            @foreach ($daily as $day)
                <div class="evacuation-chart-row">
                    <strong>{{ $day['date'] }}</strong>
                    @foreach (['arrivals' => 'Arrivals', 'departures' => 'Departures'] as $key => $label)
                        <div class="evacuation-chart-bar {{ $key }}">
                            <progress value="{{ $day[$key] }}" max="{{ $peak }}" aria-label="{{ $day['date'] }} {{ $label }}"></progress>
                            <span>{{ $day[$key] }} <span class="visually-hidden">{{ $label }}</span></span>
                        </div>
                    @endforeach
                </div>
            @endforeach
            <p class="evacuation-chart-key"><span>Arrivals</span><span>Departures</span></p>
        </div>
    </section>
</x-chart-disclosure>
