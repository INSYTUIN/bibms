@extends('layouts.dashboard')
@section('title', 'Review resident account')
@section('breadcrumb', 'Resident accounts')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Identity verification</p><h1>{{ $accessRequest->user->name }}</h1><p class="dash-page-description">{{ $accessRequest::STATUS_LABELS[$accessRequest->status] }}</p></div><a class="dash-button dash-button-secondary" href="{{ route('resident-access.index') }}">All requests</a></header>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="dash-insights-grid">
        <section class="dash-panel"><h2>Submitted details</h2><dl class="dash-profile-details">
            @foreach (['Email' => $accessRequest->user->email, 'Date of birth' => $accessRequest->birth_date?->format('M j, Y'), 'Address' => $accessRequest->address, 'Contact' => $accessRequest->contact_phone] as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value ?? 'Not provided' }}</dd></div>@endforeach
        </dl><p class="dash-record-prose">{{ $accessRequest->review_message }}</p></section>
        @if ($accessRequest->status === 'pending')
            <section class="dash-panel"><h2>Review request</h2><p>Verify identity with the resident before linking an account. Approval grants access to that resident's portal.</p>
                <form action="{{ route('resident-access.update', $accessRequest) }}" method="POST">@csrf @method('PUT')
                    <x-form-field type="select" name="decision" label="Decision" required><option value="approved" @selected(old('decision') === 'approved')>Approve and link resident</option><option value="declined" @selected(old('decision') === 'declined')>Decline</option></x-form-field>
                    <x-form-field type="select" name="resident_id" label="Verified resident (required for approval)"><option value="">Select the verified resident</option>
                        @foreach ($residents as $resident)<option value="{{ $resident->id }}" @selected((string)old('resident_id') === (string)$resident->id)>{{ $resident->full_name }} · {{ $resident->birth_date?->format('Y-m-d') ?? 'Birth date unavailable' }} · {{ $resident->household->number_label }} · {{ $resident->reference }}</option>@endforeach
                    </x-form-field>
                    <x-form-field type="textarea" name="review_message" label="Reply to applicant" rows="4" maxlength="2000" required />
                    <button class="dash-button dash-button-primary" type="submit">Save review</button>
                </form>
            </section>
        @endif
    </div>
    <div class="mt-4"><x-delete-single type="access_requests" :id="$accessRequest->id" label="registration request" /></div>
@endsection