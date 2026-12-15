<x-delete-selection type="households" />
<section class="dash-panel dash-register-panel" aria-label="Registered households">
    <div class="dash-register-summary">
        <x-bibms-icon name="household" />
        <span><strong>{{ number_format($households->total()) }}</strong> {{ $households->total() === 1 ? 'household' : 'households' }} {{ $filtered ? 'found' : 'registered' }}</span>
    </div>

    @if ($households->isNotEmpty())
        <div class="table-responsive" role="region" aria-label="Household records" tabindex="0">
            <table class="table dash-register-table household-list">
                <caption class="visually-hidden">Registered household numbers, puroks, survey dates, househeads, resident counts, and profile links.</caption>
                <thead>
                    <tr>
                        @can('delete-records')<th scope="col" data-delete-for="delete-households" hidden>Select</th>@endcan
                        <th scope="col">Household ID</th>
                        @unless ($parentPurok)<th scope="col">Purok</th>@endunless
                        <th scope="col">Date of survey</th>
                        <th scope="col">Househead</th>
                        <th scope="col" class="household-count">Residents</th>
                        <th scope="col" class="household-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($households as $household)
                        <tr>
                            @can('delete-records')<td data-delete-for="delete-households" hidden><x-delete-choice type="households" :id="$household->id" :label="$household->number_label" /></td>@endcan
                            <th scope="row" @class(['household-review' => ! $household->household_no])>{{ $household->number_label }}</th>
                            @unless ($parentPurok)<td data-label="Purok">{{ $household->purok->name }}</td>@endunless
                            <td data-label="Date of survey">{{ $household->survey_date?->format('M j, Y') ?? 'Not recorded' }}</td>
                            <td data-label="Househead">{{ $household->househead?->full_name ?? 'Unassigned' }}</td>
                            <td class="household-count" data-label="Residents">{{ $household->residents_count }}</td>
                            <td class="household-actions">
                                <div class="d-flex gap-2 justify-content-center">
                                    <a class="registry-icon" href="{{ route('households.show', $household) }}" aria-label="View profile of {{ $household->number_label }}" title="View household profile"><x-bibms-icon name="eye" /></a>
                                    @can('manage-residents')
                                        @if ($household->household_no)
                                            <a class="registry-icon registry-icon-add" href="{{ route('residents.create', ['household_id' => $household->id]) }}" aria-label="Add resident to {{ $household->number_label }}" title="Add resident"><x-bibms-icon name="plus" /></a>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="dash-empty-state">
            <span class="dash-empty-icon"><x-bibms-icon name="household" /></span>
            @if ($filtered)
                <h2>No households found.</h2>
                <p>Try another search or <a class="dash-record-link" href="{{ $parentPurok ? route('puroks.show', $parentPurok) : route('households.index') }}">clear the filters</a>.</p>
            @elseif ($households->total() === 0)
                <h2>No households recorded yet.</h2>
                @can('manage-households')
                    @if (! $parentPurok && $puroks->isEmpty())
                        <p>Register a purok before adding its first household.</p>
                    @else
                        <p>Add the first household to start building your community register.</p>
                    @endif
                @else
                    <p>Households added by your barangay administrator will appear here.</p>
                @endcan
            @else
                <h2>No households on this page.</h2>
                <p><a class="dash-panel-link" href="{{ $parentPurok ? route('puroks.show', $parentPurok) : route('households.index') }}">Return to the household register <x-bibms-icon name="arrow-right" /></a></p>
            @endif
        </div>
    @endif
    @if ($households->hasPages())<div class="dash-register-pagination">{{ $households->links('pagination::bootstrap-5') }}</div>@endif
</section>
