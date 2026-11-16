@extends('layouts.dashboard')
@section('title', 'Barangay projects')
@section('breadcrumb', 'Project transparency')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Finance & community transparency</p><h1>Barangay projects<span>.</span></h1><p class="dash-page-description">Publish project descriptions and progress, linked to a budget allocation.</p></div><a class="dash-button dash-button-primary" href="{{ route('projects.create') }}">Create project</a></header>
    @include('finance._nav')
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <x-delete-selection type="projects" />
    @include('projects._cards', ['staffView' => true])
@endsection