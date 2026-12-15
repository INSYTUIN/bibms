<div class="portal-services">
    @forelse($projects as $project)
        <article class="dash-panel portal-project">
            <div class="portal-project-meta"><span>{{ $project::STATUS_LABELS[$project->status] }}</span><span>FY {{ $project->budget->fiscal_year }}</span></div>
            @if($project->proof_image_path)
                <img class="portal-project-proof" src="{{ route($staffView ? 'projects.proof-image' : 'portal.projects.proof-image', $project) }}" alt="Proof image for {{ $project->title }}" loading="lazy">
            @endif
            <h2>{{ $project->title }}</h2><p>{{ $project->location }}</p>
            <label for="project-progress-{{ $project->id }}">Project progress · {{ $project->progress }}%</label>
            <progress id="project-progress-{{ $project->id }}" max="100" value="{{ $project->progress }}">{{ $project->progress }}%</progress>
            <dl class="dash-profile-details">
                <div><dt>Allocated budget</dt><dd>{{ \App\Money::format($project->budget->allocated_cents) }}</dd></div>
                <div><dt>Posted spending</dt><dd>{{ \App\Money::format((int)$project->budget->spent_cents) }}</dd></div>
            </dl>
            @if($staffView)
                <x-delete-choice type="projects" class="mb-3" :id="$project->id" :label="$project->title" />
                <p class="form-text">{{ $project->published_at?->isFuture() ? 'Scheduled for publication' : ($project->published_at ? 'Published to residents' : 'Draft') }}</p>
                <a class="dash-button dash-button-secondary" href="{{ route('projects.edit', $project) }}">Manage project</a>
            @else
                <a class="dash-button dash-button-secondary" href="{{ route('portal.projects.show', $project) }}">View project</a>
            @endif
        </article>
    @empty
        <section class="dash-panel"><p>{{ $staffView && ! empty(array_filter($filters ?? [])) ? 'No projects matched your filters.' : ($staffView ? 'No projects yet.' : 'No published projects yet.') }}</p></section>
    @endforelse
</div>
<div class="mt-4">{{ $projects->links('pagination::bootstrap-5') }}</div>
