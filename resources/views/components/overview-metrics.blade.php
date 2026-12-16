@props(['label', 'metrics'])
<dl class="dash-metrics mb-3" aria-label="{{ $label }}">
    @foreach ($metrics as $metric => $total)
        @if ($total !== null)
            <div class="dash-metric-card">
                <dt class="dash-metric-label">{{ $metric }}</dt>
                <dd @class(['dash-metric-value', 'mb-0', 'dash-finance-value' => is_string($total)])>{{ is_int($total) ? number_format($total) : $total }}</dd>
            </div>
        @endif
    @endforeach
</dl>
