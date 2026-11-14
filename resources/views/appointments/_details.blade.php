<section class="dash-panel">
    <div class="dash-panel-heading"><h2>{{ \App\Models\HealthRecord::SERVICE_LABELS[$appointment->service_type] }}</h2><span class="dash-status">{{ $appointment::STATUS_LABELS[$appointment->status] }}</span></div>
    <dl class="dash-profile-details">
        <div><dt>Preferred date</dt><dd>{{ $appointment->preferred_date->format('M j, Y') }} · {{ $appointment::PERIOD_LABELS[$appointment->preferred_period] }}</dd></div>
        <div><dt>Confirmed schedule (Manila)</dt><dd>{{ $appointment->scheduled_at?->timezone('Asia/Manila')->format('M j, Y, g:i A') ?? 'Not yet confirmed' }}</dd></div>
        <div><dt>Contact number</dt><dd>{{ $appointment->contact_phone }}</dd></div>
        <div><dt>Reason for visit</dt><dd class="dash-record-prose">{{ $appointment->appointment_reason ?? 'Not provided' }}</dd></div>
    </dl>
    @if($appointment->resident_message)<p class="portal-reply dash-record-prose">{{ $appointment->resident_message }}</p>@endif
</section>
<section class="dash-panel mt-4">
    <h2>Appointment updates</h2>
    <ol class="dash-response-history">
        @forelse($updates as $update)
            <li><div class="dash-history-heading"><strong>{{ $appointment::STATUS_LABELS[$update->status] }}</strong><time>{{ $update->created_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</time></div>
                @if($update->scheduled_at)<p>Schedule: {{ $update->scheduled_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</p>@endif
                @if($update->resident_message)<p class="dash-record-prose">{{ $update->resident_message }}</p>@endif
            </li>
        @empty<li>No updates yet.</li>@endforelse
    </ol>{{ $updates->links('pagination::bootstrap-5') }}
</section>