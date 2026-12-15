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
        @include('announcements._preview')
        <section class="dash-metrics" aria-label="Community snapshot">
            @can('view-residents')
                <article class="dash-metric-card">
                    <div class="dash-metric-top">
                        <span class="dash-metric-label">Total residents</span>
                        <span class="dash-icon-tile dash-icon-blue"><x-bibms-icon name="people" /></span>
                    </div>
                    <p class="dash-metric-value">{{ number_format($residentCount) }}</p>
                    <a class="dash-metric-foot" href="{{ route('residents.index') }}"><span class="dash-small-dot dash-dot-blue"></span> Open resident register</a>
                </article>
            @endcan
            @can('view-households')
                <article class="dash-metric-card">
                    <div class="dash-metric-top">
                        <span class="dash-metric-label">Registered households</span>
                        <span class="dash-icon-tile dash-icon-green"><x-bibms-icon name="household" /></span>
                    </div>
                    <p class="dash-metric-value">{{ number_format($householdCount) }}</p>
                    <p class="dash-metric-foot"><span class="dash-small-dot dash-dot-green"></span> Across {{ $purokCount }} {{ $purokCount === 1 ? 'purok' : 'puroks' }}</p>
                </article>
            @endcan
            @can('access-health')
                <article class="dash-metric-card">
                    <div class="dash-metric-top">
                        <span class="dash-metric-label">Health records</span>
                        <span class="dash-icon-tile dash-icon-rose"><x-bibms-icon name="heart" /></span>
                    </div>
                    <p class="dash-metric-value">{{ number_format($healthRecordCount) }}</p>
                    <a class="dash-metric-foot" href="{{ route('health.index') }}"><span class="dash-small-dot dash-dot-rose"></span> Open health records</a>
                </article>
            @endcan
            @can('access-finance')
                <article class="dash-metric-card">
                    <div class="dash-metric-top">
                        <span class="dash-metric-label">Allocated budget</span>
                        <span class="dash-icon-tile dash-icon-amber"><x-bibms-icon name="wallet" /></span>
                    </div>
                    <p class="dash-metric-value dash-finance-value">{{ \App\Money::format($financeAllocatedCents) }}</p>
                    <p class="dash-metric-foot"><span class="dash-small-dot dash-dot-amber"></span> Budget year {{ $financeYear }}</p>
                </article>
            @endcan
        </section>

        @canany(['access-emergency', 'access-health', 'access-finance'])
            <section class="dash-services" aria-labelledby="services-title">
                <div class="dash-section-heading">
                    <div>
                        <h2 id="services-title">Barangay services</h2>
                        <p>One workspace. Better public service.</p>
                    </div>
                    <span class="dash-section-note">Built around your community</span>
                </div>
                <div class="dash-service-grid">
                    @can('access-emergency')
                        <article class="dash-service-card dash-service-emergency">
                            <div class="dash-service-top">
                                <span class="dash-service-icon"><x-bibms-icon name="shield" /></span>
                                <span class="dash-planned-badge">{{ number_format($activeIncidentCount) }} active</span>
                            </div>
                            <h3>Emergency management</h3>
                            <p>Record incidents, coordinate response actions, and track resolutions.</p>
                            <a class="dash-service-bottom" href="{{ route('emergency.index') }}">
                                <span>Open incident register</span>
                                <x-bibms-icon name="arrow-up-right" />
                            </a>
                        </article>
                    @endcan
                    @can('access-health')
                        <article class="dash-service-card dash-service-health">
                            <div class="dash-service-top">
                                <span class="dash-service-icon"><x-bibms-icon name="heart" /></span>
                                <span class="dash-planned-badge">{{ number_format($pendingHealthFollowUps) }} pending {{ $pendingHealthFollowUps === 1 ? 'follow-up' : 'follow-ups' }}</span>
                            </div>
                            <h3>Community health</h3>
                            <p>Organize resident visit records, follow-up dates, and care notes.</p>
                            <a class="dash-service-bottom" href="{{ route('health.index') }}">
                                <span>Open health records</span>
                                <x-bibms-icon name="arrow-up-right" />
                            </a>
                        </article>
                    @endcan
                    @can('access-finance')
                        <article class="dash-service-card dash-service-finance">
                            <div class="dash-service-top">
                                <span class="dash-service-icon"><x-bibms-icon name="wallet" /></span>
                                <span class="dash-planned-badge">{{ \App\Money::format($financeAvailableCents) }} available</span>
                            </div>
                            <h3>Finance &amp; budget</h3>
                            <p>Track allocations, collections, posted expenses, and available budget.</p>
                            <a class="dash-service-bottom" href="{{ route('finance.index') }}">
                                <span>Open finance overview</span>
                                <x-bibms-icon name="arrow-up-right" />
                            </a>
                        </article>
                    @endcan
                </div>
            </section>
        @endcanany

        <div class="dash-insights-grid">
            @can('view-households')
                <section class="dash-panel dash-household-panel" aria-labelledby="household-chart-title">
                    <div class="dash-panel-heading">
                        <div>
                            <h2 id="household-chart-title">Households by purok</h2>
                            <p>A picture of the community we serve.</p>
                        </div>
                        <a class="dash-soft-label" href="{{ route('puroks.index') }}">{{ $purokCount }} {{ $purokCount === 1 ? 'purok' : 'puroks' }}</a>
                    </div>
                    <div class="dash-chart-key"><span class="dash-small-dot dash-dot-green"></span> Registered households <span>· Live records</span></div>
                    @if ($householdsByPurok->isNotEmpty())
                        <dl class="dash-live-chart" aria-label="Registered household counts by purok">
                            @foreach ($householdsByPurok as $purok)
                                <div class="dash-live-chart-row">
                                    <dt><a class="dash-record-link" href="{{ route('puroks.show', $purok) }}">{{ $purok->name }}</a></dt>
                                    <dd>
                                        <span class="dash-live-chart-track" aria-hidden="true"><span class="dash-live-chart-bar" style="width: {{ round($purok->total / $largestPurokCount * 100, 2) }}%"></span></span>
                                        <span>{{ $purok->total }}</span>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    @else
                        <p class="dash-form-intro mt-4">No households registered yet. Purok counts will appear as households are added.</p>
                    @endif
                    <a class="dash-panel-link" href="{{ route('households.index') }}">Open household register <x-bibms-icon name="arrow-right" /></a>
                </section>
            @endcan

            @include('activities._upcoming')
        </div>
    @else
        <section class="dash-panel dash-pending-panel">
            <span class="dash-pending-icon"><x-bibms-icon name="lock" /></span>
            <p class="dash-eyebrow">Welcome to your workspace</p>
            <h2>Your staff access is pending.</h2>
            <p>Your barangay administrator can assign a role so you can access the appropriate records and services.</p>
        </section>
    @endcanany
@endsection
