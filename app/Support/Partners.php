<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Partner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Who brought a customer (CRM §17).
 *
 *  - Permanent public referral link: any website page with ?ref=CODE. Remembered for N days (Settings,
 *    default 30) in a cookie; the latest partner link wins. Different from a 15-minute registration link (§18).
 *  - A registration link made for a partner gives its bookings to that partner (RegistrationLinks::claim).
 *  - A customer who came through a partner stays theirs: later bookings of that customer go to the same partner.
 *  - Staff with "assign-partners" can change it on a booking (audited, Commissions::assign).
 */
class Partners
{
    public const COOKIE = 'dt_ref';

    public static function days(): int
    {
        return max(1, min(365, (int) setting('partner_referral_days', 30)));
    }

    /** Called by RememberAttribution for website GET requests. */
    public static function remember(Request $request): void
    {
        $code = strtoupper(trim((string) $request->query('ref')));
        if ($code === '' || strlen($code) > 20) {
            return;
        }
        if ($partner = Partner::where('code', $code)->where('status', 'active')->first()) {
            Cookie::queue(self::COOKIE, (string) $partner->id, self::days() * 1440);
            $request->session()->put(self::COOKIE, $partner->id);
        }
    }

    /** The partner this visitor came through, if any and still active. */
    public static function current(): ?Partner
    {
        $request = request();
        if (!$request || app()->runningInConsole() && !app()->runningUnitTests()) {
            return null;
        }
        $id = ($request->hasSession() ? $request->session()->get(self::COOKIE) : null) ?? $request->cookie(self::COOKIE);

        return $id ? Partner::where('status', 'active')->find((int) $id) : null;
    }

    /** For a booking being created: the visitor's referral, else the customer's partner. */
    public static function forNewBooking(Booking $booking): ?int
    {
        if ($booking->partner_id) {
            return $booking->partner_id;
        }
        // A partner promo code typed on the booking (sprint note 35) beats the referral cookie.
        if ($promo = \App\Models\PartnerPromoCode::findFor($booking->promo_code, $booking->tour_id, $booking->tour_departure_id)) {
            return $promo->partner_id;
        }
        if (!request()->is('admin', 'admin/*') && ($partner = self::current())) {
            return $partner->id;
        }
        $customerPartner = $booking->customer_id
            ? Customer::whereKey($booking->customer_id)->value('partner_id')
            : ($booking->email ? Customer::where('email', $booking->email)->value('partner_id') : null);

        return $customerPartner ? (int) $customerPartner : null;
    }

    /** After a booking is saved with a partner: the customer becomes theirs if nobody's yet. */
    public static function claimCustomer(Booking $booking): void
    {
        if ($booking->partner_id && $booking->customer_id) {
            Customer::whereKey($booking->customer_id)->whereNull('partner_id')->update(['partner_id' => $booking->partner_id]);
        }
    }

    public static function forNewLead(Lead $lead): ?int
    {
        return $lead->partner_id ?? (request()->is('admin', 'admin/*') ? null : self::current()?->id);
    }

    /** A short unique code like "MARIA7" from the name. */
    public static function newCode(string $name): string
    {
        $base = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', \Illuminate\Support\Str::ascii($name)) ?: 'P', 0, 8));
        do {
            $code = $base.random_int(10, 99);
        } while (Partner::where('code', $code)->exists());

        return $code;
    }
}
