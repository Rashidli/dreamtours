<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use App\Models\Guide;
use App\Models\GuideFile;
use App\Models\Tour;
use App\Support\Guides;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Destination guide library (CRM Phase 2): guides for staff and guests, linked to destinations and tours. */
class GuideController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:list-guides')->only('index');
        $this->middleware('permission:create-guides')->only(['create', 'store']);
        $this->middleware('permission:edit-guides')->only(['edit', 'update', 'deleteFile']);
        $this->middleware('permission:delete-guides')->only('destroy');
    }

    public function index(Request $request): View
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'audience' => ['nullable', Rule::in(array_keys(Guide::AUDIENCES))], 'destination' => ['nullable', 'integer']]);

        return view('admin.guides.index', [
            'guides' => Guide::with(['destination.translations', 'updatedBy:id,name'])->withCount(['files', 'tours'])
                ->when($f['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', "%$t%")->orWhere('summary', 'like', "%$t%")))
                ->when($f['audience'] ?? null, fn ($q, $a) => $q->where('audience', $a))
                ->when($f['destination'] ?? null, fn ($q, $d) => $q->where('destination_id', $d))
                ->orderBy('title')->paginate(30)->withQueryString(),
            'f' => $f,
            'destinations' => Destination::with('translations')->get()->sortBy('name'),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Guide(['audience' => 'staff']));
    }

    public function store(Request $request): RedirectResponse
    {
        $guide = new Guide;
        $this->save($request, $guide);

        return redirect()->route('guides.edit', $guide)->with('message', '“'.$guide->title.'” created.');
    }

    public function edit(Guide $guide): View
    {
        return $this->form($guide->load(['files', 'tours']));
    }

    public function update(Request $request, Guide $guide): RedirectResponse
    {
        $this->save($request, $guide);

        return redirect()->route('guides.edit', $guide)->with('message', 'Guide saved.');
    }

    public function destroy(Guide $guide): RedirectResponse
    {
        $guide->delete(); // soft delete: the files stay, and it can be restored from the database if needed

        return redirect()->route('guides.index')->with('message', '“'.$guide->title.'” removed.');
    }

    public function deleteFile(Guide $guide, GuideFile $file): RedirectResponse
    {
        abort_unless($file->guide_id === $guide->id, 404);
        Storage::disk('local')->delete($file->path);
        $file->delete();

        return back()->with('message', $file->original_name.' removed.');
    }

    /** Files are private: the website for published guest guides, staff who may see the guide otherwise. */
    public function file(Request $request, GuideFile $file): StreamedResponse
    {
        abort_unless($file->guide && Guides::canSee($request->user(), $file->guide), 403);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->response($file->path, $file->original_name, ['Cache-Control' => 'private, max-age=3600']);
    }

    private function form(Guide $guide): View
    {
        return view('admin.guides.form', [
            'guide' => $guide,
            'destinations' => Destination::with('translations')->get()->sortBy('name'),
            'tours' => Tour::with('translations')->get()->sortBy('name'),
        ]);
    }

    private function save(Request $request, Guide $guide): void
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'audience' => ['required', Rule::in(array_keys(Guide::AUDIENCES))],
            'destination_id' => ['nullable', 'integer', 'exists:destinations,id'],
            'tour_ids' => ['nullable', 'array'], 'tour_ids.*' => ['integer', 'exists:tours,id'],
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:200000'],
            'is_published' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,heic,doc,docx,xls,xlsx', 'max:20480'],
        ]);
        $guide->fill([
            'title' => $data['title'],
            'slug' => $guide->slug ?: Guides::slug($data['title']),
            'audience' => $data['audience'],
            'destination_id' => $data['destination_id'] ?? null,
            'summary' => $data['summary'] ?? null,
            'body' => Guides::clean($data['body'] ?? null),
            'is_published' => $data['audience'] === 'guests' && $request->boolean('is_published'),
            'updated_by' => $request->user()->id,
        ])->save();
        $guide->tours()->sync($data['tour_ids'] ?? []);
        foreach ($request->file('files', []) as $upload) {
            $guide->files()->create(['path' => $upload->store('guides', 'local'), 'original_name' => mb_substr($upload->getClientOriginalName(), 0, 250), 'mime' => $upload->getMimeType(), 'size' => $upload->getSize()]);
        }
    }
}
