@extends('layouts.dashboard')
@section('title', 'Barangay projects')
@section('breadcrumb', 'Project transparency')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Finance & community transparency</p><h1>Barangay projects<span>.</span></h1><p class="dash-page-description">Publish project descriptions and progress, linked to a budget allocation.</p></div><a class="dash-button dash-button-primary" href="{{ route('projects.create') }}">Create project</a></header>
    @include('finance._nav')
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="dash-panel dash-filter-form" method="GET" action="{{ route('projects.index') }}" role="search" aria-label="Search barangay projects">
        <div>
            <label class="form-label" for="project-search">Title or location</label>
            <input class="form-control" id="project-search" name="q" type="search" maxlength="150" value="{{ $search }}">
        </div>
        <div>
            <label class="form-label" for="project-year">Budget year</label>
            <input class="form-control" id="project-year" name="year" type="number" min="1900" max="9999" value="{{ $filters['year'] ?? '' }}" placeholder="All years">
        </div>
        <x-record-filter-select name="status" label="Status" :options="\App\Models\BarangayProject::STATUS_LABELS" :selected="$filters['status'] ?? null" placeholder="All statuses" />
        <x-record-filter-select name="visibility" label="Resident visibility" :options="['published' => 'Published', 'draft' => 'Draft', 'scheduled' => 'Scheduled']" :selected="$filters['visibility'] ?? null" placeholder="All projects" />
        <x-record-filter-select name="sort" label="Sort by" :options="$order->labels()" :selected="$filters['sort'] ?? null" />
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if (array_filter($filters))<a class="dash-button dash-button-secondary" href="{{ route('projects.index') }}">Clear filters</a>@endif
    </form>
    <x-delete-selection type="projects" />
    @include('projects._cards', ['staffView' => true])
@endsection