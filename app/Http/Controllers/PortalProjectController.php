<?php

namespace App\Http\Controllers;

use App\Models\BarangayProject;
use Illuminate\View\View;

class PortalProjectController extends Controller
{
    public function index(): View
    {
        $projects = BarangayProject::published()->withPublicBudget()->latest('published_at')->orderByDesc('id')->paginate(12);

        return view('portal.projects.index', compact('projects'));
    }

    public function show(string $project): View
    {
        $project = BarangayProject::published()->withPublicBudget()->findOrFail($project);

        return view('portal.projects.show', compact('project'));
    }
}
