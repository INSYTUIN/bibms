@props(['filters', 'label' => 'Date'])
@foreach (['from' => 'from', 'to' => 'through'] as $field => $suffix)
    <div>
        <label class="form-label" for="record-filter-{{ $field }}">{{ $label }} {{ $suffix }}</label>
        <input class="form-control" type="date" name="{{ $field }}" id="record-filter-{{ $field }}"
               value="{{ $filters[$field] ?? '' }}" min="1900-01-01" max="9999-12-31">
    </div>
@endforeach
