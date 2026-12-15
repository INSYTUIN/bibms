<details class="dash-panel mt-4" id="legacy-resident-requests" @if (request()->boolean('legacy') || request()->has('requests_page')) open @endif>
    <summary class="fw-semibold">Earlier resident account requests ({{ number_format($requests->total()) }})</summary>
    <p class="text-muted small my-3">For new portal accounts, open the resident profile and choose Set up portal access.</p>
    <x-delete-selection type="access_requests" />
    <section class="dash-register-panel">
        <div class="table-responsive"><table class="table dash-register-table"><thead><tr>@can('delete-records')<th scope="col" data-delete-for="delete-access_requests" hidden>Select</th>@endcan<th>Name</th><th>Email</th><th>Requested</th><th>Status</th><th>Review</th></tr></thead><tbody>
            @forelse ($requests as $accessRequest)
                <tr>@can('delete-records')<td data-delete-for="delete-access_requests" hidden><x-delete-choice type="access_requests" :id="$accessRequest->id" :label="$accessRequest->user->name" /></td>@endcan<td>{{ $accessRequest->user->name }}</td><td>{{ $accessRequest->user->email }}</td><td>{{ $accessRequest->created_at->timezone('Asia/Manila')->format('M j, Y') }}</td><td>{{ $accessRequest::STATUS_LABELS[$accessRequest->status] }}</td><td><a class="dash-record-link" href="{{ route('resident-access.show', $accessRequest) }}">Review request</a></td></tr>
            @empty<tr><td colspan="5">No resident account requests yet.</td></tr>@endforelse
        </tbody></table></div>
        <div class="dash-register-pagination">{{ $requests->links('pagination::bootstrap-5') }}</div>
    </section>
</details>
