<?php

namespace App\Http\Controllers;

use App\LocalNews;
use Illuminate\View\View;

class PortalNewsController extends Controller
{
    public function index(LocalNews $news): View
    {
        return view('portal._news', ['news' => $news->latest()]);
    }
}
