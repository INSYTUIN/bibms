@extends('layouts.dashboard')
@section('title', $incident->reference)
@section('breadcrumb', 'Incident details')
@section('content')
    <section class="dash-page-heading" aria-labelledby="incident-title">
        <div>
            <p class="dash-eyebrow">{{ $incident->reference }} · {{ $incident::CATEGORY_LABELS[$incident->category] }}</p>
            <h1 id="incident-title">{{ $incident->title }}</h1>
            <p class="dash-page-description">{{ $incident->location }}</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('emergency.edit', $incident) }}">Edit details</a>
    </section>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @include('messages._contact', ['messageSubject' => 'Emergency report '.$incident->reference])
    <div class="dash-insights-grid">
        <section class="dash-panel" aria-labelledby="incident-details-title">
            <div class="dash-panel-heading"><h2 id="incident-details-title">Incident details</h2><span class="dash-status dash-status-{{ $incident->status }}">{{ $incident::STATUS_LABELS[$incident->status] }}</span></div>
            <p class="dash-record-prose">{{ $incident->description }}</p>
            <dl class="dash-profile-details">
                <div><dt>Priority</dt><dd><span class="dash-status dash-priority-{{ $incident->priority }}">{{ $incident::PRIORITY_LABELS[$incident->priority] }}</span></dd></div>
                <div><dt>Reported (Manila)</dt><dd>{{ $incident->reported_at->timezone('Asia/Manila')->format('F j, Y · g:i A') }}</dd></div>
                @if ($incident->resolved_at)<div><dt>Resolved (Manila)</dt><dd>{{ $incident->resolved_at->timezone('Asia/Manila')->format('F j, Y · g:i A') }}</dd></div>@endif
                <div><dt>Affected household</dt><dd>
                    @if ($incident->household)
                        <a class="dash-record-link" href="{{ route('residents.index', ['household_id' => $incident->household_id]) }}">{{ $incident->household->number_label }} · {{ $incident->household->purok->name }}</a>
                    @else No specific household @endif
                </dd></div>
                <div><dt>Contact person</dt><dd>{{ $incident->contact_name ?? 'Not recorded' }}</dd></div>
                <div><dt>Contact number</dt><dd>{{ $incident->contact_phone ?? 'Not recorded' }}</dd></div>
                @if($incident->reporter_user_id)<div><dt>Source</dt><dd>Resident portal report</dd></div>@endif
                <div><dt>Recorded by</dt><dd>{{ $incident->recordedBy?->name ?? 'Staff account unavailable' }}</dd></div>
            </dl>
        </section>
        <section class="dash-panel" aria-labelledby="response-title">
            <div class="dash-panel-heading"><div><h2 id="response-title">Add response update</h2><p>Record an action and the current incident status.</p></div></div>
            @if ($errors->any())<div class="alert alert-danger mt-3" role="alert">Please check the highlighted fields and try again.</div>@endif
            <form method="POST" action="{{ route('emergency.updates.store', $incident) }}" class="mt-4">
                @csrf
                <input type="hidden" name="expected_status" value="{{ $incident->status }}">
                <label class="form-label" for="status">Incident status</label>
                <select class="form-select @error('status') is-invalid @enderror" id="status" name="status" required
                        aria-invalid="{{ $errors->has('status') ? 'true' : 'false' }}" @if ($errors->has('status')) aria-describedby="status-error" @endif>
                    @foreach ($incident::STATUS_LABELS as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $incident->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('status')<div id="status-error" class="invalid-feedback">{{ $message }}</div>@enderror
                <label class="form-label mt-3" for="notes">Response notes</label>
                <textarea class="form-control @error('notes') is-invalid @enderror" id="notes" name="notes" rows="5" maxlength="5000" required
                          aria-invalid="{{ $errors->has('notes') ? 'true' : 'false' }}" @if ($errors->has('notes')) aria-describedby="notes-error" @endif>{{ old('notes') }}</textarea>
                @error('notes')<div id="notes-error" class="invalid-feedback">{{ $message }}</div>@enderror
                @if($incident->reporter_user_id)
                    <x-form-field type="textarea" name="resident_message" label="Message to resident (optional, visible in their portal)" rows="3" maxlength="2000" />
                @endif
                <button type="submit" class="dash-button dash-button-primary mt-3">Save response update</button>
            </form>
        </section>
    </div>
    <section class="dash-panel mt-4" aria-labelledby="response-history-title">
        <div class="dash-panel-heading"><div><h2 id="response-history-title">Response history</h2><p>Most recent updates first. Times are in Manila.</p></div></div>
        <ol class="dash-response-history">
            @forelse ($updates as $update)
                <li>
                    <div class="dash-history-heading">
                        <strong>{{ $update::EVENT_LABELS[$update->event_type] }}</strong>
                        <time datetime="{{ $update->created_at->toIso8601String() }}">{{ $update->created_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</time>
                    </div>
                    <p class="dash-history-meta">{{ $update->user?->name ?? 'Staff account unavailable' }} ·
                        @if ($update->previous_status && $update->previous_status !== $update->status){{ $incident::STATUS_LABELS[$update->previous_status] }} → @endif {{ $incident::STATUS_LABELS[$update->status] }}
                    </p>
                    @if($update->resident_message)<p class="portal-reply dash-record-prose">Resident message: {{ $update->resident_message }}</p>@endif
                    @if ($update->notes)<p class="dash-record-prose">{{ $update->notes }}</p>@endif
                </li>
            @empty
                <li>No response updates recorded yet.</li>
            @endforelse
        </ol>
        {{ $updates->links('pagination::bootstrap-5') }}
    </section>
    <a class="dash-button dash-button-secondary mt-4" href="{{ route('emergency.index') }}">Back to incident register</a>
    <div class="mt-4"><x-delete-single type="emergency" :id="$incident->id" label="incident" /></div>
@endsection