<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\BookingAttempt;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Tour;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Sprint notes 13/17: a registration that reached the contact details but did not end in a booking is kept as an
 * incomplete attempt. After FOLLOW_UP_MINUTES without a booking it becomes a follow-up lead and a staff alert,
 * with what was entered, the trip and where it stopped. A finished booking closes its attempt.
 */
class BookingAttempts
{
    public const FOLLOW_UP_MINUTES = 30;

    /** Save or update the attempt for this form (identified by its submission token). Needs an email or phone. */
    public static function touch(Request $request, Tour $tour, string $stage): ?BookingAttempt
    {
        $token = (string) $request->input('submission_token');
        $lead = (array) ($request->input('passengers.0') ?? []);
        $email = mb_strtolower(trim((string) $request->input('email')));
        $phone = trim((string) $request->input('phone'));
        if ($token === '' || strlen($token) > 64 || ($email === '' && $phone === '')) {
            return null;
        }
        $attempt = BookingAttempt::firstOrNew(['submission_token' => $token]);
        if ($attempt->status === 'completed') {
            return $attempt;
        }
        $departureId = $request->integer('tour_departure_id') ?: null;
        $attempt->fill([
            'tour_id' => $tour->id,
            'tour_departure_id' => $departureId && $tour->departures()->whereKey($departureId)->exists() ? $departureId : $attempt->tour_departure_id,
            'first_name' => mb_substr(trim((string) ($lead['first_name'] ?? $request->input('first_name'))), 0, 100) ?: $attempt->first_name,
            'last_name' => mb_substr(trim((string) ($lead['last_name'] ?? $request->input('last_name'))), 0, 100) ?: $attempt->last_name,
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_substr($email, 0, 255) : $attempt->email,
            'phone' => $phone !== '' ? mb_substr($phone, 0, 50) : $attempt->phone,
            'guests' => max(1, min(100, (int) ($request->input('guests') ?: count((array) $request->input('passengers', [])) ?: 1))),
            'stage' => mb_substr($stage, 0, 60),
            'ip' => $request->ip(),
        ]);
        if ($attempt->status === 'followed_up') {
            $attempt->status = 'open'; // came back and is trying again
        }
        $attempt->save();

        return $attempt;
    }

    /** The server refused the form: remember why. */
    public static function failed(Request $request, ValidationException $e): void
    {
        BookingAttempt::where('submission_token', (string) $request->input('submission_token'))->where('status', '!=', 'completed')
            ->update(['last_error' => mb_substr(collect($e->errors())->flatten()->take(3)->implode(' '), 0, 1000), 'updated_at' => now()]);
    }

    public static function completed(Booking $booking): void
    {
        BookingAttempt::where('submission_token', $booking->submission_token)->update(['status' => 'completed', 'booking_id' => $booking->id, 'updated_at' => now()]);
    }

    /** Turn stale attempts into leads + alerts (run from the staff-alert sweep). Returns how many were followed up. */
    public static function followUp(): int
    {
        $n = 0;
        BookingAttempt::where('status', 'open')->where('updated_at', '<', now()->subMinutes(self::FOLLOW_UP_MINUTES))->with(['tour.translations', 'departure'])->orderBy('id')->limit(100)->get()
            ->each(function (BookingAttempt $a) use (&$n) {
                // Finished with another form (e.g. reloaded the page)? Then nothing is missing.
                $booked = Booking::where('created_at', '>=', $a->created_at)->where('tour_id', $a->tour_id)
                    ->where(fn ($q) => $q->when($a->email, fn ($x) => $x->where('email', $a->email))->when(!$a->email, fn ($x) => $x->where('phone', $a->phone)))->first();
                if ($booked) {
                    $a->update(['status' => 'completed', 'booking_id' => $booked->id]);

                    return;
                }
                $trip = trim($a->tour?->name.($a->departure ? ' — '.$a->departure->departs_at->format('D, M j, Y') : ''));
                $message = "Incomplete website registration: stopped at \"{$a->stage}\".".($a->last_error ? "\nWhat stopped it: {$a->last_error}" : '');
                $lead = Lead::create([
                    'lead_stage_id' => LeadStage::byKey('new')->id,
                    'customer_id' => Customers::find($a->email, $a->phone)?->id,
                    'type' => 'incomplete',
                    'tour_id' => $a->tour_id,
                    'tour_departure_id' => $a->tour_departure_id,
                    'guests' => $a->guests,
                    'first_name' => $a->first_name ?: 'Guest',
                    'last_name' => $a->last_name,
                    'email' => $a->email,
                    'phone' => $a->phone,
                    'message' => $message,
                    'source' => 'website',
                ]);
                $a->update(['status' => 'followed_up', 'lead_id' => $lead->id]);
                Alerts::raise('incomplete_registration', 'attempt:'.$a->id, 'Unfinished registration — '.trim($a->first_name.' '.$a->last_name), $trip ?: null, route('leads.show', $lead), $lead);
                $n++;
            });

        return $n;
    }
}
