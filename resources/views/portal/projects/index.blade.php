@extends('layouts.dashboard')
@section('title', 'Barangay projects')
@section('breadcrumb', 'Barangay projects')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Community transparency</p><h1>Barangay projects<span>.</span></h1><p class="dash-page-description">Published projects and current budget totals from barangay records.</p></div></header>
    @include('projects._cards', ['staffView' => false])
@endsection