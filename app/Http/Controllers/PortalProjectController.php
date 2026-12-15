<?php

namespace App\Http\Controllers;

use App\Models\BarangayProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PortalProjectController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $page = $request->integer('page', 1);
        $overview = route('portal.index', $page > 1 ? ['projects_page' => $page] : []);

        return redirect()->to($overview.'#barangay-projects');
    }

    public function show(string $project): View
    {
        $project = BarangayProject::published()->withPublicBudget()->findOrFail($project);

        return view('portal.projects.show', compact('project'));
    }
}
