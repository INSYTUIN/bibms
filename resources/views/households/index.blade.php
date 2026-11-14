@extends('layouts.dashboard')

@section('title', 'Households')
@section('breadcrumb', 'Households')

@section('content')
    <section class="dash-page-heading" aria-labelledby="households-title">
        <div>
            <p class="dash-eyebrow">Community records</p>
            <h1 id="households-title">Household register<span>.</span></h1>
            <p class="dash-page-description">A shared starting point for the families we serve.</p>
        </div>
        @can('manage-households')
            <a href="{{ route('households.create') }}" class="dash-button dash-button-primary">
                <x-bibms-icon name="plus" /> Add household
            </a>
        @endcan
    </section>

    @if (session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif

    <section class="dash-panel dash-register-panel" aria-label="Registered households">
        <div class="dash-register-summary">
            <x-bibms-icon name="household" />
            <span><strong>{{ number_format($households->total()) }}</strong> {{ $households->total() === 1 ? 'household' : 'households' }} registered</span>
        </div>

        @if ($households->isNotEmpty())
            <div class="table-responsive" role="region" aria-label="Household records" tabindex="0">
                <table class="table dash-register-table">
                    <caption class="visually-hidden">Registered household numbers, puroks, addresses, and contact numbers.</caption>
                    <thead>
                        <tr>
                            <th scope="col">Household number</th>
                            <th scope="col">Purok / Sitio</th>
                            <th scope="col">Address</th>
                            <th scope="col">Contact number</th>
                            <th scope="col">Residents</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($households as $household)
                            <tr>
                                <th scope="row">{{ $household->household_no }}</th>
                                <td>{{ $household->purok }}</td>
                                <td>{{ $household->address }}</td>
                                <td>{{ $household->contact_phone ?? 'Not provided' }}</td>
                                <td>
                                    @can('view-residents')
                                        <a class="dash-record-link" href="{{ route('residents.index', ['household_id' => $household->id]) }}">{{ $household->residents_count }} {{ $household->residents_count === 1 ? 'resident' : 'residents' }}</a>
                                    @endcan
                                    @can('manage-residents')
                                        <a class="dash-record-link d-block mt-1" href="{{ route('residents.create', ['household_id' => $household->id]) }}">Register resident</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="dash-empty-state">
                <span class="dash-empty-icon"><x-bibms-icon name="household" /></span>
                @if ($households->total() === 0)
                    <h2>No households recorded yet.</h2>
                    @can('manage-households')
                        <p>Add the first household to start building your community register.</p>
                    @else
                        <p>Households added by your barangay administrator will appear here.</p>
                    @endcan
                @else
                    <h2>No households on this page.</h2>
                    <p><a class="dash-panel-link" href="{{ route('households.index') }}">Return to the household register <x-bibms-icon name="arrow-right" /></a></p>
                @endif
            </div>
        @endif

        @if ($households->hasPages())
            <div class="dash-register-pagination">{{ $households->links('pagination::bootstrap-5') }}</div>
        @endif
    </section>
@endsection
