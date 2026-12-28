<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\Message;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** The email form of a logged Message: the exact subject and text stored on it, in the DreamTour layout. */
class TemplatedMessage extends Mailable
{
    /** Public so the activity history files the email under its booking (RecordSentEmail). */
    public ?Booking $booking;

    public function __construct(public Message $record)
    {
        $this->booking = $record->booking;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) $this->record->subject, replyTo: array_filter([setting('email')]));
    }

    /** Marks the mail as already logged, so the listener for other system mail does not log it twice. */
    public function headers(): Headers
    {
        $headers = ['X-DreamTour-Message' => (string) $this->record->id];
        // Promotions carry the one-click unsubscribe that mail apps show next to the sender (CASL, RFC 8058).
        if (str_starts_with($this->record->source, 'campaign:') && $this->record->customer) {
            $headers['List-Unsubscribe'] = '<'.\App\Support\Consent::unsubscribeUrl($this->record->customer).'>';
            $headers['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
        }

        return new Headers(text: $headers);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $invoice = \App\Support\Invoices::forMessage($this->record);

        return $invoice ? [Attachment::fromData(fn () => \App\Support\Invoices::pdf($invoice), $invoice->number.'.pdf')->withMime('application/pdf')] : [];
    }

    public function content(): Content
    {
        return new Content(view: 'emails.message', text: 'emails.message-text');
    }
}
