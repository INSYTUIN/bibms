@extends('layouts.dashboard')
@section('title', 'Edit budget')
@section('breadcrumb', 'Edit budget')
@section('content')
    <section class="dash-page-heading"><div><p class="dash-eyebrow">Barangay finance</p><h1>Edit budget<span>.</span></h1><p class="dash-page-description">Previous allocations remain in the change history.</p></div><a class="dash-button dash-button-secondary" href="{{ route('finance.budgets.show', $budget) }}">Back to budget</a></section>
    <form class="dash-panel dash-household-form" action="{{ route('finance.budgets.update', $budget) }}" method="POST">
        @csrf
        @method('PUT')
        @include('finance.budgets._form')
        <div class="dash-form-actions"><button class="dash-button dash-button-primary" type="submit">Save allocation</button><a class="dash-button dash-button-secondary" href="{{ route('finance.budgets.show', $budget) }}">Cancel</a></div>
    </form>
@endsection