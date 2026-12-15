@extends('layouts.dashboard')
@section('title', 'Household profile')
@section('breadcrumb', 'Households / Profile')
@section('content')
    <header class="dash-page-heading">
        <div><p class="dash-eyebrow">Household profile</p><h1>{{ $household->number_label }}<span>.</span></h1><p class="dash-page-description"><a class="dash-record-link" href="{{ route('puroks.show', $household->purok) }}">{{ $household->purok->name }} · {{ $household->purok->reference }}</a> · Barangay Balutakay</p></div>
        <div class="d-flex flex-wrap gap-2">
            @can('manage-households')<a class="dash-button dash-button-primary" href="{{ route('households.edit', $household) }}">Edit household</a>@endcan
            <a class="dash-button dash-button-secondary" href="{{ route('households.index') }}">Household register</a>
        </div>
    </header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif

    <section class="dash-metrics" aria-label="Household member totals">
        @foreach (['Registered members' => $household->residents_count, 'Minors (under 18)' => $household->minors_count, 'Senior citizens (60+)' => $household->seniors_count] as $label => $count)
            <article class="dash-metric-card"><span class="dash-metric-label">{{ $label }}</span><p class="dash-metric-value">{{ number_format($count) }}</p></article>
        @endforeach
    </section>
    <div class="dash-insights-grid">
        <section class="dash-panel" aria-labelledby="household-details-title">
            <div class="dash-panel-heading"><h2 id="household-details-title">Household details</h2></div>
            <dl class="dash-profile-details">
                <div><dt>Household number</dt><dd>{{ $household->number_label }}</dd></div>
                <div><dt>Purok</dt><dd><a class="dash-record-link" href="{{ route('puroks.show', $household->purok) }}">{{ $household->purok->name }} · {{ $household->purok->reference }}</a></dd></div>
                <div><dt>Date of survey</dt><dd>{{ $household->survey_date?->format('M j, Y') ?? 'Not recorded' }}</dd></div>
                <div>
                    <dt>Househead</dt>
                    <dd>
                        @if ($household->househead)
                            <a class="dash-record-link" href="{{ route('residents.show', $household->househead) }}">{{ $household->househead->full_name }}</a>
                        @else
                            Unassigned
                        @endif
                    </dd>
                </div>
            </dl>
            @if ($househeadOptions->isNotEmpty())
                <form method="POST" action="{{ route('households.househead.update', $household) }}" class="mt-3">
                    @csrf
                    @method('PUT')
                    <label class="form-label" for="househead_id">Change househead</label>
                    <select id="househead_id" name="househead_id" class="form-select @error('househead_id') is-invalid @enderror" required
                            @error('househead_id') aria-invalid="true" aria-describedby="househead-error" @enderror>
                        <option value="">Choose a household member</option>
                        @foreach ($househeadOptions as $member)
                            <option value="{{ $member->id }}" @selected(filter_var(old('househead_id', $household->househead?->id), FILTER_VALIDATE_INT) === $member->id)>
                                {{ $member->full_name }} · {{ $member->reference }}
                            </option>
                        @endforeach
                    </select>
                    @error('househead_id')<div id="househead-error" class="invalid-feedback">{{ $message }}</div>@enderror
                    <button type="submit" class="dash-button dash-button-secondary mt-2">Save househead</button>
                </form>
            @endif
        </section>
        <section class="dash-panel" aria-labelledby="household-record-title">
            <div class="dash-panel-heading"><h2 id="household-record-title">Registration details</h2></div>
            <dl class="dash-profile-details">
                <div><dt>Registered</dt><dd>{{ $household->created_at?->timezone('Asia/Manila')->format('F j, Y · g:i A') ?? 'Not recorded' }}</dd></div>
                <div><dt>Last updated</dt><dd>{{ $household->updated_at?->timezone('Asia/Manila')->format('F j, Y · g:i A') ?? 'Not recorded' }}</dd></div>
            </dl>
            <p class="small text-muted mt-3 mb-0">Age groups use recorded dates of birth and today's date in Manila. Members without a birth date are included in the total only.</p>
        </section>
    </div>

    <section class="dash-panel dash-register-panel mt-4" aria-labelledby="household-members-title">
        <div class="dash-panel-heading flex-wrap p-4">
            <h2 id="household-members-title">Household members</h2>
            @can('manage-residents')@if ($household->household_no)<a class="dash-button dash-button-primary" href="{{ route('residents.create', ['household_id' => $household->id]) }}"><x-bibms-icon name="plus" /> Register resident</a>@else<span class="text-muted small">Edit this household to confirm its survey number before adding residents.</span>@endif @endcan
        </div>
        @if ($residents->isNotEmpty())
            <div class="table-responsive" role="region" aria-label="Household members" tabindex="0">
                <table class="table dash-register-table">
                    <caption class="visually-hidden">Members registered to {{ $household->number_label }}, with links to their resident profiles.</caption>
                    <thead><tr><th scope="col">Resident</th><th scope="col">Date of birth</th><th scope="col">Age</th><th scope="col">Sex</th><th scope="col">Civil status</th><th scope="col">Contact number</th></tr></thead>
                    <tbody>
                        @foreach ($residents as $resident)
                            <tr>
                                <th scope="row"><a class="dash-record-link" href="{{ route('residents.show', $resident) }}">{{ $resident->full_name }}</a><small class="registry-id">{{ $resident->reference }}{{ $resident->is_househead ? ' · Househead' : '' }}</small></th>
                                <td>{{ $resident->birth_date?->format('M j, Y') ?? 'Not recorded' }}</td>
                                <td>@if ($resident->birth_date && $resident->birth_date->toDateString() <= $today->toDateString()){{ (int) \Carbon\CarbonImmutable::parse($resident->birth_date->toDateString(), 'Asia/Manila')->diffInYears($today, true) }}@else Not recorded @endif</td>
                                <td>{{ $resident->sex ?? 'Not recorded' }}</td>
                                <td>{{ $resident->civil_status ?? 'Not recorded' }}</td>
                                <td>{{ $resident->contact_phone ?? 'Not provided' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @elseif ($residents->total() > 0)
            <div class="dash-empty-state"><h2>No members on this page.</h2><p><a class="dash-record-link" href="{{ route('households.show', $household) }}">Return to the first page</a>.</p></div>
        @else
            <div class="dash-empty-state"><span class="dash-empty-icon"><x-bibms-icon name="people" /></span><h2>No residents registered to this household yet.</h2><p>Members appear here when their resident records are linked to this household.</p></div>
        @endif
        @if ($residents->hasPages())<div class="dash-register-pagination">{{ $residents->links('pagination::bootstrap-5') }}</div>@endif
        @can('view-residents')<div class="p-4"><a class="dash-panel-link" href="{{ route('residents.index', ['household_id' => $household->id]) }}">Open members in the resident register <x-bibms-icon name="arrow-right" /></a></div>@endcan
    </section>
    <div class="mt-4"><x-delete-single type="households" :id="$household->id" label="household" /></div>
@endsection