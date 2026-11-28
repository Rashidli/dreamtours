<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\Segment;
use App\Support\Campaigns;
use App\Support\Segments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Email campaigns to segments (CRM §19): write, preview, test, send or schedule, follow the results. */
class CampaignController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:list-campaigns')->only(['index', 'show']);
        $this->middleware('permission:edit-campaigns')->only(['create', 'store', 'update', 'preview', 'test']);
        $this->middleware('permission:send-campaigns')->only(['send', 'cancel']);
    }

    public function index(): View
    {
        $campaigns = Campaign::with(['segment:id,name', 'sender:id,name'])->latest('id')->paginate(30);

        return view('admin.campaigns.index', ['campaigns' => $campaigns, 'stats' => $campaigns->getCollection()->mapWithKeys(fn ($c) => [$c->id => $c->started_at ? Campaigns::stats($c) : null])]);
    }

    public function create(): View
    {
        return $this->form(new Campaign(['channel' => 'email', 'body' => "Hello {First Name},\n\n\n\nOur next trips:\n{Upcoming Tours}\n\nSee you on the road,\nDreamTour\n{DreamTour Phone}"]));
    }

    public function store(Request $request): RedirectResponse
    {
        $campaign = Campaign::create($this->validated($request) + ['status' => 'draft', 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);

        return redirect()->route('campaigns.show', $campaign)->with('message', 'Draft saved.');
    }

    public function show(Campaign $campaign): View
    {
        return $campaign->editable() && auth()->user()->can('edit-campaigns') ? $this->form($campaign) : view('admin.campaigns.report', [
            'campaign' => $campaign->load(['segment', 'sender']),
            'stats' => Campaigns::stats($campaign),
            'failures' => Message::where('source', 'campaign:'.$campaign->id)->whereIn('status', ['failed', 'cancelled'])->latest('id')->limit(50)->get(),
        ]);
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        abort_unless($campaign->editable(), 403, 'This campaign has already gone out.');
        $campaign->update($this->validated($request) + ['updated_by' => $request->user()->id, 'status' => 'draft', 'scheduled_at' => null]);

        return back()->with('message', $campaign->wasChanged('status') ? 'Saved as a draft — the schedule was removed; schedule it again when ready.' : 'Draft saved.');
    }

    /** Live preview for the editor: audience and the email as one person gets it. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['segment_id' => ['nullable', 'integer'], 'subject' => ['nullable', 'string', 'max:200'], 'body' => ['nullable', 'string', 'max:20000']]);
        $segment = isset($data['segment_id']) ? Segment::find($data['segment_id']) : null;
        $probe = new Campaign(['subject' => $data['subject'] ?? '', 'body' => $data['body'] ?? '']);
        $sample = $segment ? Segments::eligibleQuery($segment->rules ?? [], $segment->match)->first() : null;
        [$subject, $body] = Campaigns::render($probe, $sample);

        return response()->json([
            'audience' => $segment ? Segments::audience($segment->rules ?? [], $segment->match, 'email') : null,
            'to' => $sample ? trim($sample->first_name.' '.$sample->last_name) : null,
            'subject' => $subject, 'body' => $body,
            'unknown' => Campaigns::unknownVariables(($data['subject'] ?? '').' '.($data['body'] ?? '')),
        ]);
    }

    public function test(Request $request, Campaign $campaign): RedirectResponse
    {
        $to = $request->validate(['to' => ['required', 'email']])['to'];
        if ($problem = Campaigns::problem($campaign)) {
            return back()->with('warning', $problem);
        }
        Campaigns::sendTest($campaign, $request->user(), $to);

        return back()->with('message', 'Test sent to '.$to.' (it is not counted in the results).');
    }

    /** Send now, or schedule for later. */
    public function send(Request $request, Campaign $campaign): RedirectResponse
    {
        abort_unless($campaign->editable(), 403, 'This campaign has already gone out.');
        if ($problem = Campaigns::problem($campaign)) {
            return back()->with('warning', $problem);
        }
        $data = $request->validate(['when' => ['required', 'in:now,later'], 'scheduled_at' => ['nullable', 'required_if:when,later', 'date_format:Y-m-d\TH:i']]);
        if ($data['when'] === 'later') {
            $at = Carbon::parse($data['scheduled_at'], ActivityLogController::DISPLAY_TIMEZONE)->utc();
            if ($at->isPast()) {
                return back()->withErrors(['scheduled_at' => 'Choose a time in the future.']);
            }
            $campaign->forceFill(['status' => 'scheduled', 'scheduled_at' => $at, 'sent_by' => $request->user()->id])->save();

            return back()->with('message', 'Scheduled for '.$at->timezone(ActivityLogController::DISPLAY_TIMEZONE)->format('M j, g:i A').'. It needs the server scheduler to run.');
        }
        $n = Campaigns::start($campaign, $request->user());

        return redirect()->route('campaigns.show', $campaign)->with('message', $n.' '.str('email')->plural($n).' queued — about '.max(1, (int) ceil($n / Campaigns::rate())).' min to go out.');
    }

    public function cancel(Request $request, Campaign $campaign): RedirectResponse
    {
        abort_unless(in_array($campaign->status, ['scheduled', 'sending'], true), 422);
        $n = Campaigns::cancel($campaign, $request->user());

        return back()->with('message', 'Campaign stopped. '.$n.' '.str('email')->plural($n).' will not go out.');
    }

    private function form(Campaign $campaign): View
    {
        return view('admin.campaigns.form', ['campaign' => $campaign, 'segments' => Segment::orderBy('name')->get(), 'variables' => Campaigns::VARIABLES]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'segment_id' => ['nullable', 'integer', 'exists:segments,id'],
            'subject' => ['nullable', 'string', 'max:200'], 'body' => ['nullable', 'string', 'max:20000'],
        ]);
        if ($unknown = Campaigns::unknownVariables(($data['subject'] ?? '').' '.($data['body'] ?? ''))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['body' => 'Unknown detail: {'.implode('}, {', $unknown).'}. Pick one from the list.']);
        }

        return $data;
    }
}
