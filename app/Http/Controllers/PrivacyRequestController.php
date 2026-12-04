<?php

namespace App\Http\Controllers;

use App\Models\PrivacyRequest;
use App\Support\Alerts;
use App\Support\Messages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Public form: ask for a copy, a correction or deletion of your personal data (CRM §24). */
class PrivacyRequestController extends Controller
{
    public function show(): View
    {
        return view('front.pages.privacy-request', array_merge(app(FrontPageController::class)->globals(), ['frontendData' => [], 'sent' => session('privacy_request_sent')]));
    }

    public function store(Request $request): RedirectResponse
    {
        if (filled($request->input('website'))) { // honeypot: bots fill every field
            return redirect()->route('front.privacy-request')->with('privacy_request_sent', 'PR-000000');
        }
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(PrivacyRequest::TYPES))],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'details' => ['nullable', 'string', 'max:3000', 'required_if:type,correction'],
        ], ['details.required_if' => 'Tell us what should be corrected.']);
        $pr = PrivacyRequest::create($data + ['source' => 'website']);
        Alerts::raise('privacy_request', 'privacy:'.$pr->id, PrivacyRequest::TYPES[$pr->type].' — '.$pr->name, 'Answer by '.$pr->due_on->format('M j, Y').'.', route('privacy-requests.index'), $pr);
        $site = (string) setting('site_name', 'DreamTour');
        Messages::queueTo($pr->email, $pr->name, "We received your privacy request {$pr->reference}",
            "Hello {$pr->name},\n\nThank you — we received your privacy request.\n\nRequest: ".PrivacyRequest::TYPES[$pr->type]."\nReference: {$pr->reference}\n\nTo protect your information we will first confirm it is really you — we may call or email you. We answer within 30 days.\n\nIf you did not send this request, reply to this email.\n\n{$site}",
            'privacy_request', dedupeKey: 'privacy-ack:'.$pr->id);

        return redirect()->route('front.privacy-request')->with('privacy_request_sent', $pr->reference);
    }
}
