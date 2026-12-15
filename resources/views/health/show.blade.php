@extends('layouts.dashboard')
@section('title', $record->reference)
@section('breadcrumb', 'Health visit')
@section('content')
    <section class="dash-page-heading" aria-labelledby="health-record-title">
        <div>
            <p class="dash-eyebrow">{{ $record->reference }} · {{ $record::SERVICE_LABELS[$record->service_type] }}</p>
            <h1 id="health-record-title">{{ $record->resident->full_name }}</h1>
            <p class="dash-page-description">Visit on {{ $record->visited_on->format('F j, Y') }} · {{ $record->resident->household->number_label }}</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('health.edit', $record) }}">Edit visit</a>
    </section>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @include('messages._contact', ['messageSubject' => 'Health visit '.$record->reference])
    <div class="dash-insights-grid">
        <section class="dash-panel" aria-labelledby="visit-details-title">
            <div class="dash-panel-heading"><h2 id="visit-details-title">Visit details</h2></div>
            <dl class="dash-profile-details">
                <div><dt>Service type</dt><dd>{{ $record::SERVICE_LABELS[$record->service_type] }}</dd></div>
                <div><dt>Staff / provider</dt><dd>{{ $record->provider_name ?? 'Not recorded' }}</dd></div>
                <div><dt>Recorded by</dt><dd>{{ $record->recordedBy?->name ?? 'Staff account unavailable' }}</dd></div>
                <div><dt>Last updated by</dt><dd>{{ $record->updatedBy?->name ?? 'Staff account unavailable' }}</dd></div>
                <div><dt>Visit notes</dt><dd class="dash-record-prose">{{ $record->visit_notes }}</dd></div>
            </dl>
            <a class="dash-panel-link" href="{{ route('residents.show', $record->resident) }}">Open resident profile <x-bibms-icon name="arrow-right" /></a>
        </section>
        <section class="dash-panel" aria-labelledby="health-follow-up-title">
            <div class="dash-panel-heading"><h2 id="health-follow-up-title">Follow-up</h2><span class="dash-status">{{ $record::FOLLOW_UP_LABELS[$record->follow_up_status] }}</span></div>
            @if ($errors->any())<div class="alert alert-danger mt-3" role="alert">{{ $errors->first('expected_version') ?: 'Please check the highlighted fields and try again.' }}</div>@endif
            @if ($record->follow_up_on)
                <dl class="dash-profile-details">
                    <div><dt>Follow-up date</dt><dd>{{ $record->follow_up_on->format('F j, Y') }}</dd></div>
                    @if ($record->follow_up_completed_at)<div><dt>Completed (Manila)</dt><dd>{{ $record->follow_up_completed_at->timezone('Asia/Manila')->format('F j, Y · g:i A') }}</dd></div>@endif
                </dl>
                <form class="mt-4" action="{{ route('health.follow-up.update', $record) }}" method="POST">
                    @csrf
                    @if ($errors->any())<p class="dash-form-intro">Private follow-up notes are not kept after a failed submission. Re-enter your notes before saving.</p>@endif
                    @method('PUT')
                    <input type="hidden" name="expected_version" value="{{ $record->version }}">
                    <label class="form-label" for="follow_up_status">Update follow-up status</label>
                    <select class="form-select @error('follow_up_status') is-invalid @enderror" id="follow_up_status" name="follow_up_status" required
                            aria-invalid="{{ $errors->has('follow_up_status') ? 'true' : 'false' }}" @if ($errors->has('follow_up_status')) aria-describedby="follow-up-status-error" @endif>
                        @foreach ($record::FOLLOW_UP_LABELS as $value => $label)
                            @if ($value !== 'none')<option value="{{ $value }}" @selected(old('follow_up_status', $record->follow_up_status) === $value)>{{ $label }}</option>@endif
                        @endforeach
                    </select>
                    @error('follow_up_status')<div class="invalid-feedback" id="follow-up-status-error">{{ $message }}</div>@enderror
                    <label class="form-label mt-3" for="follow_up_notes">Follow-up notes</label>
                    <textarea class="form-control @error('follow_up_notes') is-invalid @enderror" id="follow_up_notes" name="follow_up_notes" rows="4" maxlength="3000" required
                              aria-invalid="{{ $errors->has('follow_up_notes') ? 'true' : 'false' }}" @if ($errors->has('follow_up_notes')) aria-describedby="follow-up-notes-error" @endif></textarea>
                    @error('follow_up_notes')<div class="invalid-feedback" id="follow-up-notes-error">{{ $message }}</div>@enderror
                    <button class="dash-button dash-button-primary mt-3" type="submit">Save follow-up update</button>
                </form>
            @else
                <p class="dash-form-intro mt-4">No follow-up date scheduled. Edit the visit to add one.</p>
                <a class="dash-button dash-button-secondary" href="{{ route('health.edit', $record) }}">Schedule follow-up</a>
            @endif
        </section>
    </div>
    <section class="dash-panel mt-4" aria-labelledby="health-history-title">
        <div class="dash-panel-heading"><div><h2 id="health-history-title">Record history</h2><p>Earlier visit details and follow-up updates. Most recent first, in Manila time.</p></div></div>
        <ol class="dash-response-history">
            @forelse ($updates as $update)
                @php($snapshot = $update->snapshot)
                <li>
                    <div class="dash-history-heading">
                        <strong>{{ $update::EVENT_LABELS[$update->event_type] }}</strong>
                        <time datetime="{{ $update->created_at->toIso8601String() }}">{{ $update->created_at->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</time>
                    </div>
                    <p class="dash-history-meta">{{ $update->user?->name ?? 'Staff account unavailable' }} · {{ $record::FOLLOW_UP_LABELS[$snapshot['follow_up_status']] }}</p>
                    @if ($update->notes)<p class="dash-record-prose">{{ $update->notes }}</p>@endif
                    <details class="mt-3">
                        <summary class="dash-record-link">View recorded visit details</summary>
                        <dl class="dash-profile-details">
                            <div><dt>Resident ID</dt><dd>{{ isset($snapshot['resident_id']) ? \App\RegistryId::resident((int) $snapshot['resident_id']) : 'Not recorded' }}</dd></div>
                            <div><dt>Visit date</dt><dd>{{ $snapshot['visited_on'] }}</dd></div>
                            <div><dt>Service type</dt><dd>{{ $record::SERVICE_LABELS[$snapshot['service_type']] }}</dd></div>
                            <div><dt>Staff / provider</dt><dd>{{ $snapshot['provider_name'] ?? 'Not recorded' }}</dd></div>
                            <div><dt>Follow-up date</dt><dd>{{ $snapshot['follow_up_on'] ?? 'Not scheduled' }}</dd></div>
                            <div><dt>Visit notes</dt><dd class="dash-record-prose">{{ $snapshot['visit_notes'] }}</dd></div>
                        </dl>
                    </details>
                </li>
            @empty
                <li>No revisions recorded yet.</li>
            @endforelse
        </ol>
        {{ $updates->links('pagination::bootstrap-5') }}
    </section>
    <div class="dash-form-actions">
        <a class="dash-button dash-button-secondary" href="{{ route('health.index', ['resident_id' => $record->resident_id]) }}">Resident health history</a>
        <a class="dash-button dash-button-secondary" href="{{ route('health.index') }}">All health records</a>
    </div>
    <div class="mt-4"><x-delete-single type="health" :id="$record->id" label="health record" /></div>
@endsection