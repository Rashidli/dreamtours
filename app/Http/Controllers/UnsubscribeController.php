<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MarketingConsent;
use App\Support\Consent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Working unsubscribe (CASL, CRM §24): a signed link in every promotional email. GET shows the choice,
 * POST (also the one-click "List-Unsubscribe-Post" of mail apps) stops promotions. Booking and trip
 * messages still arrive — they are service messages.
 */
class UnsubscribeController extends Controller
{
    public function show(Request $request, Customer $customer): Response
    {
        return $this->page($customer, false);
    }

    public function store(Request $request, Customer $customer): Response
    {
        $channels = $request->boolean('all') ? array_keys(MarketingConsent::CHANNELS) : ['email'];
        foreach ($channels as $channel) {
            Consent::set($customer, $channel, false, 'Unsubscribe link', ip: $request->ip());
        }

        return $this->page($customer->fresh(), true);
    }

    private function page(Customer $customer, bool $done): Response
    {
        return response()->view('front.pages.unsubscribe', array_merge(app(FrontPageController::class)->globals(), [
            'frontendData' => [], 'customer' => $customer, 'done' => $done,
        ]));
    }
}
