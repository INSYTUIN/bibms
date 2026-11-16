@props(['type'])
@can('delete-records')
    <div class="dash-record-actions" data-delete-controls>
        <form id="delete-{{ $type }}" class="dash-selection-toolbar" method="POST" action="{{ route('deletions.review', $type) }}" data-delete-selection hidden>
            @csrf
            <label class="d-flex align-items-center gap-2"><input class="form-check-input m-0" type="checkbox" data-delete-select-all> Select all on this page</label>
            <span class="small text-muted" data-delete-count aria-live="polite">0 selected</span>
            <button class="dash-button dash-button-danger" type="submit" data-delete-selected disabled>Delete selected</button>
            <button class="dash-button dash-button-secondary" type="button" data-delete-cancel>Cancel selection</button>
        </form>
        <details class="dash-user-menu dash-record-menu" data-delete-menu>
            <summary class="dash-button dash-button-secondary" aria-label="Actions for {{ strtolower(\App\DeleteRecords::TYPES[$type]['label']) }}">
                Actions <x-bibms-icon name="chevron-down" />
            </summary>
            <div class="dash-record-menu-popover">
                <button class="dash-record-menu-item" type="button" data-delete-enable aria-controls="delete-{{ $type }}" aria-expanded="false">Select records</button>
            </div>
        </details>
    </div>
    @pushOnce('scripts', 'record-selection')
        <script src="{{ asset('js/bibms-delete.js') }}" defer></script>
    @endPushOnce
@endcan