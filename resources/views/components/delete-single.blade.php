@props(['type', 'id', 'label'])
@can('delete-records')
    @if ($id)
        <form class="d-inline-block" method="POST" action="{{ route('deletions.review', $type) }}">
            @csrf
            <input type="hidden" name="only_id" value="{{ $id }}">
            <button class="dash-button dash-button-danger" type="submit" aria-label="Delete {{ $label }}">Delete {{ $label }}</button>
        </form>
    @endif
@endcan