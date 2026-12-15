<p class="dash-form-intro">All fields are required.</p>

@if ($household->exists && ! $household->household_no)
    <div class="alert alert-warning" role="alert">Previous entry <strong>{{ $household->legacy_household_no }}</strong> needs review. Confirm the house number against your survey before saving.</div>
@endif
<div class="dash-field-grid">
    <div>
        <label class="form-label" for="purok_id">Purok</label>
        <select id="purok_id" name="purok_id" class="form-select @error('purok_id') is-invalid @enderror" required
                aria-invalid="{{ $errors->has('purok_id') ? 'true' : 'false' }}" aria-describedby="purok-help{{ $errors->has('purok_id') ? ' purok-error' : '' }}">
            <option value="">Select a purok</option>
            @foreach ($puroks as $option)
                <option value="{{ $option->id }}" @selected(filter_var(old('purok_id', $household->purok_id), FILTER_VALIDATE_INT) === $option->id)>{{ $option->name }} · {{ $option->reference }}</option>
            @endforeach
        </select>
        @error('purok_id')<div id="purok-error" class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-text" id="purok-help">Choose a registered purok or <a class="dash-record-link" href="{{ route('puroks.create') }}">add a purok</a>.</div>
    </div>
    @foreach ([
        'household_no' => ['House number from survey', 'Use 1–9999, unique across all puroks. For example, 1 is saved as HH-0001.'],
        'survey_date' => ['Date of survey', 'Enter the date the household was surveyed.'],
    ] as $field => [$label, $help])
        <div>
            <label for="{{ $field }}" class="form-label">{{ $label }}</label>
            <input
                id="{{ $field }}"
                name="{{ $field }}"
                type="{{ $field === 'survey_date' ? 'date' : 'text' }}"
                class="form-control @error($field) is-invalid @enderror"
                value="{{ is_array(old($field)) ? '' : old($field, $field === 'survey_date' ? $household->survey_date?->format('Y-m-d') : $household->{$field}) }}"
                @if ($field === 'household_no') placeholder="e.g. 1 or HH-0001" @endif
                @if ($field === 'survey_date') min="1900-01-01" max="{{ now('Asia/Manila')->toDateString() }}" @endif
                aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}"
                aria-describedby="{{ $field }}-help{{ $errors->has($field) ? ' '.$field.'-error' : '' }}"
                required
            >
            <div id="{{ $field }}-help" class="form-text">{{ $help }}</div>
            @error($field)
                <div id="{{ $field }}-error" class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    @endforeach
</div>
