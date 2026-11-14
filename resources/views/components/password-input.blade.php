@props(['name', 'id' => null, 'label' => 'password'])
@php($inputId = $id ?? $name)
<div class="dash-password-field">
    <input id="{{ $inputId }}" name="{{ $name }}" type="password" {{ $attributes->except('value')->class(['form-control']) }}>
    <button class="dash-password-toggle" type="button" data-password-field-toggle data-password-label="{{ $label }}"
            aria-controls="{{ $inputId }}" aria-label="Show {{ $label }}" hidden>
        <span data-password-reveal-icon><x-bibms-icon name="eye" /></span>
        <span data-password-conceal-icon hidden><x-bibms-icon name="eye-off" /></span>
    </button>
</div>
@pushOnce('scripts', 'password-field-toggle')
    <script src="{{ asset('js/bibms-password-toggle.js') }}" defer></script>
@endPushOnce