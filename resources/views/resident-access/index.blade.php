@extends('layouts.dashboard')
@section('title', 'Resident account requests')
@section('breadcrumb', 'Resident accounts')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Community access</p><h1>Resident account requests<span>.</span></h1><p class="dash-page-description">Verify sign-ups against existing resident records. You can also issue accounts from a resident profile.</p></div><a class="dash-button dash-button-secondary" href="{{ route('residents.index') }}">Resident register</a></header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <x-delete-selection type="access_requests" />
    <section class="dash-panel dash-register-panel">
        <div class="table-responsive"><table class="table dash-register-table"><thead><tr>@can('delete-records')<th scope="col" data-delete-for="delete-access_requests" hidden>Select</th>@endcan<th>Name</th><th>Email</th><th>Requested</th><th>Status</th><th>Review</th></tr></thead><tbody>
            @forelse ($requests as $accessRequest)
                <tr>@can('delete-records')<td data-delete-for="delete-access_requests" hidden><x-delete-choice type="access_requests" :id="$accessRequest->id" :label="$accessRequest->user->name" /></td>@endcan<td>{{ $accessRequest->user->name }}</td><td>{{ $accessRequest->user->email }}</td><td>{{ $accessRequest->created_at->timezone('Asia/Manila')->format('M j, Y') }}</td><td>{{ $accessRequest::STATUS_LABELS[$accessRequest->status] }}</td><td><a class="dash-record-link" href="{{ route('resident-access.show', $accessRequest) }}">Review request</a></td></tr>
            @empty<tr><td colspan="5">No resident account requests yet.</td></tr>@endforelse
        </tbody></table></div>
        <div class="dash-register-pagination">{{ $requests->links('pagination::bootstrap-5') }}</div>
    </section>
@endsection