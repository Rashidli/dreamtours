<?php

namespace App\Mail;

use App\Mail\Concerns\RetriesDelivery;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Staff digest of dashboard alerts (Dashboard Settings › Alerts, rules with "Email notification" on). */
class DashboardAlertsDigest extends Mailable implements ShouldQueue
{
    use Queueable, RetriesDelivery;

    /** @var list<array{rule: string, priority: string, items: list<array{label: string, message: string, url: ?string}>}> */
    public array $groups;

    public int $total;

    /** @param list<array{rule: \App\Models\DashboardAlertRule, events: \Illuminate\Support\Collection}> $groups */
    public function __construct(public User $user, array $groups)
    {
        // Plain arrays only: the job must not depend on rows that may resolve before it is sent.
        $this->groups = collect($groups)->map(fn ($g) => [
            'rule' => $g['rule']->name,
            'priority' => \App\Support\DashboardStudio\AlertEngine::PRIORITIES[$g['rule']->priority] ?? $g['rule']->priority,
            'items' => $g['events']->take(20)->map(fn ($e) => ['label' => $e->label, 'message' => $e->message, 'url' => $e->url])->values()->all(),
            'more' => max(0, $g['events']->count() - 20),
        ])->values()->all();
        $this->total = (int) collect($groups)->sum(fn ($g) => $g['events']->count());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'DreamTour CRM: '.$this->total.' '.str('item')->plural($this->total).' need attention');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.dashboard-alerts');
    }
}
