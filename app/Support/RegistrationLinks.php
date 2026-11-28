<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\RegistrationLink;
use App\Models\TourDeparture;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Secure registration links (CRM §18).
 *
 * THE RULE (shown to staff on the links page):
 *  - A link works for one departure and must be OPENED within its lifetime (default 15 minutes, Settings).
 *  - Once opened in time, the guest has the grace period (default 30 minutes from opening) to SUBMIT the
 *    booking form. A submission after that, or of a revoked / already used link, is rejected with
 *    "This registration link has expired. Request a new link." The check runs again at submission.
 *  - Single-use links (default) accept one booking. The booking keeps the link id and source.
 *  - Expiry never releases seats by itself (a seat hold, if any, has its own timer).
 *
 * Tokens: 40 random characters (≈ 238 bits), looked up by SHA-256 hash; the token is never in logs and the
 * URL carries no customer details.
 */
class RegistrationLinks
{
    public const SESSION = 'registration_link';

    public const EXPIRED_MESSAGE = 'This registration link has expired. Request a new link.';

    public static function minutes(): int
    {
        return max(1, min(1440, (int) setting('registration_link_minutes', 15)));
    }

    public static function graceMinutes(): int
    {
        return max(1, min(1440, (int) setting('registration_link_grace_minutes', 30)));
    }

    /** @return array{0: RegistrationLink, 1: string} the link and its URL (the only time the plain token is built) */
    public static function create(TourDeparture $departure, User $by, array $options = []): array
    {
        $token = Str::random(40);
        $link = RegistrationLink::create([
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => Crypt::encryptString($token),
            'tour_departure_id' => $departure->id,
            'customer_id' => $options['customer_id'] ?? null,
            'partner_id' => $options['partner_id'] ?? null,
            'source' => $options['source'] ?? null,
            'note' => $options['note'] ?? null,
            'single_use' => $options['single_use'] ?? true,
            'expires_at' => now()->addMinutes(self::minutes()),
            'created_by' => $by->id,
        ]);
        Activity::record('registration_link_created', $link->departure, ['expires' => $link->expires_at->toIso8601String(), 'source' => $link->source]);

        return [$link, self::url($token)];
    }

    public static function url(string $token): string
    {
        return route('front.registration-link', $token);
    }

    /** The URL of a link that can still be used (for "Copy" in the admin); null once it cannot. */
    public static function urlFor(RegistrationLink $link): ?string
    {
        return in_array($link->state(), ['active', 'opened'], true) ? self::url(Crypt::decryptString($link->token_encrypted)) : null;
    }

    /** Revoke this link and issue a fresh one with the same settings. */
    public static function regenerate(RegistrationLink $old, User $by): array
    {
        [$link, $url] = self::create($old->departure, $by, ['customer_id' => $old->customer_id, 'partner_id' => $old->partner_id, 'source' => $old->source, 'note' => $old->note, 'single_use' => $old->single_use]);
        $old->forceFill(['revoked_at' => $old->revoked_at ?? now(), 'revoked_by' => $old->revoked_by ?? $by->id, 'replaced_by' => $link->id])->save();

        return [$link, $url];
    }

    public static function revoke(RegistrationLink $link, User $by): void
    {
        $link->forceFill(['revoked_at' => now(), 'revoked_by' => $by->id])->save();
        Activity::record('registration_link_revoked', $link->departure);
    }

    public static function find(string $token): ?RegistrationLink
    {
        return strlen($token) === 40 && ctype_alnum($token) ? RegistrationLink::with('departure.tour')->where('token_hash', hash('sha256', $token))->first() : null;
    }

    /** Opened within its lifetime and still inside the grace period after opening. */
    public static function stillOpenForSubmission(RegistrationLink $link): bool
    {
        return $link->opened_at !== null && $link->opened_at->lte($link->expires_at) && now()->lte($link->opened_at->copy()->addMinutes(self::graceMinutes()));
    }

    /** Why the link cannot be used right now (null = it can). $submitting: the final check at form submission. */
    public static function problem(RegistrationLink $link, bool $submitting = false): ?string
    {
        if ($link->revoked_at || ($link->single_use && $link->used_at)) {
            return self::EXPIRED_MESSAGE;
        }
        $inTime = $link->expires_at->isFuture() || self::stillOpenForSubmission($link);
        if (!$inTime || (!$submitting && !$link->opened_at && $link->expires_at->isPast())) {
            return self::EXPIRED_MESSAGE;
        }
        if (!$link->departure || !$link->departure->is_bookable) {
            return 'Booking for this date has closed. Please contact us.';
        }

        return null;
    }

    /** First open: start the grace period and remember the link in the visitor's session (no details in the URL). */
    public static function open(RegistrationLink $link, Request $request): void
    {
        if (!$link->opened_at) {
            $link->forceFill(['opened_at' => now()])->save();
        }
        $request->session()->put(self::SESSION, $link->id);
    }

    /** The link this visitor opened, if it is for this tour. */
    public static function fromSession(Request $request, int $tourId): ?RegistrationLink
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION) : null;
        $link = $id ? RegistrationLink::with(['departure', 'customer'])->find($id) : null;

        return $link && $link->departure?->tour_id === $tourId ? $link : null;
    }

    /**
     * Inside the booking transaction: lock the link, check it again, refuse a second booking of the same email
     * on this date, and mark it used. Throws a validation error with the exact message for the guest.
     */
    public static function claim(int $linkId, Booking $booking): void
    {
        $link = RegistrationLink::with('departure')->lockForUpdate()->findOrFail($linkId);
        if (($problem = self::problem($link, submitting: true)) || $link->tour_departure_id !== $booking->tour_departure_id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['registration_link' => $problem ?? self::EXPIRED_MESSAGE]);
        }
        $link->forceFill(['uses' => $link->uses + 1, 'used_at' => now(), 'booking_id' => $link->booking_id ?? $booking->id])->save();
        $booking->forceFill(['registration_link_id' => $link->id, 'source' => $link->source ?: 'registration_link', 'partner_id' => $link->partner_id ?? $booking->partner_id])->saveQuietly();
        Partners::claimCustomer($booking);
        Commissions::sync($booking);
    }

    /** Duplicate check for link bookings: the same email already holds a live booking on this date. */
    public static function duplicate(TourDeparture $departure, string $email): bool
    {
        return Booking::where('tour_departure_id', $departure->id)->where('status', '!=', 'cancelled')->where('email', $email)->exists();
    }
}
