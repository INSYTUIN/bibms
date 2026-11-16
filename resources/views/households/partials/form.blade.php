<p class="dash-form-intro">All fields are required except the contact number.</p>

<div class="dash-field-grid">
    @foreach ([
        'household_no' => ['Household number', 'Use a unique reference, such as HH-0001.', 30],
        'purok' => ['Purok / Sitio', 'Enter the purok or sitio where the household lives.', 100],
        'address' => ['Address', 'Include the street, zone, or a nearby landmark.', 255],
        'contact_phone' => ['Contact number (optional)', 'A phone number the household can be reached on.', 30],
    ] as $field => [$label, $help, $maxlength])
        <div @class(['dash-field-wide' => $field === 'address'])>
            <label for="{{ $field }}" class="form-label">{{ $label }}</label>
            <input
                id="{{ $field }}"
                name="{{ $field }}"
                type="{{ $field === 'contact_phone' ? 'tel' : 'text' }}"
                class="form-control @error($field) is-invalid @enderror"
                value="{{ old($field, $household->{$field}) }}"
                maxlength="{{ $maxlength }}"
                aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}"
                aria-describedby="{{ $field }}-help{{ $errors->has($field) ? ' '.$field.'-error' : '' }}"
                @required($field !== 'contact_phone')
            >
            <div id="{{ $field }}-help" class="form-text">{{ $help }}</div>
            @error($field)
                <div id="{{ $field }}-error" class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    @endforeach
</div>
