@if ($errors->any())
    <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
@endif
<p class="dash-form-intro">Dates and times are in Asia/Manila. Household and contact details are optional.</p>
<div class="dash-field-grid">
    @foreach (['title' => ['Incident title', 150], 'location' => ['Incident location', 255]] as $field => [$label, $max])
        <div class="dash-field-wide">
            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
            <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $incident->{$field}) }}" maxlength="{{ $max }}" required
                   aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" @if ($errors->has($field)) aria-describedby="{{ $field }}-error" @endif>
            @error($field)<div class="invalid-feedback" id="{{ $field }}-error">{{ $message }}</div>@enderror
        </div>
    @endforeach
    @foreach (['category' => ['Category', $incident::CATEGORY_LABELS], 'priority' => ['Priority', $incident::PRIORITY_LABELS]] as $field => [$label, $options])
        <div>
            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
            <select class="form-select @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" required
                    aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" @if ($errors->has($field)) aria-describedby="{{ $field }}-error" @endif>
                @foreach ($options as $value => $option)
                    <option value="{{ $value }}" @selected(old($field, $incident->{$field}) === $value)>{{ $option }}</option>
                @endforeach
            </select>
            @error($field)<div class="invalid-feedback" id="{{ $field }}-error">{{ $message }}</div>@enderror
        </div>
    @endforeach
    <div>
        <label class="form-label" for="reported_at">Reported date and time</label>
        <input class="form-control @error('reported_at') is-invalid @enderror" type="datetime-local" id="reported_at" name="reported_at" required
               value="{{ old('reported_at', $incident->reported_at?->timezone('Asia/Manila')->format('Y-m-d\TH:i')) }}"
               max="{{ now('Asia/Manila')->format('Y-m-d\TH:i') }}"
               aria-invalid="{{ $errors->has('reported_at') ? 'true' : 'false' }}" aria-describedby="reported-at-help{{ $errors->has('reported_at') ? ' reported-at-error' : '' }}">
        <div class="form-text" id="reported-at-help">Enter the time the incident was reported, in Manila time.</div>
        @error('reported_at')<div class="invalid-feedback" id="reported-at-error">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="household_id">Affected household (optional)</label>
        <select class="form-select @error('household_id') is-invalid @enderror" id="household_id" name="household_id"
                aria-invalid="{{ $errors->has('household_id') ? 'true' : 'false' }}" @if ($errors->has('household_id')) aria-describedby="household-error" @endif>
            <option value="">No specific household</option>
            @foreach ($households as $household)
                <option value="{{ $household->id }}" @selected((string) old('household_id', $incident->household_id) === (string) $household->id)>{{ $household->household_no }} — {{ $household->purok }}</option>
            @endforeach
        </select>
        @error('household_id')<div class="invalid-feedback" id="household-error">{{ $message }}</div>@enderror
    </div>
    <div class="dash-field-wide">
        <label class="form-label" for="description">Incident description</label>
        <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="5" maxlength="5000" required
                  aria-invalid="{{ $errors->has('description') ? 'true' : 'false' }}" @if ($errors->has('description')) aria-describedby="description-error" @endif>{{ old('description', $incident->description) }}</textarea>
        @error('description')<div class="invalid-feedback" id="description-error">{{ $message }}</div>@enderror
    </div>
    @foreach (['contact_name' => ['Contact person (optional)', 100], 'contact_phone' => ['Contact number (optional)', 30]] as $field => [$label, $max])
        <div>
            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
            <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'contact_phone' ? 'tel' : 'text' }}"
                   value="{{ old($field, $incident->{$field}) }}" maxlength="{{ $max }}"
                   aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" @if ($errors->has($field)) aria-describedby="{{ $field }}-error" @endif>
            @error($field)<div class="invalid-feedback" id="{{ $field }}-error">{{ $message }}</div>@enderror
        </div>
    @endforeach
</div>