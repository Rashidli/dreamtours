<?php

namespace App\Jobs;

use App\Mail\TemplatedMessage;
use App\Models\Message;
use App\Support\Activity;
use App\Support\Consent;
use App\Support\Alerts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Sends one logged message. Temporary failures are retried (3 tries, waiting longer each time);
 * after the last try the message is marked failed with the reason, and staff can resend it.
 */
class SendMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(public int $messageId) {}

    public function handle(): void
    {
        $message = Message::find($this->messageId);
        if (!$message || !in_array($message->status, ['queued', 'failed'], true)) {
            return; // already sent, or cancelled meanwhile
        }
        // Campaigns can take hours to go out: whoever unsubscribed (or was blocked) meanwhile is skipped (CASL).
        if (str_starts_with($message->source, 'campaign:') && $message->customer && ($why = Consent::blocked($message->customer, 'email'))) {
            $message->forceFill(['status' => 'cancelled', 'failure_reason' => 'Not sent: '.$why.' at the time of sending.'])->save();

            return;
        }
        $message->forceFill(['attempts' => $message->attempts + 1])->save();
        Mail::to($message->recipient, $message->recipient_name)->send(new TemplatedMessage($message));
        $mailer = config('mail.default');
        $message->forceFill([
            'status' => 'sent',
            'sent_at' => now(),
            'provider' => $mailer,
            'failure_reason' => $mailer === 'log' ? 'Email sending is not connected yet: the message was written to the server log, not delivered.' : null,
        ])->save();
    }

    /** After the last try: mark it failed, note it on the booking, and alert the office (CRM §13–§14 "show exceptions"). */
    public function failed(\Throwable $e): void
    {
        $message = Message::with('booking')->find($this->messageId);
        if (!$message) {
            return;
        }
        $message->forceFill(['status' => 'failed', 'failed_at' => now(), 'failure_reason' => mb_substr($e->getMessage(), 0, 500)])->save();
        Activity::record('email_failed', $message->booking, ['to' => $message->recipient, 'subject' => $message->subject, 'error' => mb_substr($e->getMessage(), 0, 200)]);
        Alerts::raise('email_failed', 'message-failed:'.$message->id, 'Message not delivered: '.$message->recipient, $message->subject, route('messages.index', ['status' => 'failed']), $message->booking);
    }
}
