@if ($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first('expected_version') ?: 'Please check the highlighted fields and try again.' }}</div>
    <p class="dash-form-intro">Private visit notes are not kept after a failed submission. Re-enter any changes before saving.</p>
@endif
@if ($record->exists)<input type="hidden" name="expected_version" value="{{ $record->version }}">@endif
<p class="dash-form-intro">Resident, service type, visit date, and visit notes are required. Dates use Asia/Manila.</p>
<div class="dash-field-grid">
    <div class="dash-field-wide">
        <label class="form-label" for="resident_id">Resident</label>
        <select id="resident_id" name="resident_id" class="form-select @error('resident_id') is-invalid @enderror" required
                aria-invalid="{{ $errors->has('resident_id') ? 'true' : 'false' }}" @if ($errors->has('resident_id')) aria-describedby="resident-error" @endif>
            <option value="">Select a resident</option>
            @foreach ($residents as $resident)
                <option value="{{ $resident->id }}" @selected((string) old('resident_id', $record->resident_id) === (string) $resident->id)>{{ $resident->full_name }} · {{ $resident->household->number_label }} · {{ $resident->reference }}</option>
            @endforeach
        </select>
        @error('resident_id')<div class="invalid-feedback" id="resident-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="service_type">Service type</label>
        <select id="service_type" name="service_type" class="form-select @error('service_type') is-invalid @enderror" required
                aria-invalid="{{ $errors->has('service_type') ? 'true' : 'false' }}" @if ($errors->has('service_type')) aria-describedby="service-type-error" @endif>
            @foreach ($record::SERVICE_LABELS as $value => $label)
                <option value="{{ $value }}" @selected(old('service_type', $record->service_type) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('service_type')<div class="invalid-feedback" id="service-type-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="visited_on">Visit date</label>
        <input class="form-control @error('visited_on') is-invalid @enderror" type="date" id="visited_on" name="visited_on"
               value="{{ old('visited_on', $record->visited_on?->toDateString()) }}" max="{{ now('Asia/Manila')->toDateString() }}" required
               aria-invalid="{{ $errors->has('visited_on') ? 'true' : 'false' }}" @if ($errors->has('visited_on')) aria-describedby="visited-on-error" @endif>
        @error('visited_on')<div class="invalid-feedback" id="visited-on-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="provider_name">Staff / provider name (optional)</label>
        <input class="form-control @error('provider_name') is-invalid @enderror" id="provider_name" name="provider_name" maxlength="150" value="{{ old('provider_name', $record->provider_name) }}"
               aria-invalid="{{ $errors->has('provider_name') ? 'true' : 'false' }}" @if ($errors->has('provider_name')) aria-describedby="provider-error" @endif>
        @error('provider_name')<div class="invalid-feedback" id="provider-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="follow_up_on">Follow-up date (optional)</label>
        <input class="form-control @error('follow_up_on') is-invalid @enderror" type="date" id="follow_up_on" name="follow_up_on"
               value="{{ old('follow_up_on', $record->follow_up_on?->toDateString()) }}"
               aria-invalid="{{ $errors->has('follow_up_on') ? 'true' : 'false' }}" @if ($errors->has('follow_up_on')) aria-describedby="follow-up-error" @endif>
        @error('follow_up_on')<div class="invalid-feedback" id="follow-up-error">{{ $message }}</div>@enderror
    </div>
    <div class="dash-field-wide">
        <label class="form-label" for="visit_notes">Visit notes</label>
        <textarea class="form-control @error('visit_notes') is-invalid @enderror" id="visit_notes" name="visit_notes" rows="6" maxlength="5000" required
                  aria-invalid="{{ $errors->has('visit_notes') ? 'true' : 'false' }}" aria-describedby="visit-notes-help{{ $errors->has('visit_notes') ? ' visit-notes-error' : '' }}">{{ old('visit_notes', $record->visit_notes) }}</textarea>
        <div class="form-text" id="visit-notes-help">Record the visit details and services provided. Notes are available to health staff and administrators.</div>
        @error('visit_notes')<div class="invalid-feedback" id="visit-notes-error">{{ $message }}</div>@enderror
    </div>
</div>