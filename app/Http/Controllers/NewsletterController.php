<?php

namespace App\Http\Controllers;

use App\Support\Activity;
use App\Support\Consent;
use App\Support\Customers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sprint notes 32–33: "Subscribe to news" on the home, Visa and About us pages. The address becomes (or is matched
 * to) a customer with an e-mail opt-in in the consent history, so campaigns can reach it and the unsubscribe link
 * in every campaign takes it back out.
 */
class NewsletterController extends Controller
{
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
        $customer = Customers::match(['email' => mb_strtolower(trim($data['newsletter_email'])), 'first_name' => $data['newsletter_name'] ?? null], 'newsletter');
        if (!Consent::set($customer, 'email', true, "Newsletter sign-up ($page page)", ip: $request->ip())) {
            Activity::record('newsletter_signup_repeat', $customer, ['page' => $page]);
        }

        return $back->with('newsletter_done', true);
    }
}
