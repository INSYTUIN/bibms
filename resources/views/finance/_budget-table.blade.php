@if ($budgets->isNotEmpty())
    <div class="table-responsive" role="region" aria-label="Budget allocations" tabindex="0">
        <table class="table dash-register-table">
            <caption class="visually-hidden">Budget allocations and posted expenses in Philippine pesos.</caption>
            <thead><tr>@if ($deletable ?? false)@can('delete-records')<th scope="col" data-delete-for="delete-budgets" hidden>Select</th>@endcan @endif<th scope="col">Budget</th><th scope="col">Year</th><th scope="col">Allocated</th><th scope="col">Posted expenses</th><th scope="col">Available</th></tr></thead>
            <tbody>
                @foreach ($budgets as $budget)
                    <tr>
                        @if ($deletable ?? false)@can('delete-records')<td data-delete-for="delete-budgets" hidden><x-delete-choice type="budgets" :id="$budget->id" :label="$budget->name" /></td>@endcan @endif
                        <th scope="row"><a class="dash-record-link" href="{{ route('finance.budgets.show', $budget) }}">{{ $budget->name }}</a></th>
                        <td>{{ $budget->fiscal_year }}</td>
                        <td class="dash-money">{{ \App\Money::format($budget->allocated_cents) }}</td>
                        <td class="dash-money">{{ \App\Money::format((int) $budget->spent_cents) }}</td>
                        <td class="dash-money">{{ \App\Money::format($budget->allocated_cents - (int) $budget->spent_cents) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@else
    <div class="dash-empty-state"><h2>No budget allocations found.</h2><p>Create an allocation to start tracking expenses against a budget.</p></div>
@endif