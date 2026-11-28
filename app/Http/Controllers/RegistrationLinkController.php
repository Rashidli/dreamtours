<?php

namespace App\Http\Controllers;

use App\Support\Activity;
use App\Support\RegistrationLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Response;

/** Opens a private registration link (CRM §18) and sends the guest to the booking form of that date. */
class RegistrationLinkController extends Controller
{
    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $link = RegistrationLinks::find($token);
        if (!$link) {
            // Abuse logging: unknown tokens (guessing) are logged with the address, never the token.
            Log::warning('Unknown registration link opened', ['ip' => $request->ip(), 'agent' => mb_substr((string) $request->userAgent(), 0, 120)]);

            return $this->page('This registration link is not valid. Please check that you copied the whole link, or request a new one.', 404);
        }
        if ($problem = RegistrationLinks::problem($link)) {
            Activity::record('registration_link_refused', $link->departure, ['reason' => $problem, 'ip' => $request->ip()]);

            return $this->page($problem, 410);
        }
        RegistrationLinks::open($link, $request);

        return redirect()->route('front.tours.book', [$link->departure->tour->slug, 'departure' => $link->tour_departure_id]);
    }

    /** The guest-facing message in the website's own design (410 for a link that has run out). */
    private function page(string $message, int $status): Response
    {
        $title = match (true) {
            $status === 404 => 'This registration link is not valid.',
            $message === RegistrationLinks::EXPIRED_MESSAGE => 'This registration link has expired.',
            default => 'Booking for this date has closed.',
        };

        return response()->view('front.pages.registration-link', array_merge(app(FrontPageController::class)->globals(), ['frontendData' => [], 'title' => $title, 'message' => $message]), $status);
    }
}
