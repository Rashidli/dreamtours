<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One attempt to send a message (CRM §14): who, what (the exact text sent), why (source), and what happened.
 * "sent" means the mail server accepted it; delivered/read only when a provider reports them.
 */
class Message extends Model
{
    /** status => [label, tone] */
    public const STATUSES = [
        'queued' => ['Queued', 'secondary'],
        'sent' => ['Sent', 'info'],
        'delivered' => ['Delivered', 'success'],
        'read' => ['Read', 'success'],
        'failed' => ['Failed', 'danger'],
        'cancelled' => ['Not sent', 'warning'],
    ];

    protected $fillable = ['channel', 'message_template_id', 'template_version', 'source', 'recipient', 'recipient_name', 'customer_id', 'booking_id', 'tour_departure_id', 'subject', 'body', 'status', 'provider', 'provider_id', 'failure_reason', 'attempts', 'dedupe_key', 'resend_of', 'created_by', 'sent_at', 'delivered_at', 'failed_at'];

    protected $casts = ['sent_at' => 'datetime', 'delivered_at' => 'datetime', 'failed_at' => 'datetime'];

    public function template() { return $this->belongsTo(MessageTemplate::class, 'message_template_id'); }

    public function booking() { return $this->belongsTo(Booking::class); }

    public function customer() { return $this->belongsTo(Customer::class); }

    public function departure() { return $this->belongsTo(TourDeparture::class, 'tour_departure_id'); }

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    /** Where it came from, for people: "Manual", "Rule: Balance reminders (7 days)", "Automatic: BookingConfirmed". */
    public function sourceLabel(): string
    {
        [$kind, $rest] = array_pad(explode(':', $this->source, 2), 2, '');

        return match ($kind) {
            'manual' => 'Sent by '.($this->creator?->name ?? 'staff'),
            'resend' => 'Resent by '.($this->creator?->name ?? 'staff'),
            'rule' => 'Rule: '.(MessageRule::where('key', strtok($rest, ':'))->value('name') ?? $rest).(str_contains($rest, ':') ? ' ('.self::offsetLabel(substr($rest, strpos($rest, ':') + 1)).')' : ''),
            'system' => 'Automatic: '.\Illuminate\Support\Str::headline($rest),
            'campaign' => 'Campaign: '.(Campaign::whereKey((int) $rest)->value('name') ?? '#'.$rest),
            'campaign_test' => 'Campaign test: '.(Campaign::whereKey((int) $rest)->value('name') ?? '#'.$rest),
            'stop_change' => 'Trip time change',
            'reminder' => 'Trip reminder',
            'invoice' => 'Invoice sent by '.($this->creator?->name ?? 'staff'),
            default => $this->source,
        };
    }

    private static function offsetLabel(string $offset): string
    {
        return str_starts_with($offset, 'instalment-') ? 'instalment date' : ($offset === 'due' ? 'due date' : $offset.' '.\Illuminate\Support\Str::plural('day', (int) $offset).' before');
    }
}
