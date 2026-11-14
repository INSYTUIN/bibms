<ol class="dash-response-history">
    @forelse ($logs as $log)
        @php($snapshot = $log->snapshot)
        <li>
            <div class="dash-history-heading"><strong>{{ $log::EVENT_LABELS[$log->event_type] }}</strong><time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</time></div>
            <p class="dash-history-meta">{{ $log->user?->name ?? 'Staff account unavailable' }}</p>
            <p class="dash-record-prose">{{ $snapshot['name'] ?? $snapshot['description'] ?? '' }} · {{ \App\Money::format((int) ($snapshot['allocated_cents'] ?? $snapshot['amount_cents'] ?? 0)) }}</p>
            @if (isset($snapshot['fiscal_year']))<p class="dash-history-meta">Budget year {{ $snapshot['fiscal_year'] }}</p>@endif
            @if (! empty($snapshot['void_reason']))<p class="dash-record-prose">Void reason: {{ $snapshot['void_reason'] }}</p>@endif
            @if (! empty($snapshot['notes']))<p class="dash-record-prose">{{ $snapshot['notes'] }}</p>@endif
        </li>
    @empty
        <li>No changes recorded yet.</li>
    @endforelse
</ol>