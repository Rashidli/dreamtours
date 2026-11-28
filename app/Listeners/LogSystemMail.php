<?php

namespace App\Listeners;

use App\Models\Booking;
use App\Models\Message;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;

/**
 * Puts the automatic emails (booking received / confirmed, seat numbers, waitlist offers …) in the
 * message log too, so a booking's page shows everything the guest was sent (CRM §14).
 * Messages from the message centre carry X-DreamTour-Message and are already logged.
 */
class LogSystemMail
{
    public function handle(MessageSent $event): void
    {
        try {
            $email = $event->sent->getOriginalMessage();
            if ($email->getHeaders()->has('X-DreamTour-Message')) {
                return;
            }
            $class = class_basename($event->data['__laravel_mailable'] ?? 'Mail');
            $booking = collect($event->data)->first(fn ($v) => $v instanceof Booking);
            $departureId = $booking?->tour_departure_id ?? (isset($event->data['entry']) ? $event->data['entry']->tour_departure_id ?? null : null);
            foreach ($email->getTo() as $to) {
                Message::create([
                    'channel' => 'email',
                    'source' => 'system:'.$class,
                    'recipient' => $to->getAddress(),
                    'recipient_name' => $to->getName() ?: null,
                    'customer_id' => $booking && strcasecmp((string) $booking->email, $to->getAddress()) === 0 ? $booking->customer_id : null,
                    'booking_id' => $booking?->id,
                    'tour_departure_id' => $departureId,
                    'subject' => mb_substr((string) $email->getSubject(), 0, 255),
                    'body' => $email->getTextBody() ?: trim(html_entity_decode(strip_tags(preg_replace('~<(style|script|head)[^>]*>.*?</\1>~si', '', (string) $email->getHtmlBody())), ENT_QUOTES)),
                    'status' => 'sent',
                    'provider' => config('mail.default'),
                    'failure_reason' => config('mail.default') === 'log' ? 'Email sending is not connected yet: the message was written to the server log, not delivered.' : null,
                    'sent_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('System mail could not be logged', ['error' => $e->getMessage()]); // never block the email itself
        }
    }
}
