<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\RegistrationLink;
use App\Models\Setting;
use App\Models\TourDeparture;
use App\Support\RegistrationLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Staff side of private registration links (CRM §18): create, copy, revoke, regenerate, and the time limits. */
class RegistrationLinkController extends Controller
{
    public const STATES = ['active' => ['Active', 'success'], 'opened' => ['Opened', 'info'], 'used' => ['Used', 'secondary'], 'expired' => ['Expired', 'warning'], 'revoked' => ['Revoked', 'secondary']];

    public function __construct()
    {
        $this->middleware('permission:manage-registration-links');
    }

    public function index(Request $request): View
    {
        $f = $request->validate(['departure' => ['nullable', 'integer'], 'show' => ['nullable', Rule::in(['live', 'all'])]]);
        $departure = isset($f['departure']) ? TourDeparture::with('tour.translations')->find($f['departure']) : null;
        $live = ($f['show'] ?? 'live') === 'live';
        $links = RegistrationLink::with(['departure.tour.translations', 'creator:id,name', 'booking:id,reference', 'customer:id,first_name,last_name,email'])
            ->when($departure, fn ($q) => $q->where('tour_departure_id', $departure->id))
            ->when($live, fn ($q) => $q->whereNull('revoked_at')->whereNull('used_at')->where('created_at', '>=', now()->subDay()))
            ->latest('id')->paginate(30)->withQueryString();

        return view('admin.registration-links.index', [
            'links' => $links,
            'departure' => $departure,
            'live' => $live,
            'departures' => TourDeparture::with('tour.translations')->where('departs_at', '>=', \App\Support\TripTime::now())->orderBy('departs_at')->limit(200)->get(),
            'minutes' => RegistrationLinks::minutes(),
            'grace' => RegistrationLinks::graceMinutes(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tour_departure_id' => ['required', 'integer', 'exists:tour_departures,id'],
            'source' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'single_use' => ['nullable', 'boolean'],
        ]);
        $departure = TourDeparture::with('tour')->findOrFail($data['tour_departure_id']);
        abort_unless($departure->tour && $departure->is_bookable, 422, 'This date is not open for booking.');
        $customer = filled($data['customer_email'] ?? null) ? Customer::where('email', $data['customer_email'])->first() : null;
        if (filled($data['customer_email'] ?? null) && !$customer) {
            return back()->withInput()->withErrors(['customer_email' => 'No customer with this email yet — leave it empty and the guest fills in their own details.']);
        }
        [$link, $url] = RegistrationLinks::create($departure, $request->user(), [
            'source' => $data['source'] ?? null,
            'note' => $data['note'] ?? null,
            'customer_id' => $customer?->id,
            'single_use' => $request->boolean('single_use', true),
        ]);

        return redirect()->route('registration-links.index', ['departure' => $departure->id])->with('new_link', ['url' => $url, 'expires' => $link->expires_at->toIso8601String()]);
    }

    public function revoke(Request $request, RegistrationLink $link): RedirectResponse
    {
        RegistrationLinks::revoke($link, $request->user());

        return back()->with('message', 'The link was revoked. Anyone who opens it now sees that it has expired.');
    }

    public function regenerate(Request $request, RegistrationLink $link): RedirectResponse
    {
        abort_unless($link->departure?->is_bookable, 422, 'This date is not open for booking any more.');
        [$new, $url] = RegistrationLinks::regenerate($link, $request->user());

        return redirect()->route('registration-links.index', ['departure' => $new->tour_departure_id])->with('new_link', ['url' => $url, 'expires' => $new->expires_at->toIso8601String()]);
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('edit-settings'), 403);
        $data = $request->validate(['minutes' => ['required', 'integer', 'min:1', 'max:1440'], 'grace' => ['required', 'integer', 'min:1', 'max:1440']]);
        Setting::set('registration_link_minutes', (string) $data['minutes']); // also clears the settings cache
        Setting::set('registration_link_grace_minutes', (string) $data['grace']);

        return back()->with('message', "New links last {$data['minutes']} minutes; guests then have {$data['grace']} minutes to finish.");
    }
}
