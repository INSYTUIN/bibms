@extends('layouts.dashboard')

@section('title', 'Overview')
@section('breadcrumb', 'Overview')

@section('content')
    <section class="dash-page-heading" aria-labelledby="overview-title">
        <div>
            <p class="dash-eyebrow">Community first. Always.</p>
            <h1 id="overview-title">Barangay overview<span>.</span></h1>
            <p class="dash-page-description">A clearer view of your community and daily operations.</p>
        </div>
        @can('manage-households')
            <a class="dash-button dash-button-primary" href="{{ $purokCount ? route('households.create') : route('puroks.create') }}">
                <x-bibms-icon name="plus" /> {{ $purokCount ? 'Add household' : 'Add purok' }}
            </a>
        @endcan
        @cannot('manage-households')
            @can('view-households')
                <a class="dash-button dash-button-primary" href="{{ route('households.index') }}">
                    <x-bibms-icon name="household" /> Household register
                </a>
            @endcan
        @endcannot
    </section>

    @canany(['view-households', 'access-emergency', 'access-health', 'access-finance'])
        <nav class="dash-subnav" aria-label="Overview categories">
            @foreach ([
                ['view-activities', 'overview-activities', 'Activities'],
                ['access-finance', 'overview-finance', 'Finance & budget'],
                ['view-households', 'overview-puroks', 'Puroks'],
                ['access-emergency', 'overview-emergency', 'Emergency'],
                ['access-emergency', 'overview-evacuations', 'Evacuations'],
                ['access-health', 'overview-health', 'Health'],
            ] as [$ability, $section, $label])
                @can($ability)
                    <a class="dash-button dash-button-secondary" href="#{{ $section }}">{{ $label }}</a>
                @endcan
            @endforeach
        </nav>

        @include('announcements._preview')

        <div class="mb-4 dash-overview-category" id="overview-activities">
            @include('activities._upcoming')
        </div>

        @can('access-finance')
            <section class="mb-4 dash-overview-category" id="overview-finance" aria-labelledby="overview-finance-title">
                <div class="dash-section-heading flex-wrap">
                    <div>
                        <h2 class="fs-5" id="overview-finance-title">Finance &amp; budget</h2>
                        <p>Budget year {{ $financeYear }}</p>
                    </div>
                    <a class="dash-record-link" href="{{ route('finance.index') }}">Open finance overview</a>
                </div>
                <x-overview-metrics label="Finance totals" :metrics="[
                    'Allocated budget' => \App\Money::format($financeAllocatedCents),
                    'Posted collections' => \App\Money::format($financeCollectionCents),
                    'Posted expenses' => \App\Money::format($financeExpenseCents),
                    'Available budget' => \App\Money::format($financeAvailableCents),
                ]" />
            </section>
        @endcan

        @can('view-households')
            <section class="mb-4 dash-overview-category" id="overview-puroks" aria-labelledby="overview-puroks-title">
                <div class="dash-section-heading flex-wrap">
                    <div>
                        <h2 class="fs-5" id="overview-puroks-title">Puroks</h2>
                        <p>Live records from the barangay register.</p>
                    </div>
                    <div class="d-flex gap-3 flex-wrap">
                        <a class="dash-record-link" href="{{ route('puroks.index') }}">Open Purok directory</a>
                        <a class="dash-record-link" href="{{ route('households.index') }}">Open household register</a>
                        @can('view-residents')
                            <a class="dash-record-link" href="{{ route('residents.index') }}">Open resident register</a>
                        @endcan
                    </div>
                </div>
                <x-overview-metrics label="Purok totals" :metrics="[
                    'Registered puroks' => $purokCount,
                    'Registered households' => $householdCount,
                    'Total residents' => $residentCount,
                    'Households without residents' => $emptyHouseholdCount,
                ]" />
                <x-chart-disclosure title="Purok charts">
                    <div class="dash-insights-grid">
                        <x-record-breakdown-chart title="Households by Purok" :counts="$householdsByPurok" empty-text="No puroks registered yet." />
                        @can('view-residents')
                            <x-record-breakdown-chart title="Residents by Purok" :counts="$residentsByPurok" empty-text="No puroks registered yet." />
                        @endcan
                    </div>
                </x-chart-disclosure>
            </section>
        @endcan

        @can('access-emergency')
            <section class="mb-4 dash-overview-category" id="overview-emergency" aria-labelledby="overview-emergency-title">
                <div class="dash-section-heading flex-wrap">
                    <div>
                        <h2 class="fs-5" id="overview-emergency-title">Emergency management</h2>
                        <p>{{ number_format($activeIncidentCount) }} active</p>
                    </div>
                    <a class="dash-record-link" href="{{ route('emergency.index') }}">Open incident register</a>
                </div>
                <x-overview-metrics label="Emergency incident totals" :metrics="[
                    'Open incidents' => (int) ($incidentStatusCounts['open'] ?? 0),
                    'Responding incidents' => (int) ($incidentStatusCounts['responding'] ?? 0),
                    'Resolved incidents' => (int) ($incidentStatusCounts['resolved'] ?? 0),
                ]" />
                <x-chart-disclosure title="Emergency charts">
                    <div class="dash-insights-grid">
                        <x-record-breakdown-chart title="Incidents by Purok" :counts="$emergencyBreakdown['purokCounts']" empty-text="No incidents recorded yet." />
                        <x-record-breakdown-chart title="Incidents by category" :counts="$emergencyBreakdown['categoryCounts']" :labels="\App\Models\EmergencyIncident::CATEGORY_LABELS" empty-text="No incidents recorded yet." />
                    </div>
                </x-chart-disclosure>
            </section>

            <section class="mb-4 dash-overview-category" id="overview-evacuations" aria-labelledby="overview-evacuations-title">
                <div class="dash-section-heading flex-wrap">
                    <h2 class="fs-5" id="overview-evacuations-title">Evacuations</h2>
                    <a class="dash-record-link" href="{{ route('evacuations.index') }}">Open evacuation centers</a>
                </div>
                @include('evacuations._chart', ['totals' => $evacuationTotals, 'daily' => $evacuationDaily])
            </section>
        @endcan

        @can('access-health')
            <section class="mb-4 dash-overview-category" id="overview-health" aria-labelledby="overview-health-title">
                <div class="dash-section-heading flex-wrap">
                    <div>
                        <h2 class="fs-5" id="overview-health-title">Community health</h2>
                        <p>{{ number_format($pendingHealthFollowUps) }} pending {{ $pendingHealthFollowUps === 1 ? 'follow-up' : 'follow-ups' }}</p>
                    </div>
                    <div class="d-flex gap-3 flex-wrap">
                        <a class="dash-record-link" href="{{ route('health.index') }}">Open health records</a>
                        <a class="dash-record-link" href="{{ route('appointments.index') }}">Open appointment requests</a>
                    </div>
                </div>
                <x-overview-metrics label="Health service totals" :metrics="[
                    'Health records' => $healthRecordCount,
                    'Overdue follow-ups' => $overdueHealthFollowUps,
                    'Appointment requests' => (int) $appointmentStatusCounts->sum('total'),
                ]" />
                <x-chart-disclosure title="Health service charts">
                    <div class="dash-insights-grid mb-3">
                        <x-record-breakdown-chart title="Visits by Purok" :counts="$healthBreakdown['purokCounts']" empty-text="No health visits recorded yet." />
                        <x-record-breakdown-chart title="Visits by service" :counts="$healthBreakdown['serviceCounts']" :labels="\App\Models\HealthRecord::SERVICE_LABELS" empty-text="No health visits recorded yet." />
                    </div>
                    <x-record-breakdown-chart title="Appointments by status" :counts="$appointmentStatusCounts" :labels="\App\Models\HealthAppointment::STATUS_LABELS" empty-text="No appointments requested yet." />
                </x-chart-disclosure>
            </section>
        @endcan

    @else
        <section class="dash-panel dash-pending-panel">
            <span class="dash-pending-icon"><x-bibms-icon name="lock" /></span>
            <p class="dash-eyebrow">Welcome to your workspace</p>
            <h2>Your staff access is pending.</h2>
            <p>Your barangay administrator can assign a role so you can access the appropriate records and services.</p>
        </section>
    @endcanany
@endsection
