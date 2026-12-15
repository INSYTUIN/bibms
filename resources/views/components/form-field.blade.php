@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false])
<div class="mb-3">
    <label class="form-label" for="{{ $name }}">{{ $label }}</label>
    @if ($type === 'textarea')
        <textarea id="{{ $name }}" name="{{ $name }}" {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }} @required($required) aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}" @if($errors->has($name)) aria-describedby="{{ $name }}-error" @endif>{{ old($name, $value) }}</textarea>
    @elseif ($type === 'select')
        <select id="{{ $name }}" name="{{ $name }}" {{ $attributes->class(['form-select', 'is-invalid' => $errors->has($name)]) }} @required($required) aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}" @if($errors->has($name)) aria-describedby="{{ $name }}-error" @endif>{{ $slot }}</select>
    @elseif ($type === 'password')
        <x-password-input :id="$name" :name="$name" :label="$label" :required="$required"
                          :attributes="$attributes->class(['is-invalid' => $errors->has($name)])"
                          aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
                          :aria-describedby="$errors->has($name) ? $name.'-error' : null" />
    @else
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if($type !== 'password') value="{{ is_array(old($name)) ? '' : old($name, $value) }}" @endif {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }} @required($required) aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}" @if($errors->has($name)) aria-describedby="{{ $name }}-error" @endif>
    @endif
    @error($name)<div class="invalid-feedback" id="{{ $name }}-error">{{ $message }}</div>@enderror
</div>