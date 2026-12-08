<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\SeatHold;
use App\Models\TourDeparture;
use App\Support\SeatHolds;
use App\Support\TripTime;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin › Seat holds (sprint note 25). */
class SeatHoldController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:list-bookings')->only(['index', 'proof']);
        $this->middleware('permission:edit-bookings')->except(['index', 'proof']);
    }

    public function index(Request $request): View
    {
        SeatHolds::expireDue(); // deadlines are honoured even without the scheduler
        $f = $request->validate(['show' => ['nullable', Rule::in(['active', 'closed'])], 'departure' => ['nullable', 'integer']]);
        $active = ($f['show'] ?? 'active') === 'active';
        $holds = SeatHold::with(['departure.tour.translations', 'creator:id,name', 'verifier:id,name', 'booking:id,reference'])
            ->when($active, fn ($q) => $q->where('status', 'active'), fn ($q) => $q->where('status', '!=', 'active'))
            ->when($f['departure'] ?? null, fn ($q, $id) => $q->where('tour_departure_id', $id))
            ->orderBy($active ? 'expires_at' : 'closed_at', $active ? 'asc' : 'desc')->paginate(40)->withQueryString();

        return view('admin.seat-holds.index', [
            'holds' => $holds,
            'active' => $active,
            'departures' => TourDeparture::with('tour.translations')->where('departs_at', '>=', TripTime::now())->orderBy('departs_at')->limit(200)->get(),
            'tz' => TripTime::tz(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'tour_departure_id' => ['required', 'integer', 'exists:tour_departures,id'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255', 'required_if:notify,1'],
            'phone' => ['nullable', 'string', 'max:50'],
            'seats' => ['required', 'integer', 'min:1', 'max:60'],
            'expires_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['email.required_if' => 'Add an email to send the deadline, or untick "Email the deadline".']);
        $d['expires_at'] = Carbon::parse($d['expires_at'], TripTime::tz())->utc();
        if ($d['expires_at']->isPast()) {
            return back()->withInput()->withErrors(['expires_at' => 'The deadline must be in the future.']);
        }
        $d['override'] = $request->boolean('capacity_override') && $request->user()->can('override-capacity');
        $hold = SeatHolds::create(TourDeparture::findOrFail($d['tour_departure_id']), $d, $request->user(), $request->boolean('notify'));

        return redirect()->route('seat-holds.index')->with('message', "{$hold->seats} seat(s) held for {$hold->name} until ".$hold->expires_at->timezone(TripTime::tz())->format('M j, g:i A').($request->boolean('notify') && $hold->email ? ' — deadline emailed.' : '.'));
    }

    public function release(SeatHold $hold): RedirectResponse
    {
        abort_unless($hold->status === 'active', 422);
        SeatHolds::close($hold, 'released', request()->user());

        return back()->with('message', "Hold {$hold->reference} released — the seats are free again.");
    }

    public function book(Request $request, SeatHold $hold): RedirectResponse
    {
        abort_unless($hold->status === 'active', 422);
        $d = $request->validate(['booking_reference' => ['required', 'string', 'max:20']]);
        $booking = Booking::where('reference', strtoupper(trim($d['booking_reference'])))->where('tour_departure_id', $hold->tour_departure_id)->first();
        if (!$booking) {
            return back()->withErrors(['booking_reference' => 'No booking with this reference on the same date.']);
        }
        SeatHolds::close($hold, 'booked', $request->user(), $booking);

        return back()->with('message', "Hold {$hold->reference} is now booking {$booking->reference}.");
    }

    public function verify(SeatHold $hold): RedirectResponse
    {
        SeatHolds::verifyProof($hold, request()->user());

        return back()->with('message', 'Payment marked as verified.');
    }

    public function extend(Request $request, SeatHold $hold): RedirectResponse
    {
        abort_unless($hold->status === 'active', 422);
        $d = $request->validate(['expires_at' => ['required', 'date']]);
        $at = Carbon::parse($d['expires_at'], TripTime::tz())->utc();
        abort_if($at->isPast(), 422, 'The new deadline must be in the future.');
        $hold->update(['expires_at' => $at]);

        return back()->with('message', 'New deadline saved.');
    }

    public function proof(SeatHold $hold): StreamedResponse
    {
        abort_unless($hold->proof_path && Storage::disk('local')->exists($hold->proof_path), 404);

        return Storage::disk('local')->response($hold->proof_path, $hold->reference.'-payment.'.pathinfo($hold->proof_path, PATHINFO_EXTENSION));
    }
}
