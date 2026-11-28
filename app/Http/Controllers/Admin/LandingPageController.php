<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LandingPage;
use App\Models\Tour;
use App\Models\User;
use App\Services\ImageUploadService;
use App\Support\LandingPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Campaign landing pages (CRM §20): build without a developer, preview, publish, clone, archive. */
class LandingPageController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:list-landing-pages')->only(['index', 'preview']);
        $this->middleware('permission:edit-landing-pages')->only(['store', 'edit', 'update', 'copy']);
        $this->middleware('permission:publish-landing-pages')->only('status');
    }

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(LandingPage::STATUSES))]])['status'] ?? null;

        return view('admin.landing.index', [
            'pages' => LandingPage::with(['tour.translations', 'assignee:id,name'])->withCount('leads')
                ->when($status, fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->where('status', '!=', 'archived'))
                ->latest('updated_at')->paginate(30)->withQueryString(),
            'status' => $status,
            'tours' => Tour::with('translations')->where('status', 'published')->get()->sortBy('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::in(array_keys(LandingPage::KINDS))],
            'tour_id' => ['nullable', 'required_if:kind,single', 'integer', 'exists:tours,id'],
        ], ['tour_id.required_if' => 'Choose the tour this page sells.']);
        $tour = isset($data['tour_id']) ? Tour::find($data['tour_id']) : null;
        $page = LandingPage::create([
            'name' => $data['name'], 'kind' => $data['kind'], 'status' => 'draft',
            'slug' => LandingPages::slug($data['name']), 'tour_id' => $data['kind'] === 'single' ? $tour?->id : null,
            'headline' => $tour?->name ?? $data['name'], 'sections' => LandingPages::defaults($data['kind']),
            'campaign_name' => $data['name'], 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
        ]);

        return redirect()->route('landing-pages.edit', $page)->with('message', 'Page created as a draft. Fill it in, preview, then publish.');
    }

    public function edit(LandingPage $page): View
    {
        return view('admin.landing.form', [
            'page' => $page,
            'tours' => Tour::with(['translations', 'departures' => fn ($q) => $q->where('departs_at', '>', \App\Support\TripTime::now())->orderBy('departs_at')])->where('status', 'published')->get()->sortBy('name'),
            'staff' => User::whereHas('roles', fn ($q) => $q->whereIn('name', ['superadmin', 'admin', 'Sales Manager']))->orderBy('name')->get(['id', 'name']),
            'types' => LandingPages::SECTIONS,
        ]);
    }

    public function update(Request $request, LandingPage $page): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('landing_pages', 'slug')->ignore($page->id)],
            'tour_id' => ['nullable', 'integer', 'exists:tours,id'],
            'tour_ids' => ['nullable', 'array', 'max:6'], 'tour_ids.*' => ['integer', 'exists:tours,id'],
            'tour_departure_id' => ['nullable', 'integer', 'exists:tour_departures,id'],
            'headline' => ['nullable', 'string', 'max:200'], 'subtitle' => ['nullable', 'string', 'max:300'],
            'hero_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic', 'max:20480'], 'hero_image_path' => ['nullable', 'string', 'max:500'],
            'hero_image_mobile' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic', 'max:20480'], 'hero_image_mobile_path' => ['nullable', 'string', 'max:500'],
            'promo_price' => ['nullable', 'numeric', 'min:0', 'max:100000'], 'promo_label' => ['nullable', 'string', 'max:120'],
            'sections' => ['nullable', 'string', 'max:200000'],
            'campaign_name' => ['nullable', 'string', 'max:150'], 'utm_source' => ['nullable', 'string', 'max:100'], 'utm_medium' => ['nullable', 'string', 'max:100'], 'utm_campaign' => ['nullable', 'string', 'max:150'],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'conversion_send_to' => ['nullable', 'string', 'max:120', 'regex:/^AW-\d+\/[\w-]+$/'],
            'seo_title' => ['nullable', 'string', 'max:200'], 'seo_description' => ['nullable', 'string', 'max:300'], 'noindex' => ['nullable', 'boolean'],
        ], ['slug.regex' => 'Use lower-case letters, numbers and dashes, e.g. christmas-markets.', 'conversion_send_to.regex' => 'Google Ads conversion looks like AW-123456789/AbCdEfGh.']);
        $images = app(ImageUploadService::class);
        foreach (['hero_image', 'hero_image_mobile'] as $field) {
            $data[$field] = $request->hasFile($field) ? $images->upload($request->file($field)) : (filled($data[$field.'_path'] ?? null) ? $data[$field.'_path'] : null);
            unset($data[$field.'_path']);
        }
        $data['sections'] = LandingPages::clean(json_decode($data['sections'] ?? '[]', true) ?: []);
        $data['noindex'] = $request->boolean('noindex');
        $data['tour_ids'] = $page->kind === 'multi' ? array_values(array_map('intval', $data['tour_ids'] ?? [])) : null;
        $page->update($data + ['updated_by' => $request->user()->id]);

        return back()->with('message', $page->status === 'published' ? 'Saved — the live page is updated.' : 'Draft saved.');
    }

    /** Publish, unpublish (back to draft) or archive. */
    public function status(Request $request, LandingPage $page): RedirectResponse
    {
        $to = $request->validate(['to' => ['required', Rule::in(array_keys(LandingPage::STATUSES))]])['to'];
        if ($to === 'published' && $page->kind !== 'promo' && LandingPages::tours($page)->isEmpty()) {
            return back()->with('warning', 'Choose a published tour before publishing.');
        }
        $page->update(['status' => $to, 'published_at' => $to === 'published' ? ($page->published_at ?? now()) : $page->published_at, 'updated_by' => $request->user()->id]);

        return back()->with('message', ['published' => 'Published at '.$page->url(), 'draft' => 'Unpublished — the page now shows “not found”.', 'archived' => 'Archived.'][$to]);
    }

    public function copy(Request $request, LandingPage $page): RedirectResponse
    {
        $new = LandingPages::copy($page, $request->user());

        return redirect()->route('landing-pages.edit', $new)->with('message', 'Copy made as a draft.');
    }

    /** Staff preview of any page, drafts included (never indexed). */
    public function preview(LandingPage $page): Response
    {
        return response()->view('front.pages.landing', array_merge(app(\App\Http\Controllers\FrontPageController::class)->globals(), LandingPages::view($page), ['frontendData' => [], 'page' => $page, 'preview' => true]))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
