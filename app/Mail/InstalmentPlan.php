<?php

namespace App\Mail;

use App\Mail\Concerns\RetriesDelivery;
use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The monthly plan the customer accepted at registration; sent once the booking is confirmed (tour settings brief §7). */
class InstalmentPlan extends Mailable implements ShouldQueue
{
    use Queueable, RetriesDelivery, SerializesModels;

    public function __construct(public Booking $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Your payment plan — {$this->booking->tour?->name} ({$this->booking->reference})",
            replyTo: array_filter([setting('email')]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.instalment-plan');
    }
}
