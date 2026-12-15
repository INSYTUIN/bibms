@extends('layouts.dashboard')
@section('title', $project->exists ? 'Manage project' : 'Create project')
@section('breadcrumb', 'Barangay projects')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">Community transparency</p><h1>{{ $project->exists ? 'Manage project' : 'Create project' }}<span>.</span></h1><p class="dash-page-description">Published descriptions and totals appear in the resident portal.</p></div><a class="dash-button dash-button-secondary" href="{{ route('projects.index') }}">All projects</a></header>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <section class="dash-panel"><form action="{{ $project->exists ? route('projects.update', $project) : route('projects.store') }}" method="POST" enctype="multipart/form-data">@csrf
        @if($project->exists) @method('PUT') <input type="hidden" name="version" value="{{ $project->version }}"><p><strong>Linked budget:</strong> {{ $project->budget->name }} · FY {{ $project->budget->fiscal_year }}</p>
        @else
            <x-form-field type="select" name="budget_id" label="Project budget allocation" required><option value="">Select an unlinked budget</option>@foreach($budgets as $budget)<option value="{{ $budget->id }}" @selected((string)old('budget_id') === (string)$budget->id)>{{ $budget->name }} · FY {{ $budget->fiscal_year }}</option>@endforeach</x-form-field>
            <p class="form-text">Each budget can be linked to one project. <a href="{{ route('finance.budgets.create') }}">Create a budget allocation</a> if needed. The link is fixed after creation.</p>
        @endif
        <x-form-field name="title" label="Project title" :value="$project->title" required maxlength="150" />
        <x-form-field name="location" label="Project location" :value="$project->location" required maxlength="255" />
        <x-form-field type="textarea" name="description" label="Description for residents" :value="$project->description" required rows="6" maxlength="5000" />
        <div class="mb-3">
            <label class="form-label" for="proof_image">Project proof image <span class="text-muted">(optional)</span></label>
            <input class="form-control" id="proof_image" name="proof_image" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" aria-describedby="proof-image-help">
            <div class="form-text" id="proof-image-help">Upload a JPG, PNG, or WebP image up to 5 MB. Residents can view it when this project is published.</div>
            @error('proof_image')<div class="text-danger small">{{ $message }}</div>@enderror
        </div>
        @if($project->proof_image_path)
            <div class="project-proof-current mb-3">
                <p class="form-label">Current proof image</p>
                <img src="{{ route('projects.proof-image', $project) }}" alt="Proof image for {{ $project->title }}">
                <label class="d-flex align-items-center gap-2 mt-2"><input type="checkbox" name="remove_proof_image" value="1" @checked(old('remove_proof_image'))> Remove current image</label>
                @error('remove_proof_image')<div class="text-danger small">{{ $message }}</div>@enderror
            </div>
        @endif
        <div class="dash-field-grid">
            <x-form-field type="select" name="status" label="Project status" required>@foreach($project::STATUS_LABELS as $value => $label)<option value="{{ $value }}" @selected(old('status', $project->status) === $value)>{{ $label }}</option>@endforeach</x-form-field>
            <x-form-field name="progress" type="number" label="Progress (%)" :value="$project->progress" required min="0" max="100" />
        </div>
        <x-form-field type="select" name="publish" label="Resident visibility" required><option value="0" @selected((string)old('publish', $project->published_at ? '1' : '0') === '0')>Draft (staff only)</option><option value="1" @selected((string)old('publish', $project->published_at ? '1' : '0') === '1')>Published to residents</option></x-form-field>
        <p class="form-text">Only the project description, progress, and budget totals are shared. Ledger entries, payer details, and internal notes stay within Finance.</p>
        <button class="dash-button dash-button-primary" type="submit">Save project</button>
    </form></section>
    <div class="mt-4"><x-delete-single type="projects" :id="$project->id" label="project" /></div>
@endsection
