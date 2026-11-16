@props(['type', 'id', 'label', 'disabled' => false])
@can('delete-records')
    <div {{ $attributes->class(['dash-delete-choice']) }} data-delete-for="delete-{{ $type }}" hidden>
        @if ($disabled)
            <span class="small text-muted">Protected account</span>
        @else
            <input class="form-check-input m-0" type="checkbox" name="ids[]" value="{{ $id }}" form="delete-{{ $type }}" data-delete-item aria-label="Select {{ $label }}">
        @endif
    </div>
@endcan