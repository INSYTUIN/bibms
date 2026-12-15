@if ($errors->any())
    <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
@endif
<p class="dash-form-intro">Household, first name, and last name are required. Other details can be added when available.</p>
<div class="dash-field-grid">
    <div class="dash-field-wide" data-household-selector data-household-search-url="{{ route('households.options') }}">
        <div class="mb-3" data-household-search-controls hidden>
            <label class="form-label" for="household-search">Search households</label>
            <input id="household-search" type="search" class="form-control" data-household-search
                   placeholder="Household number, purok, or resident name" maxlength="100" autocomplete="off"
                   aria-controls="household_id" aria-describedby="household-search-status">
            <div class="form-text" id="household-search-status" data-household-search-status role="status" aria-live="polite">Type to find a household, then select it below.</div>
        </div>
        <label class="form-label" for="household_id">Household</label>
        <select id="household_id" name="household_id" data-household-options class="form-select @error('household_id') is-invalid @enderror"
                required aria-invalid="{{ $errors->has('household_id') ? 'true' : 'false' }}"
                aria-describedby="household-help{{ $errors->has('household_id') ? ' household-error' : '' }}">
            <option value="">Select a household</option>
            @foreach ($households->groupBy('purok.name')->sortKeys(SORT_NATURAL | SORT_FLAG_CASE) as $purokName => $purokHouseholds)
                <optgroup label="{{ $purokName }}">
                    @foreach ($purokHouseholds as $household)
                        <option value="{{ $household->id }}" @selected(filter_var(old('household_id', $resident->household_id), FILTER_VALIDATE_INT) === $household->id)>{{ $household->option_label }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        <div class="form-text" id="household-help">The household supplies the resident's purok within Barangay Balutakay.</div>
        @error('household_id')<div id="household-error" class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    @foreach ([
        'first_name' => ['First name', 100],
        'middle_name' => ['Middle name (optional)', 100],
        'last_name' => ['Last name', 100],
        'suffix' => ['Suffix (optional)', 20],
        'birth_date' => ['Date of birth (optional)', null],
        'contact_phone' => ['Contact number (optional)', 30],
    ] as $field => [$label, $maxlength])
        <div>
            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
            <input id="{{ $field }}" name="{{ $field }}"
                   type="{{ $field === 'birth_date' ? 'date' : ($field === 'contact_phone' ? 'tel' : 'text') }}"
                   class="form-control @error($field) is-invalid @enderror"
                   value="{{ is_array(old($field)) ? '' : old($field, $field === 'birth_date' ? $resident->birth_date?->format('Y-m-d') : $resident->{$field}) }}"
                   @if ($maxlength) maxlength="{{ $maxlength }}" @endif
                   @if ($field === 'birth_date') min="1900-01-01" max="{{ now('Asia/Manila')->toDateString() }}" @endif
                   @required(in_array($field, ['first_name', 'last_name'], true))
                   aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}"
                   @if ($errors->has($field)) aria-describedby="{{ $field }}-error" @endif>
            @error($field)<div id="{{ $field }}-error" class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endforeach

    @foreach (['sex' => ['Sex (optional)', $resident::SEX_OPTIONS], 'civil_status' => ['Civil status (optional)', $resident::CIVIL_STATUS_OPTIONS]] as $field => [$label, $options])
        <div>
            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
            <select id="{{ $field }}" name="{{ $field }}" class="form-select @error($field) is-invalid @enderror"
                    aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}"
                    @if ($errors->has($field)) aria-describedby="{{ $field }}-error" @endif>
                <option value="">Not recorded</option>
                @foreach ($options as $option)
                    <option value="{{ $option }}" @selected(old($field, $resident->{$field}) === $option)>{{ $option }}</option>
                @endforeach
            </select>
            @error($field)<div id="{{ $field }}-error" class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endforeach
</div>
@pushOnce('scripts', 'household-selector')
    <script src="{{ asset('js/bibms-household-selector.js') }}" defer></script>
@endPushOnce
