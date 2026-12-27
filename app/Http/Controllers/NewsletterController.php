<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MarketingConsent;
use App\Support\Activity;
use App\Support\Consent;
use App\Support\Customers;
use App\Support\Messages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;

/**
 * Sprint notes 32–33: "Subscribe to news" on the home, Visa and About us pages. The address becomes (or is matched
 * to) a customer; the opt-in is saved only after the button in the confirmation email is pressed (double opt-in), so
 * campaigns reach only people who own the address. The unsubscribe link in every campaign takes it back out.
 */
class NewsletterController extends Controller
{
    private const CONFIRM_DAYS = 7;

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'newsletter_email' => ['required', 'email:rfc', 'max:255'],
            'newsletter_name' => ['nullable', 'string', 'max:100'],
            'newsletter_page' => ['nullable', 'string', 'max:60'],
        ], ['newsletter_email.required' => 'Please enter your email address.', 'newsletter_email.email' => 'Please enter a valid email address.']);
        $back = redirect()->to(url()->previous().'#newsletter');
        if (filled($request->input('website'))) {
            return $back->with('newsletter_done', true); // a bot filled the hidden field: look the same, save nothing
        }

        $page = ($data['newsletter_page'] ?? null) ?: 'website';
        $email = mb_strtolower(trim($data['newsletter_email']));
        $customer = Customers::match(['email' => $email, 'first_name' => $data['newsletter_name'] ?? null], 'newsletter');
        if (Consent::has($customer, 'email')) {
            Activity::record('newsletter_signup_repeat', $customer, ['page' => $page]);
        } elseif (Cache::add('newsletter-confirm:'.sha1($email), 1, now()->addMinutes(10))) { // never flood somebody's inbox
            $this->sendConfirmation($customer, $email, $page);
        }

        // The same answer whether or not the address was known, so the form tells nobody who is subscribed.
        return $back->with('newsletter_done', true);
    }

    /** The button in the email: proof that the owner of the address asked for it (CASL). */
    public function confirm(Request $request, Customer $customer): Response
    {
        $page = mb_substr((string) $request->query('page', 'website'), 0, 60);
        // An unsubscribe made after this email was sent wins over its button.
        $left = MarketingConsent::where('customer_id', $customer->id)->where('channel', 'email')->where('status', 'withdrawn')
            ->where('created_at', '>', Carbon::createFromTimestamp((int) $request->query('at')))->exists();
        if (!$left) {
            Consent::set($customer, 'email', true, "Newsletter sign-up ($page page), confirmed by email", ip: $request->ip());
        }

        return response()->view('front.pages.newsletter-confirmed', array_merge(app(FrontPageController::class)->globals(), ['frontendData' => [], 'confirmed' => !$left]));
    }

    private function sendConfirmation(Customer $customer, string $email, string $page): void
    {
        $site = (string) setting('site_name', 'DreamTour');
        $url = URL::temporarySignedRoute('front.newsletter.confirm', now()->addDays(self::CONFIRM_DAYS), ['customer' => $customer->id, 'page' => mb_substr($page, 0, 60), 'at' => now()->timestamp]);
        $body = "Hello,\n\nThank you for signing up for {$site} news. Please confirm that this is your email address and that you want to receive our new trips and offers.\n\n"
            ."Confirm my subscription: {$url}\n\nThe button works for ".self::CONFIRM_DAYS." days. If you did not ask for this, ignore this email — you will not be subscribed.\n\nThank you,\n{$site}";
        Messages::queueTo($email, null, "Please confirm your {$site} subscription", $body, 'newsletter_confirm', null, $customer);
    }
}
