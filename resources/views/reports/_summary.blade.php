<div class="report-summary" aria-label="Report summary">
    @foreach ($summary as $label => $value)
        <div class="report-summary-card">
            <span>{{ $label }}</span>
            <strong>{{ $value }}</strong>
        </div>
    @endforeach
</div>