<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\MarketingConsent;
use App\Models\MarketingSuppression;
use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * Marketing permission per channel (CRM §19, §24 / CASL).
 *  - Promotions need an explicit opt-in on that channel; a booking alone never opts anyone in, and neither does
 *    coming through a partner.
 *  - Every change goes through set(), which keeps the history (source, time, who, IP).
 *  - The do-not-contact list beats any opt-in.
 *  - Booking and trip messages (confirmations, reminders) are service messages and are not affected.
 */
class Consent
{
    private const COLUMNS = ['email' => 'marketing_opt_in', 'sms' => 'sms_opt_in', 'whatsapp' => 'whatsapp_opt_in'];

    public static function has(Customer $customer, string $channel): bool
    {
        return (bool) $customer->{self::COLUMNS[$channel]};
    }

    /** Change one channel; does nothing when it is already in that state. Returns true if it changed. */
    public static function set(Customer $customer, string $channel, bool $granted, string $source, ?User $by = null, ?string $ip = null, string $purpose = 'promotions'): bool
    {
        $column = self::COLUMNS[$channel];
        if ((bool) $customer->{$column} === $granted) {
            return false;
        }
        $values = [$column => $granted];
        if ($channel === 'email') {
            $values += ['marketing_opt_in_at' => now(), 'marketing_opt_in_source' => mb_substr($source, 0, 190)];
        }
        $customer->forceFill($values)->saveQuietly();
        MarketingConsent::create(['customer_id' => $customer->id, 'channel' => $channel, 'status' => $granted ? 'granted' : 'withdrawn', 'purpose' => $purpose, 'source' => mb_substr($source, 0, 190), 'ip' => $ip, 'user_id' => $by?->id]);
        Activity::record($granted ? 'marketing_consent_granted' : 'marketing_consent_withdrawn', $customer, ['channel' => MarketingConsent::CHANNELS[$channel], 'source' => $source]);

        return true;
    }

    /**
     * The person asked for promotions to stop. Email is stopped for the whole address: every customer record that uses
     * it, and the record this one was merged into. (Someone else may later opt in again on their own form.)
     * Returns true if anything changed.
     */
    public static function stop(Customer $customer, string $channel, string $source, ?User $by = null, ?string $ip = null): bool
    {
        $records = collect([$customer]);
        for ($next = $customer; $next?->merged_into_id && $records->count() < 10;) {
            $next = Customer::withoutGlobalScopes()->find($next->merged_into_id);
            $records->push($next);
        }
        $records = $records->filter();
        if ($channel === 'email' && ($emails = $records->pluck('email')->filter()->map(fn ($e) => mb_strtolower(trim($e)))->unique()->values())->isNotEmpty()) {
            $records = $records->concat(Customer::withoutGlobalScopes()->whereIn('email', $emails)->get());
        }
        $changed = false;
        foreach ($records->unique('id') as $record) {
            $changed = self::set($record, $channel, false, $source, $by, $ip) || $changed;
        }

        return $changed;
    }

    public static function normalize(string $value): array
    {
        $value = trim($value);

        return str_contains($value, '@') ? ['email', mb_strtolower($value)] : ['phone', preg_replace('/\D+/', '', $value)];
    }

    public static function suppressed(?string $email, ?string $phone = null): bool
    {
        $values = array_filter([$email ? mb_strtolower(trim($email)) : null, $phone ? preg_replace('/\D+/', '', $phone) : null]);

        return $values && MarketingSuppression::whereIn('value', $values)->exists();
    }

    /**
     * This person took their email permission back (or is on the do-not-contact list) and has not opted in again
     * since. Looks at every record with the address, archived ones too: a list import must never undo it.
     */
    public static function withdrewEmail(?string $email, ?Customer $customer = null): bool
    {
        $email = mb_strtolower(trim((string) $email));
        $ids = $email !== '' ? Customer::withoutGlobalScopes()->where('email', $email)->pluck('id') : collect();
        if ($customer) {
            $ids->push($customer->id);
        }
        $last = $ids->isEmpty() ? null : MarketingConsent::whereIn('customer_id', $ids->unique())->where('channel', 'email')->latest('id')->value('status');

        return $last === 'withdrawn' || self::suppressed($email ?: $customer?->email);
    }

    /** Why this customer cannot get promotions on this channel (null = they can). */
    public static function blocked(Customer $customer, string $channel = 'email'): ?string
    {
        return match (true) {
            (bool) $customer->merged_into_id || (bool) $customer->deleted_at => 'Merged or archived',
            (bool) $customer->status?->blocks_marketing => 'Status “'.$customer->status->name.'” blocks marketing',
            !self::has($customer, $channel) => 'No '.MarketingConsent::CHANNELS[$channel].' opt-in',
            $channel === 'email' && !filter_var($customer->email, FILTER_VALIDATE_EMAIL) => 'No valid email',
            $channel !== 'email' && !($customer->whatsapp ?: $customer->phone) => 'No phone number',
            self::suppressed($customer->email, $channel === 'email' ? null : ($customer->whatsapp ?: $customer->phone)) => 'On the do-not-contact list',
            (bool) $customer->messages_paused_at => 'Messages paused',
            default => null,
        };
    }

    /** A permanent, signed unsubscribe link (no login, no personal data readable in it). */
    public static function unsubscribeUrl(Customer $customer): string
    {
        return URL::signedRoute('front.unsubscribe', ['customer' => $customer->id]);
    }
}
