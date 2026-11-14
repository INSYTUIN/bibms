<?php

namespace App\Http\Controllers;

use App\NewsThumbnail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NewsThumbnailController extends Controller
{
    public function index(Request $request, NewsThumbnail $thumbnails): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:240']]);

        return redirect()->away($thumbnails->url($data['title']) ?? asset('news-placeholder.svg'));
    }
}
