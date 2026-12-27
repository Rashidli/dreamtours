<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\MarketingConsent;
use App\Models\MarketingSuppression;
use App\Support\Activity;
use App\Support\Consent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Consent per channel on a customer, and the do-not-contact list (CRM §19, §24). */
class MarketingConsentController extends Controller
{
    /** Staff record a consent the customer gave (or withdrew) — with where it came from. */
    public function update(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($request->user()->can('edit-customers'), 403);
        $data = $request->validate([
            'channel' => ['required', Rule::in(array_keys(MarketingConsent::CHANNELS))],
            'granted' => ['required', 'boolean'],
            'how' => ['required', 'string', 'max:150'],
        ], ['how.required' => 'Say how the customer gave or withdrew consent (e.g. "asked by phone on Dec 3").']);
        $changed = $data['granted']
            ? Consent::set($customer, $data['channel'], true, 'Recorded by '.$request->user()->name.': '.$data['how'], $request->user(), $request->ip())
            : Consent::stop($customer, $data['channel'], 'Withdrawn by '.$request->user()->name.': '.$data['how'], $request->user(), $request->ip());

        return back()->with($changed ? 'message' : 'info', $changed ? MarketingConsent::CHANNELS[$data['channel']].' marketing '.($data['granted'] ? 'allowed' : 'stopped').'.' : 'Nothing changed.');
    }

    public function suppressions(Request $request): View
    {
        abort_unless($request->user()->can('manage-suppressions'), 403);
        $q = trim((string) $request->query('q'));

        return view('admin.marketing.suppressions', [
            'rows' => MarketingSuppression::with('creator:id,name')->when($q, fn ($w) => $w->where('value', 'like', '%'.mb_strtolower($q).'%'))->latest('id')->paginate(50)->withQueryString(),
            'q' => $q,
        ]);
    }

    public function suppress(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('manage-suppressions'), 403);
        $data = $request->validate(['values' => ['required', 'string', 'max:20000'], 'reason' => ['nullable', 'string', 'max:255']]);
        $n = 0;
        foreach (preg_split('/[\s,;]+/', $data['values']) as $raw) {
            [$kind, $value] = Consent::normalize($raw);
            if (($kind === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL)) || ($kind === 'phone' && strlen($value) >= 7)) {
                $row = MarketingSuppression::firstOrCreate(['value' => $value], ['kind' => $kind, 'reason' => $data['reason'] ?? null, 'created_by' => $request->user()->id]);
                $n += (int) $row->wasRecentlyCreated;
            }
        }
        Activity::record('suppression_added', null, ['count' => $n, 'reason' => $data['reason'] ?? null]);

        return back()->with('message', $n.' '.str('address')->plural($n).' added to do-not-contact.');
    }

    public function unsuppress(Request $request, MarketingSuppression $suppression): RedirectResponse
    {
        abort_unless($request->user()->can('manage-suppressions'), 403);
        Activity::record('suppression_removed', null, ['value' => $suppression->value]);
        $suppression->delete();

        return back()->with('message', $suppression->value.' removed from do-not-contact. Marketing still needs their opt-in.');
    }
}
