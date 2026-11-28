<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\DepartureStopChange;
use Illuminate\Support\Facades\URL;

/**
 * The guest's own trip page (CRM §13, Journey D): one signed link per booking, live from the day plan.
 *  - The link carries only the booking id and a version; the signature stops guessing or editing.
 *  - "New link" raises the version, so every older link stops working.
 *  - It works until 14 days after the trip; cancelled bookings see that the booking was cancelled.
 *  - Guests see stop times, meeting places and notes for guests; never the staff notes.
 */
class GuestTrip
{
    public const DAYS_AFTER = 14;

    public static function url(Booking $booking): string
    {
        return URL::signedRoute('front.trip', ['id' => $booking->id, 'v' => $booking->trip_link_version ?? 1]);
    }

    public static function renew(Booking $booking): string
    {
        $booking->forceFill(['trip_link_version' => ($booking->trip_link_version ?? 1) + 1])->saveQuietly();
        Activity::record('trip_link_renewed', $booking);

        return self::url($booking);
    }

    /** Why the page cannot be shown (null = it can). */
    public static function problem(Booking $booking, int $version): ?string
    {
        return match (true) {
            $version !== (int) ($booking->trip_link_version ?? 1) => 'This link has been replaced. Please use the newest link we sent you, or contact us.',
            !$booking->departure => 'This booking has no trip date.',
            TripTime::instant($booking->departure->departs_at)->addDays(self::DAYS_AFTER)->isPast() => 'This trip has ended, so its page is closed. We hope you enjoyed it!',
            default => null,
        };
    }

    /** Everything the page shows. */
    public static function data(Booking $booking): array
    {
        $booking->loadMissing(['tour.translations', 'departure.stops', 'departure.vehicles', 'departure.staff.user', 'passengers.pickupPoint.translations', 'passengers.departureVehicle', 'pickupPoint.translations']);
        $departure = $booking->departure;
        $published = $departure->vehicles->isNotEmpty() && $departure->vehicles->every(fn ($v) => $v->published_at !== null);
        $multiBus = $departure->vehicles->count() > 1;
        $changes = DepartureStopChange::whereIn('departure_stop_id', $departure->stops->pluck('id'))->where('field', '!=', 'cancelled')->latest('id')->get()->unique('departure_stop_id')->keyBy('departure_stop_id');
        $leader = $departure->staff->firstWhere('role', 'leader');
        $money = BookingMoney::summary($booking);

        return [
            'booking' => $booking,
            'departure' => $departure,
            'tz' => TripDay::tz(),
            'passengers' => $booking->passengers->map(fn ($p) => [
                'name' => trim($p->first_name.' '.$p->last_name),
                'pickup' => $p->pickupPoint ?? $booking->pickupPoint,
                'seat' => $published ? Seating::label($p->departureVehicle, $p->seat_number, $multiBus) : null,
            ]),
            'seatsPublished' => $published,
            'stops' => $departure->stops,
            'changes' => $changes,
            'leader' => $leader?->user,
            'guides' => Guides::forTour($booking->tour, 'guests')->filter->isPublic(),
            'outstanding' => $booking->status === 'cancelled' ? '0.00' : $money['outstanding'],
            'dueDate' => $booking->balance_due_date,
            'today' => $departure->departs_at->toDateString() === TripTime::today(),
        ];
    }
}
