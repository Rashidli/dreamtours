<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\SeatHold;
use App\Models\TourDeparture;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Sprint note 24 — temporary reserved seats. Staff hold seats for a named person until a deadline; the person is
 * emailed the deadline and a private page to send a payment screenshot. A hold with a screenshot is not expired
 * while staff review it; without one it expires at the deadline and the seats go back on sale.
 */
class SeatHolds
{
    public static function create(TourDeparture $departure, array $data, User $by, bool $notify = true): SeatHold
    {
        $hold = DB::transaction(function () use ($departure, $data, $by) {
            $departure = TourDeparture::lockForUpdate()->findOrFail($departure->id);
            if ($departure->available_seats < $data['seats'] && empty($data['override'])) {
                throw ValidationException::withMessages(['seats' => "Only {$departure->available_seats} seats are free on this date."]);
            }
            $customer = Customers::find($data['email'] ?? null, $data['phone'] ?? null);
            $hold = SeatHold::create([
                'tour_departure_id' => $departure->id,
                'customer_id' => $customer?->id,
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'seats' => $data['seats'],
                'expires_at' => $data['expires_at'],
                'note' => $data['note'] ?? null,
                'created_by' => $by->id,
            ]);
            $departure->recountSeats();

            return $hold;
        });
        if ($notify && $hold->email) {
            self::notify($hold, $by);
        }

        return $hold;
    }

    /** The private page where the person sees the hold and sends a payment screenshot. */
    public static function url(SeatHold $hold): string
    {
        $until = TripTime::instant($hold->departure->departs_at)->max(now()->addDay());

        return URL::temporarySignedRoute('front.hold', $until, ['hold' => $hold->reference]);
    }

    public static function notify(SeatHold $hold, ?User $by = null): void
    {
        $hold->loadMissing('departure.tour');
        $d = $hold->departure;
        $deadline = $hold->expires_at->timezone(TripTime::tz())->format('l, F j \a\t g:i A');
        $site = (string) setting('site_name', 'DreamTour');
        $body = "Hello {$hold->name},\n\nWe are holding ".($hold->seats === 1 ? 'a seat' : "{$hold->seats} seats")." for you on {$d->tour?->name}.\n\n"
            ."Trip: {$d->tour?->name}\nDate: ".$d->departs_at->format('l, F j, Y \a\t g:i A')."\nSeats held: {$hold->seats}\nHeld until: {$deadline} (Toronto time)\nReference: {$hold->reference}\n\n"
            ."To keep the seats, send your payment before the deadline and upload the screenshot, or reply to this email to confirm.\n\n"
            ."Send your payment screenshot: ".self::url($hold)."\n\n"
            ."If we do not hear from you by then, the seats are released for other travellers.\n\nThank you,\n{$site}";
        Messages::queueTo($hold->email, $hold->name, "Your seats are held until {$deadline} — {$d->tour?->name}", $body, 'seat_hold', $by, $hold->customer, 'seat-hold:'.$hold->id);
    }

    public static function submitProof(SeatHold $hold, UploadedFile $file): void
    {
        abort_unless($hold->status === 'active', 410);
        $hold->update(['proof_path' => $file->store('payment-proofs', 'local'), 'proof_at' => now()]);
        Alerts::raise('payment_pending', 'hold-proof:'.$hold->id, 'Payment screenshot for seat hold '.$hold->reference, $hold->name.' · '.$hold->seats.' seat(s)', route('seat-holds.index'), $hold);
    }

    public static function verifyProof(SeatHold $hold, User $by): void
    {
        $hold->update(['proof_verified_at' => now(), 'proof_verified_by' => $by->id]);
    }

    /** Close a hold: released (seats back), booked (turned into a booking) or expired. */
    public static function close(SeatHold $hold, string $status, ?User $by = null, ?Booking $booking = null): void
    {
        DB::transaction(function () use ($hold, $status, $booking) {
            $hold->update(['status' => $status, 'closed_at' => now(), 'booking_id' => $booking?->id ?? $hold->booking_id]);
            $hold->departure->recountSeats();
        });
        if ($status !== 'booked') {
            Waitlist::seatsFreed($hold->departure->fresh());
        }
    }

    /** Expire holds past their deadline that have no payment screenshot waiting for review. */
    public static function expireDue(?Carbon $now = null): int
    {
        $n = 0;
        SeatHold::active()->whereNull('proof_at')->where('expires_at', '<=', $now ?? now())->with('departure')->get()
            ->each(function (SeatHold $hold) use (&$n) {
                self::close($hold, 'expired');
                $n++;
            });

        return $n;
    }
}
