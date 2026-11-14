<?php

namespace App\Http\Controllers;

use App\Models\BarangayProject;
use App\Models\Budget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BarangayProjectController extends Controller
{
    public function index(): View
    {
        $projects = BarangayProject::query()->withPublicBudget()->latest('id')->paginate(12);

        return view('projects.index', compact('projects'));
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
        $project = DB::transaction(function () use ($request, $data): BarangayProject {
            $budget = Budget::query()->lockForUpdate()->findOrFail($data['budget_id']);
            if (BarangayProject::query()->whereBelongsTo($budget)->exists()) {
                throw ValidationException::withMessages(['budget_id' => 'This budget already has a project.']);
            }
            $project = new BarangayProject(Arr::only($data, ['title', 'location', 'description', 'status', 'progress']));
            $project->budget_id = $budget->id;
            $project->published_at = $data['publish'] ? now() : null;
            $project->updated_by = $request->user()->id;
            $project->save();

            return $project;
        }, 3);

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
        DB::transaction(function () use ($request, $project, $data): void {
            $record = BarangayProject::query()->lockForUpdate()->findOrFail($project->id);
            if ($record->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'This project changed. Refresh and review the latest details.']);
            }
            $record->fill(Arr::only($data, ['title', 'location', 'description', 'status', 'progress']));
            $record->published_at = $data['publish'] ? ($record->published_at ?? now()) : null;
            $record->updated_by = $request->user()->id;
            $record->version++;
            $record->save();
        }, 3);

        return redirect()->route('projects.edit', $project)->with('success', 'Project updated.');
    }

    private function validatedData(Request $request, bool $updating = false): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'location' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'status' => ['required', Rule::in(array_keys(BarangayProject::STATUS_LABELS))],
            'progress' => ['required', 'integer', 'between:0,100'],
            'publish' => ['required', 'boolean'],
            'budget_id' => [$updating ? 'exclude' : 'required', 'integer', 'exists:budgets,id', Rule::unique('barangay_projects', 'budget_id')],
            'version' => [$updating ? 'required' : 'exclude', 'integer', 'min:1'],
        ]);
        if (($data['status'] === 'completed' && (int) $data['progress'] !== 100) || ($data['status'] === 'planned' && (int) $data['progress'] !== 0)) {
            throw ValidationException::withMessages(['progress' => 'Planned projects must be at 0%; completed projects must be at 100%.']);
        }

        return $data;
    }
}
