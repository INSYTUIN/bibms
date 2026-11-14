@if ($errors->any())
    <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
@endif
<p class="dash-form-intro">Household, first name, and last name are required. Other details can be added when available.</p>
<div class="dash-field-grid">
    <div class="dash-field-wide">
        <label class="form-label" for="household_id">Household</label>
        <select id="household_id" name="household_id" class="form-select @error('household_id') is-invalid @enderror"
                required aria-invalid="{{ $errors->has('household_id') ? 'true' : 'false' }}"
                aria-describedby="household-help{{ $errors->has('household_id') ? ' household-error' : '' }}">
            <option value="">Select a household</option>
            @foreach ($households as $household)
                <option value="{{ $household->id }}" @selected((string) old('household_id', $resident->household_id) === (string) $household->id)>{{ $household->household_no }} — {{ $household->purok }}</option>
            @endforeach
        </select>
        <div class="form-text" id="household-help">The household supplies the resident's address and purok.</div>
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
                   value="{{ old($field, $field === 'birth_date' ? $resident->birth_date?->format('Y-m-d') : $resident->{$field}) }}"
                   @if ($maxlength) maxlength="{{ $maxlength }}" @endif
                   @if ($field === 'birth_date') max="{{ now('Asia/Manila')->toDateString() }}" @endif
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
