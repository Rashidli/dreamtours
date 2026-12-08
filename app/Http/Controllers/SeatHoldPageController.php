<?php

namespace App\Http\Controllers;

use App\Models\SeatHold;
use App\Support\SeatHolds;
use App\Support\TripTime;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** The private (signed) page of a seat hold: deadline, and where to send the payment screenshot (sprint note 24). */
class SeatHoldPageController extends Controller
{
    public function show(string $hold): View
    {
        $hold = SeatHold::where('reference', $hold)->with('departure.tour.translations')->firstOrFail();

        return view('front.pages.seat-hold', array_merge(app(FrontPageController::class)->globals(), ['frontendData' => [], 'hold' => $hold, 'tz' => TripTime::tz()]));
    }

    public function proof(Request $request, string $hold): RedirectResponse
    {
        $hold = SeatHold::where('reference', $hold)->firstOrFail();
        $request->validate(['proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240']], ['proof.required' => 'Please choose the screenshot of your payment.']);
        if ($hold->status !== 'active') {
            return back()->withErrors(['proof' => 'This hold is no longer active. Please contact us.']);
        }
        SeatHolds::submitProof($hold, $request->file('proof'));

        return redirect()->to(SeatHolds::url($hold))->with('hold_proof_sent', true);
    }
}
