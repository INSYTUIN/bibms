<?php

namespace App\Http\Controllers;

use App\Models\BarangayProject;
use App\Models\Budget;
use App\RecordOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class BarangayProjectController extends Controller
{
    public function index(Request $request): View
    {
        $order = new RecordOrder([
            'newest' => ['Newest registered', ['id' => 'desc']],
            'title' => ['Project title A–Z', ['title' => 'asc', 'id' => 'asc']],
            'progress' => ['Highest progress', ['progress' => 'desc', 'title' => 'asc', 'id' => 'asc']],
        ]);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(array_keys(BarangayProject::STATUS_LABELS))],
            'visibility' => ['nullable', Rule::in(['published', 'draft', 'scheduled'])],
            'year' => ['nullable', 'integer', 'between:1900,9999'],
            'sort' => ['nullable', $order->rule()],
        ]);
        $search = trim($filters['q'] ?? '');
        $query = BarangayProject::query()->withPublicBudget()
            ->when($search !== '', fn (Builder $projects) => $projects->where(
                fn (Builder $project) => $project->whereLike('title', '%'.$search.'%')->orWhereLike('location', '%'.$search.'%')
            ))
            ->when(isset($filters['status']), fn (Builder $projects) => $projects->where('status', $filters['status']))
            ->when(isset($filters['year']), fn (Builder $projects) => $projects->whereHas('budget', fn (Builder $budget) => $budget->where('fiscal_year', $filters['year'])));
        match ($filters['visibility'] ?? null) {
            'published' => $query->published(),
            'draft' => $query->whereNull('published_at'),
            'scheduled' => $query->where('published_at', '>', now()),
            default => null,
        };
        $projects = $order->apply($query, $filters['sort'] ?? null)->paginate(12)->withQueryString();

        return view('projects.index', compact('projects', 'filters', 'order', 'search'));
    }

    public function create(): View
    {
        return view('projects.form', [
            'project' => new BarangayProject,
            'budgets' => Budget::query()->whereNotIn('id', BarangayProject::query()->select('budget_id'))->orderByDesc('fiscal_year')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $project = $this->save($request, $data);

        return redirect()->route('projects.edit', $project)->with('success', 'Project saved.');
    }

    public function edit(BarangayProject $project): View
    {
        $project->load('budget');

        return view('projects.form', ['project' => $project, 'budgets' => collect()]);
    }

    public function update(Request $request, BarangayProject $project): RedirectResponse
    {
        $data = $this->validatedData($request, true);
        $this->save($request, $data, $project);

        return redirect()->route('projects.edit', $project)->with('success', 'Project updated.');
    }

    private function save(Request $request, array $data, ?BarangayProject $project = null): BarangayProject
    {
        $newPath = null;
        $oldPath = null;
        $removeOldPath = false;

        try {
            $record = DB::transaction(function () use ($request, $data, $project, &$newPath, &$oldPath, &$removeOldPath): BarangayProject {
                if ($project !== null) {
                    $record = BarangayProject::query()->lockForUpdate()->findOrFail($project->id);
                    if ($record->version !== (int) $data['version']) {
                        throw ValidationException::withMessages(['version' => 'This project changed. Refresh and review the latest details.']);
                    }
                } else {
                    $budget = Budget::query()->lockForUpdate()->findOrFail($data['budget_id']);
                    if (BarangayProject::query()->whereBelongsTo($budget)->exists()) {
                        throw ValidationException::withMessages(['budget_id' => 'This budget already has a project.']);
                    }
                    $record = new BarangayProject;
                    $record->budget_id = $budget->id;
                }

                $upload = $request->file('proof_image');
                if ($upload !== null) {
                    $newPath = $upload->store('project-proofs', 'local');
                    if ($newPath === false) {
                        throw new RuntimeException('The project proof image could not be stored.');
                    }
                    $oldPath = $record->proof_image_path;
                    $record->proof_image_path = $newPath;
                    $record->proof_image_mime_type = $upload->getMimeType();
                    $removeOldPath = $oldPath !== null;
                } elseif (($data['remove_proof_image'] ?? false) && $record->proof_image_path !== null) {
                    $oldPath = $record->proof_image_path;
                    $record->proof_image_path = null;
                    $record->proof_image_mime_type = null;
                    $removeOldPath = true;
                }

                $record->fill(Arr::only($data, ['title', 'location', 'description', 'status', 'progress']));
                $record->published_at = $data['publish'] ? ($record->published_at ?? now()) : null;
                $record->updated_by = $request->user()->id;
                if ($record->exists) {
                    $record->version++;
                }
                $record->save();

                return $record;
            }, 3);
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('local')->delete($newPath);
            }

            throw $exception;
        }

        if ($removeOldPath && $oldPath !== null) {
            Storage::disk('local')->delete($oldPath);
        }

        return $record;
    }

    private function validatedData(Request $request, bool $updating = false): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'location' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'status' => ['required', Rule::in(array_keys(BarangayProject::STATUS_LABELS))],
            'progress' => ['required', 'integer', 'between:0,100'],
            'publish' => ['required', 'boolean'],
            'proof_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'],
            'remove_proof_image' => ['nullable', 'boolean'],
            'budget_id' => [$updating ? 'exclude' : 'required', 'integer', 'exists:budgets,id', Rule::unique('barangay_projects', 'budget_id')],
            'version' => [$updating ? 'required' : 'exclude', 'integer', 'min:1'],
        ]);
        if ($request->hasFile('proof_image') && ($data['remove_proof_image'] ?? false)) {
            throw ValidationException::withMessages(['remove_proof_image' => 'Choose either a replacement image or remove the current image.']);
        }
        if (($data['status'] === 'completed' && (int) $data['progress'] !== 100) || ($data['status'] === 'planned' && (int) $data['progress'] !== 0)) {
            throw ValidationException::withMessages(['progress' => 'Planned projects must be at 0%; completed projects must be at 100%.']);
        }

        return $data;
    }
}
