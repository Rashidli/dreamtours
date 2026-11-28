<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MarketingConsent;
use App\Models\Segment;
use App\Support\Consent;
use App\Support\Segments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Saved audiences (CRM §19): build rules, see the audience and who of them may get a campaign. */
class SegmentController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:list-segments')->only(['index', 'preview']);
        $this->middleware('permission:edit-segments')->only(['create', 'store', 'edit', 'update']);
    }

    public function index(): View
    {
        $segments = Segment::with('updatedBy:id,name')->orderBy('name')->get()
            ->map(fn ($s) => ['segment' => $s, 'description' => Segments::describe($s), 'audience' => Segments::audience($s->rules ?? [], $s->match)]);

        return view('admin.segments.index', ['segments' => $segments]);
    }

    public function create(): View
    {
        return $this->form(new Segment(['match' => 'all', 'rules' => [['field' => 'tours_count', 'op' => 'gte', 'value' => '1']]]));
    }

    public function store(Request $request): RedirectResponse
    {
        $segment = Segment::create($this->validated($request) + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);

        return redirect()->route('segments.edit', $segment)->with('message', '“'.$segment->name.'” saved.');
    }

    public function edit(Segment $segment): View
    {
        return $this->form($segment);
    }

    public function update(Request $request, Segment $segment): RedirectResponse
    {
        $segment->update($this->validated($request) + ['updated_by' => $request->user()->id]);

        return back()->with('message', 'Segment saved.');
    }

    /** Live count and the first people, for the builder (nothing is saved). */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['match' => ['required', Rule::in(['all', 'any'])], 'rules' => ['nullable', 'array', 'max:20'], 'channel' => ['nullable', Rule::in(array_keys(MarketingConsent::CHANNELS))]]);
        $rules = Segments::clean($data['rules'] ?? []);
        $channel = $data['channel'] ?? 'email';
        $people = Segments::query($rules, $data['match'])->orderBy('last_name')->orderBy('first_name')->limit(25)->get();

        return response()->json(Segments::audience($rules, $data['match'], $channel) + [
            'people' => $people->map(fn ($c) => ['name' => trim($c->first_name.' '.$c->last_name), 'email' => $c->email, 'city' => $c->city, 'url' => route('customers.show', $c), 'blocked' => Consent::blocked($c, $channel)])->all(),
        ]);
    }

    private function form(Segment $segment): View
    {
        return view('admin.segments.form', ['segment' => $segment, 'fields' => Segments::FIELDS, 'options' => Segments::options()]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:255'],
            'match' => ['required', Rule::in(['all', 'any'])], 'rules' => ['nullable', 'array', 'max:20'],
        ]);
        $data['rules'] = Segments::clean($data['rules'] ?? []);

        return $data;
    }
}
