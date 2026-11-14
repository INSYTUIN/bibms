@extends('layouts.dashboard')

@section('title', 'Reports')
@section('breadcrumb', 'Reports')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/bibms-reports.css') }}">
@endpush

@section('content')
    <header class="dash-page-heading">
        <div>
            <p class="dash-eyebrow">Records into perspective</p>
            <h1>Reports<span>.</span></h1>
            <p class="dash-page-description">Review a period, print a summary, or download records for your work.</p>
        </div>
    </header>

    <div class="report-catalog">
        @foreach ($reports as $type => $definition)
            <a class="dash-panel report-card" href="{{ route('reports.show', $type) }}">
                <span class="report-card-icon"><x-bibms-icon :name="$definition['icon']" /></span>
                <h2>{{ $definition['title'] }}</h2>
                <p>{{ $definition['description'] }}</p>
                <span class="report-card-link">Open report <x-bibms-icon name="arrow-right" /></span>
            </a>
        @endforeach
    </div>
    <p class="report-note">Reports use live registered records. Choose a date range in each report. Times are shown in Asia/Manila.</p>
@endsection