@extends('layouts.dashboard')
@section('title', $project->title)
@section('breadcrumb', 'Barangay project')
@section('content')
    <header class="dash-page-heading"><div><p class="dash-eyebrow">{{ $project::STATUS_LABELS[$project->status] }} · FY {{ $project->budget->fiscal_year }}</p><h1>{{ $project->title }}</h1><p class="dash-page-description">{{ $project->location }}</p></div></header>
    <div class="dash-insights-grid">
        <section class="dash-panel"><h2>About this project</h2><p class="dash-record-prose">{{ $project->description }}</p><label for="project-progress">Project progress · {{ $project->progress }}%</label><progress class="portal-progress" id="project-progress" value="{{ $project->progress }}" max="100">{{ $project->progress }}%</progress>
            @if($project->proof_image_path)<h3 class="h5 mt-4">Project proof</h3><img class="portal-project-proof portal-project-proof-detail" src="{{ route('portal.projects.proof-image', $project) }}" alt="Proof image for {{ $project->title }}">@endif
        </section>
        <section class="dash-panel"><h2>Project finances</h2><dl class="dash-profile-details">
            <div><dt>Budget allocation</dt><dd>{{ \App\Money::format($project->budget->allocated_cents) }}</dd></div>
            <div><dt>Posted spending</dt><dd>{{ \App\Money::format((int)$project->budget->spent_cents) }}</dd></div>
            <div><dt>Available allocation</dt><dd>{{ \App\Money::format($project->budget->allocated_cents - (int)$project->budget->spent_cents) }}</dd></div>
        </dl><p class="form-text">Totals reflect the current linked budget. Voided expenses are excluded. Available allocation is the unspent budget allocation.</p></section>
    </div>
    <p class="form-text mt-4">Project details last updated {{ $project->updated_at->timezone('Asia/Manila')->format('M j, Y') }}.</p>
    <a class="dash-button dash-button-secondary" href="{{ route('portal.index') }}#barangay-projects">Back to barangay projects</a>
@endsection
