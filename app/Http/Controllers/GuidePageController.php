<?php

namespace App\Http\Controllers;

use App\Models\Guide;
use Illuminate\View\View;

/** A published guest guide on the website: /guides/{slug}. */
class GuidePageController extends Controller
{
    public function show(string $slug): View
    {
        $guide = Guide::with(['files', 'destination.translations'])->where('slug', $slug)->where('audience', 'guests')->where('is_published', true)->firstOrFail();

        return view('front.pages.guide', array_merge(app(FrontPageController::class)->globals(), ['frontendData' => [], 'guide' => $guide]));
    }
}
