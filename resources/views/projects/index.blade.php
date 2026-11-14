@extends('layouts.dashboard')
@section('title', 'Barangay projects')
@section('breadcrumb', 'Project transparency')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Finance & community transparency</p><h1>Barangay projects<span>.</span></h1><p class="dash-page-description">Publish project descriptions and progress, linked to a budget allocation.</p></div><a class="dash-button dash-button-primary" href="{{ route('projects.create') }}">Create project</a></header>
    @include('finance._nav')
    @include('projects._cards', ['staffView' => true])
@endsection