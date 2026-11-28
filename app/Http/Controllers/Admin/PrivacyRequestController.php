<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\PrivacyRequest;
use App\Support\Activity;
use App\Support\Privacy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin workflow for personal-data requests (CRM §24): check identity, answer, record the outcome. */
class PrivacyRequestController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:manage-privacy-requests');
    }

    public function index(Request $request): View
    {
        $show = in_array($request->query('show'), ['open', 'closed', 'all'], true) ? $request->query('show') : 'open';
        $requests = PrivacyRequest::with(['customer', 'verifier:id,name', 'closer:id,name'])
            ->when($show === 'open', fn ($q) => $q->whereIn('status', ['new', 'verified']))
            ->when($show === 'closed', fn ($q) => $q->whereIn('status', ['completed', 'rejected']))
            ->orderByRaw("status in ('new','verified') desc")->orderBy('due_on')->latest('id')->paginate(30)->withQueryString();

        return view('admin.privacy-requests.index', [
            'requests' => $requests,
            'show' => $show,
            'open' => PrivacyRequest::whereIn('status', ['new', 'verified'])->count(),
            'overdue' => PrivacyRequest::whereIn('status', ['new', 'verified'])->where('due_on', '<', now(\App\Support\TripTime::tz())->toDateString())->count(),
            'matches' => $requests->getCollection()->filter(fn ($r) => $r->is_open && !$r->customer_id)->mapWithKeys(fn ($r) => [$r->id => Privacy::matches($r)]),
            'blockers' => $requests->getCollection()->filter(fn ($r) => $r->is_open && $r->type === 'deletion' && $r->customer && !$r->customer->anonymized_at)->mapWithKeys(fn ($r) => [$r->id => Privacy::blockers($r->customer)]),
        ]);
    }

    /** Staff log a request that came by phone, email or in person. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(PrivacyRequest::TYPES))],
            'name' => ['required', 'string', 'max:150'], 'email' => ['nullable', 'email', 'max:255', 'required_without:phone'], 'phone' => ['nullable', 'string', 'max:50'],
            'details' => ['nullable', 'string', 'max:3000'], 'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ]);
        $pr = PrivacyRequest::create($data + ['source' => 'staff', 'created_by' => $request->user()->id]);
        Activity::record('privacy_request_logged', $pr, ['type' => $pr->type], label: $pr->reference);

        return redirect()->route('privacy-requests.index')->with('message', "Request {$pr->reference} logged — answer by {$pr->due_on->format('M j, Y')}.");
    }

    public function link(Request $request, PrivacyRequest $privacyRequest): RedirectResponse
    {
        abort_unless($privacyRequest->is_open, 422);
        $id = $request->validate(['customer_id' => ['required', 'integer', 'exists:customers,id']])['customer_id'];
        $privacyRequest->forceFill(['customer_id' => $id])->save();

        return back()->with('message', 'Customer linked to '.$privacyRequest->reference.'.');
    }

    /** Identity must be confirmed before any data is handed out, changed or erased. */
    public function verify(Request $request, PrivacyRequest $privacyRequest): RedirectResponse
    {
        abort_unless($privacyRequest->status === 'new', 422);
        $note = $request->validate(['verification_note' => ['required', 'string', 'max:255']], ['verification_note.required' => 'Say how you checked who they are (e.g. "called the phone on file, confirmed booking reference").'])['verification_note'];
        $privacyRequest->forceFill(['status' => 'verified', 'verification_note' => $note, 'verified_at' => now(), 'verified_by' => $request->user()->id])->save();
        Activity::record('privacy_request_verified', $privacyRequest, ['note' => $note], label: $privacyRequest->reference);

        return back()->with('message', 'Identity checked for '.$privacyRequest->reference.'.');
    }

    /** Access request: a JSON copy of everything held about the linked customer. */
    public function export(Request $request, PrivacyRequest $privacyRequest): Response
    {
        abort_unless($privacyRequest->status === 'verified' && $privacyRequest->customer, 422, 'Check the person’s identity and link the customer first.');
        Activity::record('privacy_data_exported', $privacyRequest, ['customer' => $privacyRequest->customer_id], label: $privacyRequest->reference);

        return response(json_encode(Privacy::export($privacyRequest->customer), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$privacyRequest->reference.'-data.json"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Deletion request: anonymise the customer (financial records stay), then close the request. */
    public function erase(Request $request, PrivacyRequest $privacyRequest): RedirectResponse
    {
        abort_unless($privacyRequest->status === 'verified' && $privacyRequest->type === 'deletion' && $privacyRequest->customer, 422);
        $request->validate(['confirm' => ['required', 'in:DELETE']], ['confirm.in' => 'Type DELETE to confirm.', 'confirm.required' => 'Type DELETE to confirm.']);
        if ($blockers = Privacy::blockers($privacyRequest->customer)) {
            return back()->withErrors(['confirm' => implode(' ', $blockers)]);
        }
        $done = Privacy::anonymize($privacyRequest->customer, $request->user(), $privacyRequest);
        $outcome = "Personal details erased: {$done['bookings']} bookings, {$done['passengers']} passengers, {$done['enquiries']} enquiries, {$done['messages']} messages. Amounts and receipts kept for tax records.";
        $this->finish($privacyRequest, 'completed', $outcome, $request);

        return back()->with('message', $outcome);
    }

    public function close(Request $request, PrivacyRequest $privacyRequest): RedirectResponse
    {
        abort_unless($privacyRequest->is_open, 422);
        $data = $request->validate(['status' => ['required', Rule::in(['completed', 'rejected'])], 'outcome' => ['required', 'string', 'max:2000']], ['outcome.required' => 'Write what was done (or why it was declined) — this is the record.']);
        abort_if($data['status'] === 'completed' && $privacyRequest->status !== 'verified', 422, 'Check the person’s identity first.');
        $this->finish($privacyRequest, $data['status'], $data['outcome'], $request);

        return back()->with('message', $privacyRequest->reference.' closed.');
    }

    private function finish(PrivacyRequest $pr, string $status, string $outcome, Request $request): void
    {
        $pr->forceFill(['status' => $status, 'outcome' => $outcome, 'closed_at' => now(), 'closed_by' => $request->user()->id])->save();
        Activity::record('privacy_request_'.$status, $pr, ['type' => $pr->type], label: $pr->reference);
    }
}
