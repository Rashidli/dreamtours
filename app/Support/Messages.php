<?php

namespace App\Support;

use App\Jobs\SendMessage;
use App\Models\Booking;
use App\Models\Message;
use App\Models\MessageRule;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Message centre (CRM §14): fills templates for a booking, decides who may receive what, and queues
 * every message as a logged Message that the SendMessage job delivers.
 *
 * Variables are written as {Customer Name}. Unknown ones are left as typed so a preview shows the mistake.
 */
class Messages
{
    /** name => what it holds (shown next to the template editor) */
    public const VARIABLES = [
        'Customer Name' => 'Full name of the person who booked',
        'Customer First Name' => 'First name of the person who booked',
        'Booking Reference' => 'e.g. DT-RGKAIWBV',
        'Tour Name' => 'Tour title',
        'Tour Date' => 'e.g. Saturday, December 12, 2026',
        'Departure Time' => 'e.g. 7:30 AM',
        'Passengers' => 'Number of passengers',
        'Passenger Names' => 'All passenger names',
        'Seats' => 'Seat numbers (once assigned)',
        'Pickup Point' => 'Pickup stop name',
        'Pickup Address' => 'Pickup stop address',
        'Total' => 'Total due after discounts',
        'Amount Paid' => 'Confirmed payments less refunds',
        'Remaining Balance' => 'What is still owed',
        'Payment Deadline' => 'Balance due date',
        'Itinerary Link' => 'Tour page on the website',
        'Payment Instructions' => 'From Settings › Payment instructions',
        'Leader Name' => 'Tour leader on this date',
        'Leader Phone' => 'Tour leader phone',
        'DreamTour Phone' => 'Office phone',
        'DreamTour Email' => 'Office email',
        'DreamTour WhatsApp' => 'Office WhatsApp',
        'Trip Guides' => 'Links to the published guest guides for this tour',
        'Trip Page Link' => 'The guest’s own live trip page (times, pickup, seats)',
    ];

    /** Extra details for trip-day templates (CRM §13), filled from the stop. */
    public const STOP_VARIABLES = [
        'Stop Name' => 'The stop, e.g. Niagara Falls',
        'Meeting Place' => 'Where to meet the bus',
        'Return Time' => 'When the bus leaves the stop',
        'Old Time' => 'The time before the change',
        'New Time' => 'The time after the change',
        'Time Label' => '“arrival” or “the bus leaves”',
        'Stop Instructions' => 'The note for guests at this stop',
    ];

    /** Templates that use the stop details. */
    public const STOP_TEMPLATES = ['stop_timing', 'return_reminder'];

    /** Every detail a template may use. @return array<string, string> */
    public static function variablesFor(?string $templateKey): array
    {
        return in_array($templateKey, self::STOP_TEMPLATES, true) ? self::VARIABLES + self::STOP_VARIABLES : self::VARIABLES;
    }

    /** Templates about money: never for bookings with nothing left to pay. */
    public const PAYMENT_TEMPLATES = ['balance_due'];

    /** @return array<string, string> */
    public static function variables(Booking $booking): array
    {
        $booking->loadMissing(['tour.translations', 'departure.staff.user', 'departure.vehicles', 'pickupPoint.translations', 'passengers.pickupPoint.translations', 'passengers.departureVehicle']);
        $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
        $departure = $booking->departure;
        $when = $departure?->departs_at; // trip times are stored as Toronto wall-clock time (TripTime)
        $money = BookingMoney::summary($booking);
        $currency = $booking->currency ?: 'CAD';
        $leader = $departure?->staff->firstWhere('role', 'leader');
        $multiBus = ($departure?->vehicles->count() ?? 0) > 1;
        $seats = $booking->passengers->map(fn ($p) => Seating::label($p->departureVehicle, $p->seat_number, $multiBus))->filter()->implode(', ');
        $pickup = $booking->pickupPoint ?? $booking->passengers->first()?->pickupPoint;

        return [
            'Customer Name' => trim($booking->first_name.' '.$booking->last_name),
            'Customer First Name' => (string) $booking->first_name,
            'Booking Reference' => (string) $booking->reference,
            'Tour Name' => (string) ($booking->tour?->name ?? 'your trip'),
            'Tour Date' => $when ? $when->format('l, F j, Y') : 'the trip date',
            'Departure Time' => $when ? $when->format('g:i A') : '',
            'Passengers' => (string) max($booking->passengers->count(), (int) $booking->participant_count),
            'Passenger Names' => $booking->passengers->map(fn ($p) => trim($p->first_name.' '.$p->last_name))->filter()->implode(', ') ?: trim($booking->first_name.' '.$booking->last_name),
            'Seats' => $seats ?: 'to be assigned',
            'Pickup Point' => (string) ($pickup?->name ?? 'to be confirmed'),
            'Pickup Address' => (string) ($pickup?->address ?? ''),
            'Total' => money($money['due'], $currency),
            'Amount Paid' => money($money['net'], $currency),
            'Remaining Balance' => money($money['outstanding'], $currency),
            'Payment Deadline' => $booking->balance_due_date ? $booking->balance_due_date->format('F j, Y') : ($when ? $when->format('F j, Y') : ''),
            'Itinerary Link' => $booking->tour?->slug ? route('front.tours.show', $booking->tour->slug) : url('/'),
            'Payment Instructions' => trim((string) setting('payment_instructions')),
            'Leader Name' => (string) ($leader?->user?->name ?? ''),
            'Leader Phone' => (string) ($leader?->user?->phone ?? ''),
            'DreamTour Phone' => (string) setting('phone'),
            'DreamTour Email' => (string) setting('email'),
            'DreamTour WhatsApp' => (string) setting('whatsapp'),
            'Trip Page Link' => $booking->tour_departure_id ? GuestTrip::url($booking) : '',
            'Trip Guides' => Guides::forTour($booking->tour, 'guests')->filter->isPublic()->map(fn ($g) => $g->title.': '.$g->publicUrl())->implode("\n"),
        ];
    }

    public static function render(?string $text, array $vars): string
    {
        $out = preg_replace_callback('/\{([A-Za-z][A-Za-z ]{1,40})\}/', fn ($m) => array_key_exists($m[1], $vars) ? $vars[$m[1]] : $m[0], (string) $text);

        // An empty value can leave "Pickup: , " or blank lines behind; tidy them.
        return trim(preg_replace(["/[ \t]+\n/", "/\n{3,}/", '/ ,/'], ["\n", "\n\n", ','], $out));
    }

    /** Placeholders in a text that are not known variables (for the editor's warning). */
    public static function unknownVariables(?string $text, ?string $templateKey = null): array
    {
        preg_match_all('/\{([^{}]{1,60})\}/', (string) $text, $m);

        return array_values(array_unique(array_diff($m[1], array_keys(self::variablesFor($templateKey)))));
    }

    /**
     * Why this booking should not get the message (null = it may).
     * Cancelled, paused and address-less bookings never; payment messages also not when nothing is owed
     * or the booking is complimentary (AT-09).
     */
    public static function ineligible(Booking $booking, ?MessageTemplate $template = null): ?string
    {
        $booking->loadMissing('customer');

        return match (true) {
            $booking->status === 'cancelled' => 'Booking is cancelled',
            !filter_var($booking->email, FILTER_VALIDATE_EMAIL) => 'No valid email address',
            (bool) $booking->messages_paused_at => 'Messages paused for this booking',
            (bool) $booking->customer?->messages_paused_at => 'Messages paused for this customer',
            $template && in_array($template->key, self::PAYMENT_TEMPLATES, true) && $booking->payment_status === 'complimentary' => 'Complimentary booking',
            $template && in_array($template->key, self::PAYMENT_TEMPLATES, true) && Money::cmp($booking->outstanding_amount ?? '0', 0) <= 0 => 'Nothing left to pay',
            default => null,
        };
    }

    /**
     * Log a message for a booking and queue it. Returns null when the dedupe key was used before
     * (a rule that already sent this reminder) — the earlier message stands.
     */
    public static function queue(Booking $booking, MessageTemplate $template, string $source, ?User $by = null, ?string $subject = null, ?string $body = null, ?string $dedupeKey = null, ?int $resendOf = null, array $extra = []): ?Message
    {
        $vars = $extra + self::variables($booking);
        try {
            $message = Message::create([
                'channel' => 'email',
                'message_template_id' => $template->id,
                'template_version' => $template->version,
                'source' => $source,
                'recipient' => (string) $booking->email,
                'recipient_name' => $vars['Customer Name'],
                'customer_id' => $booking->customer_id,
                'booking_id' => $booking->id,
                'tour_departure_id' => $booking->tour_departure_id,
                'subject' => self::render($subject ?? $template->subject, $vars),
                'body' => self::render($body ?? $template->body, $vars),
                'status' => 'queued',
                'dedupe_key' => $dedupeKey,
                'resend_of' => $resendOf,
                'created_by' => $by?->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
        SendMessage::dispatch($message->id)->afterCommit(); // the worker must find the row

        return $message;
    }

    /**
     * A message to a person rather than about a booking (campaigns, tests). $delay spreads large sends out.
     */
    public static function queueTo(string $email, ?string $name, string $subject, string $body, string $source, ?User $by = null, ?\App\Models\Customer $customer = null, ?string $dedupeKey = null, int $delaySeconds = 0): ?Message
    {
        try {
            $message = Message::create([
                'channel' => 'email', 'source' => $source, 'recipient' => $email, 'recipient_name' => $name,
                'customer_id' => $customer?->id, 'subject' => $subject, 'body' => $body, 'status' => 'queued',
                'dedupe_key' => $dedupeKey, 'created_by' => $by?->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
        SendMessage::dispatch($message->id)->delay($delaySeconds)->afterCommit();

        return $message;
    }

    /** Send the same text again (a failed message, or one the guest says they never got). */
    public static function resend(Message $original, User $by): Message
    {
        $copy = $original->replicate(['status', 'provider', 'provider_id', 'failure_reason', 'attempts', 'dedupe_key', 'sent_at', 'delivered_at', 'failed_at', 'created_at', 'updated_at']);
        $copy->forceFill(['status' => 'queued', 'source' => 'resend', 'resend_of' => $original->id, 'created_by' => $by->id, 'attempts' => 0])->save();
        SendMessage::dispatch($copy->id)->afterCommit();

        return $copy;
    }

    /**
     * Bookings a reminder rule should message today (CRM §14 default 14/7/3/1 days before and on the due date).
     *
     * @return Collection<int, array{booking: Booking, offset: string}>
     */
    public static function dueForRule(MessageRule $rule, ?Carbon $today = null): Collection
    {
        $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
        $today = ($today ?? now())->copy()->timezone($tz)->startOfDay();
        $base = fn () => Booking::query()->whereNotIn('status', ['cancelled', 'completed'])->whereNotNull('tour_departure_id')
            ->where('outstanding_amount', '>', 0)->where('payment_status', '!=', 'complimentary')->whereNull('messages_paused_at');
        $out = collect();
        foreach (array_unique(array_map('intval', $rule->days_before ?? [])) as $days) {
            $day = $today->copy()->addDays($days)->toDateString();
            $base()->whereHas('departure', fn ($q) => $q->whereDate('departs_at', $day)) // wall-clock date, see TripTime
                ->get()->each(fn ($b) => $out->push(['booking' => $b, 'offset' => (string) $days]));
        }
        if ($rule->on_due_date) {
            $base()->whereDate('balance_due_date', $today->toDateString())->whereHas('departure', fn ($q) => $q->where('departs_at', '>', now(TripTime::tz())->format('Y-m-d H:i:s')))
                ->get()->each(fn ($b) => $out->push(['booking' => $b, 'offset' => 'due']));
        }

        return $out;
    }

    /** Run one rule: queue what is due, skip what is not eligible. @return array{queued: int, skipped: int} */
    public static function runRule(MessageRule $rule, ?Carbon $today = null): array
    {
        $stats = ['queued' => 0, 'skipped' => 0];
        $template = $rule->template;
        if (!$rule->is_active || !$template || !$template->is_active) {
            return $stats;
        }
        foreach (self::dueForRule($rule, $today) as ['booking' => $booking, 'offset' => $offset]) {
            if (self::ineligible($booking, $template)) {
                $stats['skipped']++;

                continue;
            }
            $sent = self::queue($booking, $template, "rule:{$rule->key}:{$offset}", dedupeKey: "rule:{$rule->key}:{$booking->id}:{$offset}:".($booking->departure?->departs_at?->toDateString() ?? ''));
            $sent ? $stats['queued']++ : $stats['skipped']++;
        }

        return $stats;
    }
}
