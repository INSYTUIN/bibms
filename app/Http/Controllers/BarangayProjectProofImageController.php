<?php

namespace App\Http\Controllers;

use App\Models\BarangayProject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BarangayProjectProofImageController extends Controller
{
    public function show(Request $request, BarangayProject $project): StreamedResponse
    {
        if ($request->user()->role === 'resident') {
            Gate::authorize('access-portal');
            abort_unless(BarangayProject::query()->published()->whereKey($project->id)->exists(), 404);
        } else {
            Gate::authorize('access-finance');
        }

        $path = $project->proof_image_path;
        abort_unless(is_string($path) && $path !== '' && is_string($project->proof_image_mime_type), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => $project->proof_image_mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
