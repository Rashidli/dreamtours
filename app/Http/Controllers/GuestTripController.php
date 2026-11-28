<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Support\GuestTrip;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** /trip/{booking}?v=…&signature=… — the guest's live trip page (CRM §13). */
class GuestTripController extends Controller
{
    /** The signature is checked first (middleware), then the booking is looked up — no way to probe which ids exist. */
    public function show(Request $request, int $id): Response
    {
        $booking = Booking::with('departure')->findOrFail($id);
        $problem = GuestTrip::problem($booking, (int) $request->query('v'));
        $globals = array_merge(app(FrontPageController::class)->globals(), ['frontendData' => []]);
        if ($problem) {
            return response()->view('front.pages.guest-trip', $globals + ['problem' => $problem], 410)->header('X-Robots-Tag', 'noindex');
        }

        return response()->view('front.pages.guest-trip', $globals + GuestTrip::data($booking) + ['problem' => null])
            ->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'private, no-store');
    }
}
