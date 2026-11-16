@if ($entries->isNotEmpty())
    <div class="table-responsive" role="region" aria-label="Finance ledger entries" tabindex="0">
        <table class="table dash-register-table">
            <caption class="visually-hidden">Ledger entries, dates, types, amounts in Philippine pesos, and status.</caption>
            <thead><tr>@if ($deletable ?? false)@can('delete-records')<th scope="col" data-delete-for="delete-finance" hidden>Select</th>@endcan @endif<th scope="col">Entry</th><th scope="col">Date</th><th scope="col">Type</th><th scope="col">Amount</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        @if ($deletable ?? false)@can('delete-records')<td data-delete-for="delete-finance" hidden><x-delete-choice type="finance" :id="$entry->id" :label="$entry->reference" /></td>@endcan @endif
                        <th scope="row"><a class="dash-record-link" href="{{ route('finance.transactions.show', $entry) }}">{{ $entry->reference }}</a><span class="dash-record-subtitle">{{ $entry->description }}</span></th>
                        <td>{{ $entry->transaction_date->format('M j, Y') }}</td>
                        <td>{{ $entry::TYPE_LABELS[$entry->type] }}</td>
                        <td class="dash-money">{{ \App\Money::format($entry->amount_cents) }}</td>
                        <td><span @class(['dash-status', 'dash-status-resolved' => $entry->status === 'posted', 'dash-priority-critical' => $entry->status === 'voided'])>{{ $entry::STATUS_LABELS[$entry->status] }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@else
    <div class="dash-empty-state"><h2>No ledger entries found.</h2><p>Record a collection or expense, or adjust your filters.</p></div>
@endif