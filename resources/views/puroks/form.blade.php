@extends('layouts.dashboard')
@section('title', $purok->exists ? 'Edit purok' : 'Add purok')
@section('breadcrumb', 'Puroks / Details')
@section('content')
    <header class="dash-page-heading">
        <div>
            <p class="dash-eyebrow">{{ $purok->reference ?? 'Community records' }}</p>
            <h1>{{ $purok->exists ? 'Edit purok' : 'Add purok' }}<span>.</span></h1>
            <p class="dash-page-description">{{ $purok->exists ? 'Changes will appear on all linked households.' : 'The system assigns a permanent purok ID when you save.' }}</p>
        </div>
        <a class="dash-button dash-button-secondary" href="{{ route('puroks.index') }}">All puroks</a>
    </header>
    <form class="dash-panel dash-household-form" action="{{ $purok->exists ? route('puroks.update', $purok) : route('puroks.store') }}" method="POST">
        @csrf
        @if ($purok->exists) @method('PUT') @endif
        <div class="dash-field-grid">
            @foreach (['name' => ['Purok name', 100], 'leader_name' => ['Purok leader (optional)', 150], 'contact_phone' => ['Contact number (optional)', 30], 'description' => ['Location or notes (optional)', 1000]] as $field => [$label, $limit])
                <div @class(['dash-field-wide' => in_array($field, ['name', 'description'], true)])>
                    <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                    @php($value = old($field, $purok->{$field}))
                    @if ($field === 'description')
                        <textarea id="{{ $field }}" name="{{ $field }}" rows="4" class="form-control @error($field) is-invalid @enderror" maxlength="{{ $limit }}" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>{{ is_string($value) ? $value : '' }}</textarea>
                    @else
                        <input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'contact_phone' ? 'tel' : 'text' }}" class="form-control @error($field) is-invalid @enderror"
                               value="{{ is_scalar($value) ? $value : '' }}" maxlength="{{ $limit }}" @required($field === 'name')
                               @if ($field === 'name') placeholder="e.g. Purok 1" @endif
                               @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                    @endif
                    @error($field)<div class="invalid-feedback" id="{{ $field }}-error">{{ $message }}</div>@enderror
                </div>
            @endforeach
        </div>
        <div class="dash-form-actions">
            <button class="dash-button dash-button-primary" type="submit">{{ $purok->exists ? 'Save changes' : 'Save purok' }}</button>
            <a class="dash-button dash-button-secondary" href="{{ $purok->exists ? route('puroks.show', $purok) : route('puroks.index') }}">Cancel</a>
        </div>
    </form>
@endsection
