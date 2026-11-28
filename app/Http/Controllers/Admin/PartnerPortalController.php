<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Lead;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\RegistrationLink;
use App\Models\TourDeparture;
use App\Support\Commissions;
use App\Support\RegistrationLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A referral partner's own page (CRM §17): only their customers, leads, bookings, commissions and payouts —
 * every query is filtered by the signed-in user's partner, so another partner's data cannot be opened by URL.
 */
class PartnerPortalController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view-partner-portal');
    }

    private function partner(Request $request): Partner
    {
        $partner = $request->user()->partner;
        abort_unless($partner && $partner->status !== 'inactive', 403, 'This partner account is not active.');

        return $partner;
    }

    public function index(Request $request): View
    {
        $partner = $this->partner($request);
        $bookings = Booking::with(['tour.translations', 'departure'])->where('partner_id', $partner->id)->latest('id')->get();
        $live = $bookings->where('status', '!=', 'cancelled');

        return view('admin.partner-portal.index', [
            'partner' => $partner,
            'totals' => Commissions::totals($partner),
            'bookings' => $bookings->take(50),
            'byTour' => $live->groupBy(fn ($b) => $b->tour?->name ?? 'Other')->map(fn ($rows) => [
                'bookings' => $rows->count(),
                'passengers' => $rows->sum('participant_count'),
                'paid_passengers' => $rows->filter(fn ($b) => in_array($b->payment_status, ['paid', 'complimentary'], true))->sum('participant_count'),
            ])->sortByDesc('bookings'),
            'leads' => Lead::where('partner_id', $partner->id)->with('stage')->latest('id')->take(20)->get(),
            'commissions' => PartnerCommission::with(['booking:id,reference,tour_id,tour_departure_id', 'booking.tour.translations', 'booking.departure'])->where('partner_id', $partner->id)->latest('id')->take(100)->get(),
            'payouts' => $partner->payouts()->get(),
            'departures' => TourDeparture::with('tour.translations')->where('departs_at', '>=', \App\Support\TripTime::now())->orderBy('departs_at')->limit(150)->get()->filter(fn ($d) => $d->tour && $d->is_bookable),
            'links' => RegistrationLink::with('departure.tour.translations')->where('partner_id', $partner->id)->where('created_at', '>=', now()->subDay())->latest('id')->take(10)->get(),
        ]);
    }

    /** The partner makes a registration link for one date; bookings through it are theirs. */
    public function link(Request $request): RedirectResponse
    {
        $partner = $this->partner($request);
        abort_if($partner->status !== 'active', 403, 'Your partner account is paused.');
        $data = $request->validate(['tour_departure_id' => ['required', 'integer', 'exists:tour_departures,id'], 'note' => ['nullable', 'string', 'max:255']]);
        $departure = TourDeparture::with('tour')->findOrFail($data['tour_departure_id']);
        abort_unless($departure->tour && $departure->is_bookable, 422, 'This date is not open for booking.');
        [$link, $url] = RegistrationLinks::create($departure, $request->user(), ['partner_id' => $partner->id, 'source' => 'Partner: '.$partner->code, 'note' => $data['note'] ?? null]);

        return back()->with('new_link', ['url' => $url, 'expires' => $link->expires_at->toIso8601String()]);
    }
}
