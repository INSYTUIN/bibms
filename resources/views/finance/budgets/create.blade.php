@extends('layouts.dashboard')
@section('title', 'Create budget')
@section('breadcrumb', 'Create budget')
@section('content')
    <section class="dash-page-heading"><div><p class="dash-eyebrow">Barangay finance</p><h1>Create budget<span>.</span></h1><p class="dash-page-description">Set a spending allocation for a program or service.</p></div><a class="dash-button dash-button-secondary" href="{{ route('finance.budgets.index') }}">Budget allocations</a></section>
    <form class="dash-panel dash-household-form" action="{{ route('finance.budgets.store') }}" method="POST">
        @csrf
        @include('finance.budgets._form')
        <div class="dash-form-actions"><button class="dash-button dash-button-primary" type="submit">Create budget</button><a class="dash-button dash-button-secondary" href="{{ route('finance.budgets.index') }}">Cancel</a></div>
    </form>
@endsection