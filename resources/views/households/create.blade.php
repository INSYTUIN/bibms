@extends('layouts.dashboard')

@section('title', 'Add household')
@section('breadcrumb', 'Add household')

@section('content')
    <section class="dash-page-heading" aria-labelledby="create-household-title">
        <div>
            <p class="dash-eyebrow">Community records</p>
            <h1 id="create-household-title">Add household<span>.</span></h1>
            <p class="dash-page-description">Start with the household's location and a way to stay in touch.</p>
        </div>
        <a href="{{ route('households.index') }}" class="dash-button dash-button-secondary">
            <x-bibms-icon name="household" /> Household register
        </a>
    </section>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">Please check the highlighted fields and try again.</div>
    @endif

    <form method="POST" action="{{ route('households.store') }}" class="dash-panel dash-household-form">
        @csrf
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
                        value="{{ old($field) }}"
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

        <div class="dash-form-actions">
            <button type="submit" class="dash-button dash-button-primary"><x-bibms-icon name="plus" /> Save household</button>
            <a href="{{ route('households.index') }}" class="dash-button dash-button-secondary">Cancel</a>
        </div>
    </form>
@endsection