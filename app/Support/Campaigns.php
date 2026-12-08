<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Email campaigns (CRM §19).
 *
 *  - Audience = the segment's people who may get email promotions right now (Segments::eligibleQuery):
 *    opted in, valid address, not on do-not-contact, not blocked by status or paused. Checked again at sending.
 *  - Every email ends with who it is from and a personal unsubscribe link (CASL) — added here, not editable.
 *  - Sends are spread out: Settings campaign_rate_per_minute (default 60).
 *  - Each person gets a campaign once (dedupe key campaign:{id}:{customer}).
 *  - Results: messages by status; bookings and revenue from recipients in the 30 days after the start
 *    ("possible result": the same people booking soon after — not proof the email caused it).
 *    Opens and clicks are not tracked: they are unreliable with modern mail apps.
 */
class Campaigns
{
    public const ATTRIBUTION_DAYS = 30;

    public const VARIABLES = [
        'First Name' => 'Customer first name',
        'Customer Name' => 'Customer full name',
        'Upcoming Tours' => 'The next 5 open tours with date, price and link',
        'Website' => 'dreamtourpa.com',
        'DreamTour Phone' => 'Office phone',
        'DreamTour Email' => 'Office email',
        'DreamTour WhatsApp' => 'Office WhatsApp',
    ];

    /** The next 5 open public tours, one line each (worked out once per send, never cached across sends). */
    public static function upcoming(): string
    {
        return Tour::with(['translations', 'departures' => fn ($q) => $q->where('departs_at', '>', \App\Support\TripTime::now())->orderBy('departs_at')])
            ->where('status', 'published')->where('is_private', false)->get()
            ->map(fn ($t) => ['tour' => $t, 'next' => $t->departures->first(fn ($d) => $d->is_bookable)])
            ->filter(fn ($r) => $r['next'])->sortBy(fn ($r) => $r['next']->departs_at)->take(5)
            ->map(fn ($r) => '• '.$r['tour']->name.' — '.$r['next']->departs_at->format('D, M j').' — from '.money($r['next']->price, $r['next']->currency).': '.route('front.tours.show', $r['tour']->slug))
            ->implode("\n");
    }

    /** @return array<string, string> */
    public static function variables(?Customer $customer, ?string $upcoming = null): array
    {
        return [
            'First Name' => (string) ($customer?->first_name ?: 'there'),
            'Customer Name' => trim(($customer?->first_name ?? '').' '.($customer?->last_name ?? '')) ?: 'Traveller',
            'Upcoming Tours' => $upcoming ?? self::upcoming(),
            'Website' => url('/'),
            'DreamTour Phone' => (string) setting('phone'),
            'DreamTour Email' => (string) setting('email'),
            'DreamTour WhatsApp' => (string) setting('whatsapp'),
        ];
    }

    public static function unknownVariables(?string $text): array
    {
        preg_match_all('/\{([^{}]{1,60})\}/', (string) $text, $m);

        return array_values(array_unique(array_diff($m[1], array_keys(self::VARIABLES))));
    }

    /** Sender identification and the personal unsubscribe link (CASL). */
    public static function footer(?Customer $customer): string
    {
        $parts = array_filter([setting('site_name', 'DreamTour'), setting('address'), setting('phone'), setting('email')]);

        return "\n\n—\nYou are receiving this because you agreed to hear about ".setting('site_name', 'DreamTour')." trips and offers.\n"
            .'Unsubscribe: '.($customer ? Consent::unsubscribeUrl($customer) : '(personal link)')."\n"
            .implode(' · ', $parts);
    }

    /** @return array{0: string, 1: string} subject and body as this person gets them */
    public static function render(Campaign $campaign, ?Customer $customer, ?string $upcoming = null): array
    {
        $vars = self::variables($customer, $upcoming);

        return [Messages::render($campaign->subject, $vars), Messages::render($campaign->body, $vars).self::footer($customer)];
    }

    public static function rate(): int
    {
        return max(1, min(600, (int) setting('campaign_rate_per_minute', 60)));
    }

    /** Problems that stop sending (null = ready). */
    public static function problem(Campaign $campaign): ?string
    {
        return match (true) {
            !$campaign->segment => 'Choose a segment.',
            blank($campaign->subject) || blank($campaign->body) => 'Write a subject and a message.',
            (bool) self::unknownVariables($campaign->subject.' '.$campaign->body) => 'Unknown detail: {'.implode('}, {', self::unknownVariables($campaign->subject.' '.$campaign->body)).'}.',
            default => null,
        };
    }

    /** Queue the campaign to everyone who may get it now. Returns how many were queued. */
    public static function start(Campaign $campaign, User $by): int
    {
        return DB::transaction(function () use ($campaign, $by) {
            $campaign = Campaign::with('segment')->lockForUpdate()->findOrFail($campaign->id);
            if (!in_array($campaign->status, ['draft', 'scheduled'], true) || self::problem($campaign)) {
                return 0;
            }
            $rules = $campaign->segment->rules ?? [];
            $match = $campaign->segment->match;
            $rate = self::rate();
            $upcoming = self::upcoming();
            $n = 0;
            Segments::eligibleQuery($rules, $match, 'email')->orderBy('customers.id')->chunkById(500, function ($customers) use ($campaign, $by, $rate, $upcoming, &$n) {
                foreach ($customers as $customer) {
                    [$subject, $body] = self::render($campaign, $customer, $upcoming);
                    if (Messages::queueTo($customer->email, trim($customer->first_name.' '.$customer->last_name), $subject, $body, 'campaign:'.$campaign->id, $by, $customer, 'campaign:'.$campaign->id.':'.$customer->id, intdiv($n, $rate) * 60)) {
                        $n++;
                    }
                }
            }, 'customers.id', 'id');
            $campaign->forceFill(['status' => 'sending', 'started_at' => now(), 'audience_count' => $n, 'rate_per_minute' => $rate, 'segment_snapshot' => ['match' => $match, 'rules' => $rules, 'name' => $campaign->segment->name], 'sent_by' => $by->id])->save();
            Activity::record('campaign_started', $campaign, ['recipients' => $n]);

            return $n;
        });
    }

    /** Stop: everything not sent yet is cancelled. */
    public static function cancel(Campaign $campaign, User $by): int
    {
        $n = Message::where('source', 'campaign:'.$campaign->id)->where('status', 'queued')->update(['status' => 'cancelled', 'failure_reason' => 'Campaign stopped by '.$by->name]);
        $campaign->forceFill(['status' => 'cancelled'])->save();
        Activity::record('campaign_cancelled', $campaign, ['not sent' => $n]);

        return $n;
    }

    /** The campaign as one sample person would get it, sent to a staff address (not counted in results). */
    public static function sendTest(Campaign $campaign, User $by, string $to): ?Message
    {
        $sample = $campaign->segment ? Segments::eligibleQuery($campaign->segment->rules ?? [], $campaign->segment->match)->first() : null;
        [$subject, $body] = self::render($campaign, $sample);

        return Messages::queueTo($to, $by->name, '[Test] '.$subject, $body, 'campaign_test:'.$campaign->id, $by);
    }

    /** Results for the dashboard. */
    public static function stats(Campaign $campaign): array
    {
        $byStatus = Message::where('source', 'campaign:'.$campaign->id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        if ($campaign->status === 'sending' && !($byStatus['queued'] ?? 0)) {
            $campaign->forceFill(['status' => 'sent'])->save(); // everything has been tried
        }
        $result = ['bookings' => 0, 'revenue' => '0.00', 'unsubscribed' => 0];
        if ($campaign->started_at) {
            $recipients = Message::where('source', 'campaign:'.$campaign->id)->whereIn('status', ['sent', 'delivered', 'read'])->whereNotNull('customer_id')->select('customer_id');
            $row = Booking::whereIn('customer_id', $recipients)->where('status', '!=', 'cancelled')->whereNotNull('tour_departure_id')
                ->whereBetween('created_at', [$campaign->started_at, $campaign->started_at->copy()->addDays(self::ATTRIBUTION_DAYS)])
                ->selectRaw('count(*) n, coalesce(sum(total_amount - discount_amount), 0) revenue')->first();
            $result = ['bookings' => (int) $row->n, 'revenue' => Money::of($row->revenue)];
            // Sprint note 53: people who unsubscribed from email after receiving it (same window as bookings).
            $result['unsubscribed'] = \App\Models\MarketingConsent::whereIn('customer_id', $recipients)->where('channel', 'email')->where('status', 'withdrawn')
                ->whereBetween('created_at', [$campaign->started_at, $campaign->started_at->copy()->addDays(self::ATTRIBUTION_DAYS)])->distinct()->count('customer_id');
        }
        $sent = (int) (($byStatus['sent'] ?? 0) + ($byStatus['delivered'] ?? 0) + ($byStatus['read'] ?? 0));
        $delivered = (int) (($byStatus['delivered'] ?? 0) + ($byStatus['read'] ?? 0));
        // Delivery reports only exist once the mail provider sends them back; until then "delivered" is unknown, not zero.
        $result['delivered'] = $delivered > 0 ? $delivered : null;
        $result['read'] = ($byStatus['read'] ?? 0) > 0 ? (int) $byStatus['read'] : null;
        $result['conversion'] = $sent > 0 ? round(($result['bookings'] ?? 0) / $sent * 100, 1) : null;
        $result['failure_reasons'] = Message::where('source', 'campaign:'.$campaign->id)->whereIn('status', ['failed', 'cancelled'])
            ->selectRaw("coalesce(nullif(failure_reason, ''), status) reason, count(*) n")->groupBy('reason')->orderByDesc('n')->limit(8)->pluck('n', 'reason')->all();

        return [
            'audience' => $campaign->audience_count,
            'queued' => (int) ($byStatus['queued'] ?? 0),
            'sent' => (int) (($byStatus['sent'] ?? 0) + ($byStatus['delivered'] ?? 0) + ($byStatus['read'] ?? 0)),
            'failed' => (int) ($byStatus['failed'] ?? 0),
            'cancelled' => (int) ($byStatus['cancelled'] ?? 0),
        ] + $result;
    }

    /** Scheduled campaigns whose time has come (run every minute). */
    public static function dispatchDue(): int
    {
        $n = 0;
        foreach (Campaign::where('status', 'scheduled')->where('scheduled_at', '<=', now())->get() as $campaign) {
            $by = User::find($campaign->sent_by ?? $campaign->updated_by ?? $campaign->created_by);
            if ($by) {
                $n += self::start($campaign, $by);
            }
        }

        return $n;
    }
}
