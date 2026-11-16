@extends('layouts.dashboard')
@section('title', 'Staff accounts')
@section('breadcrumb', 'Staff accounts')
@section('content')
    <section class="dash-page-heading" aria-labelledby="staff-title">
        <div>
            <p class="dash-eyebrow">Administration</p>
            <h1 id="staff-title">Staff accounts<span>.</span></h1>
            <p class="dash-page-description">Manage staff logins and access across your workspace.</p>
        </div>
        <a class="dash-button dash-button-primary" href="{{ route('users.create') }}"><x-bibms-icon name="plus" /> Create staff account</a>
    </section>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <form class="dash-panel dash-filter-form" method="GET" action="{{ route('users.index') }}" role="search" aria-label="Search staff accounts">
        <div>
            <label class="form-label" for="staff-search">Name or email</label>
            <input class="form-control" type="search" id="staff-search" name="q" maxlength="100" value="{{ $search }}" placeholder="Find a staff member">
        </div>
        <div>
            <label class="form-label" for="staff-role-filter">Role</label>
            <select class="form-select" id="staff-role-filter" name="role">
                <option value="">All roles</option>
                @foreach (auth()->user()::STAFF_ROLE_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="dash-button dash-button-primary" type="submit">Search</button>
        @if ($search !== '' || $role)<a class="dash-button dash-button-secondary" href="{{ route('users.index') }}">Clear filters</a>@endif
    </form>
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <x-delete-selection type="users" />
    <section class="dash-panel dash-register-panel" aria-label="Staff account list">
        <div class="dash-register-summary"><x-bibms-icon name="people" /><span><strong>{{ number_format($users->total()) }}</strong> {{ $users->total() === 1 ? 'account' : 'accounts' }} {{ $search !== '' || $role ? 'found' : 'listed' }}</span></div>
        @if ($users->isNotEmpty())
            <div class="table-responsive" role="region" aria-label="Staff accounts" tabindex="0">
                <table class="table dash-register-table">
                    <caption class="visually-hidden">Staff names, email addresses, roles, and account editing links.</caption>
                    <thead><tr>@can('delete-records')<th scope="col" data-delete-for="delete-users" hidden>Select</th>@endcan<th scope="col">Staff member</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Account</th></tr></thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr>
                                @can('delete-records')<td data-delete-for="delete-users" hidden><x-delete-choice type="users" :id="$user->id" :label="$user->name" :disabled="$user->is(auth()->user())" /></td>@endcan
                                <th scope="row">{{ $user->name }} @if ($user->is(auth()->user()))<span class="dash-soft-label">You</span>@endif</th>
                                <td>{{ $user->email }}</td>
                                <td>{{ $user::STAFF_ROLE_LABELS[$user->role] ?? 'Unknown role' }}</td>
                                <td><a class="dash-record-link" href="{{ route('users.edit', $user) }}" aria-label="Edit account for {{ $user->name }}">Edit account</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="dash-empty-state"><h2>No staff accounts found.</h2><p>Try another name, email, or role.</p></div>
        @endif
        @if ($users->hasPages())<div class="dash-register-pagination">{{ $users->links('pagination::bootstrap-5') }}</div>@endif
    </section>
@endsection