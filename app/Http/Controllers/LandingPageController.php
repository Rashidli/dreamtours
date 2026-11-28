<?php

namespace App\Http\Controllers;

use App\Models\LandingPage;
use App\Support\LandingPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/** Public campaign landing pages: /lp/{slug} and their request form (CRM §20). */
class LandingPageController extends Controller
{
    public function show(string $slug): Response
    {
        $page = LandingPage::where('slug', $slug)->where('status', 'published')->firstOrFail();
        $response = response()->view('front.pages.landing', array_merge(app(FrontPageController::class)->globals(), LandingPages::view($page), ['frontendData' => [], 'page' => $page, 'preview' => false]));

        return $page->noindex ? $response->header('X-Robots-Tag', 'noindex') : $response;
    }

    public function request(Request $request, string $slug): RedirectResponse
    {
        $page = LandingPage::where('slug', $slug)->where('status', 'published')->firstOrFail();
        // Spam: a hidden field people never fill, and a form sent faster than a person could.
        $started = (int) rescue(fn () => Crypt::decryptString((string) $request->input('t')), 0, false);
        if (filled($request->input('website')) || !$started || time() - $started < 3) {
            return redirect()->to($page->url().'#request')->with('lp_sent', true); // look successful to bots
        }
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'], 'phone' => ['nullable', 'required_without:email', 'string', 'max:30'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:60'], 'tour_departure_id' => ['nullable', 'integer'], 'tour_id' => ['nullable', 'integer'],
            'message' => ['nullable', 'string', 'max:2000'], 'marketing_consent' => ['nullable', 'boolean'], 'accept_privacy' => ['accepted'],
        ], ['email.required_without' => 'Give an email or a phone number so we can reach you.', 'phone.required_without' => 'Give a phone number or an email so we can reach you.', 'accept_privacy.accepted' => 'Please confirm you have read the Privacy Policy.']);
        $allowedTours = LandingPages::tours($page)->pluck('id')->all();
        if (isset($data['tour_id']) && !in_array((int) $data['tour_id'], $allowedTours, true)) {
            unset($data['tour_id']);
        }
        if (isset($data['tour_departure_id']) && !\App\Models\TourDeparture::whereKey($data['tour_departure_id'])->whereIn('tour_id', $allowedTours ?: [0])->exists()) {
            throw ValidationException::withMessages(['tour_departure_id' => 'Please choose one of the dates on this page.']);
        }
        LandingPages::request($page, $data);

        return redirect()->to($page->url().'#request')->with('lp_sent', true);
    }
}
