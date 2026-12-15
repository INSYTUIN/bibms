@props(['name', 'label', 'options', 'selected' => null, 'placeholder' => null])
<div>
    <label class="form-label" for="record-filter-{{ $name }}">{{ $label }}</label>
    <select class="form-select" name="{{ $name }}" id="record-filter-{{ $name }}">
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $value => $option)
            <option value="{{ $value }}" @selected($selected !== null && (string) $selected === (string) $value)>{{ $option }}</option>
        @endforeach
    </select>
</div>
