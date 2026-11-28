<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\CustomerStatus;
use App\Models\CustomerTag;
use App\Models\Partner;
use App\Models\Segment;
use App\Models\Tour;
use App\Models\TourCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Audience segments (CRM §19): rules over customer data and behaviour, combined with AND (all) or OR (any).
 * A rule is {field, op, value}. Every rule becomes SQL, so counts are exact and fast.
 *
 * "Booked" always means a booking for a trip date that is not cancelled. Spending = net collected (paid − refunds).
 * Who in a segment may actually receive a campaign is decided separately (Consent::blocked): consent per channel,
 * a valid address, not on the do-not-contact list.
 */
class Segments
{
    /** field => [label, input type, operators] — the builder shows these. */
    public const FIELDS = [
        'signup_date' => ['Became a customer', 'date', ['after' => 'on or after', 'before' => 'on or before']],
        'new_customer' => ['New customer', 'days', ['in_last_days' => 'within the last … days']],
        'birthday_month' => ['Birthday month', 'month', ['is' => 'is']],
        'city' => ['City', 'text', ['is' => 'is', 'contains' => 'contains']],
        'language' => ['Language', 'text', ['is' => 'is']],
        'status' => ['Customer status (e.g. VIP)', 'status', ['is' => 'is', 'is_not' => 'is not']],
        'tag' => ['Marketing tag', 'tag', ['has' => 'has', 'has_not' => 'does not have']],
        'never_booked' => ['Has never booked a trip', 'none', ['yes' => 'yes']],
        'tours_count' => ['Number of trips booked', 'number', ['gte' => 'at least', 'lte' => 'at most']],
        'spending' => ['Total paid (CA$)', 'number', ['gte' => 'at least', 'lte' => 'at most']],
        'last_tour' => ['Last trip booked', 'tour', ['is' => 'is']],
        'any_tour' => ['Has booked the tour', 'tour', ['is' => 'is', 'is_not' => 'never']],
        'tour_category' => ['Has booked a tour in category', 'category', ['is' => 'is']],
        'last_trip_date' => ['Last trip date', 'date', ['after' => 'on or after', 'before' => 'on or before']],
        'partner' => ['Came through partner', 'partner', ['is' => 'is']],
        'source' => ['Customer source', 'source', ['is' => 'is']],
    ];

    /** Options for the select inputs. @return array<string, array<int|string, string>> */
    public static function options(): array
    {
        return [
            'month' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all(),
            'status' => CustomerStatus::orderBy('name')->pluck('name', 'id')->all(),
            'tag' => CustomerTag::whereNull('archived_at')->orderBy('name')->pluck('name', 'id')->all(),
            'tour' => Tour::with('translations')->get()->sortBy('name')->mapWithKeys(fn ($t) => [$t->id => $t->name])->all(),
            'category' => TourCategory::with('translations')->get()->sortBy('name')->mapWithKeys(fn ($c) => [$c->id => $c->name])->all(),
            'partner' => Partner::orderBy('name')->pluck('name', 'id')->all(),
            'source' => Customer::SOURCES,
        ];
    }

    /** Keep only well-formed rules (unknown fields or operators are dropped, values trimmed). */
    public static function clean(array $rules): array
    {
        return collect($rules)->map(fn ($r) => ['field' => (string) ($r['field'] ?? ''), 'op' => (string) ($r['op'] ?? ''), 'value' => is_scalar($r['value'] ?? null) ? trim((string) $r['value']) : ''])
            ->filter(fn ($r) => isset(self::FIELDS[$r['field']]) && isset(self::FIELDS[$r['field']][2][$r['op']]) && ($r['value'] !== '' || self::FIELDS[$r['field']][1] === 'none'))
            ->values()->all();
    }

    /** Customers matching the rules (live records only). */
    public static function query(array $rules, string $match = 'all'): Builder
    {
        $rules = self::clean($rules);
        $q = Customer::query()->whereNull('merged_into_id');
        if (!$rules) {
            return $q;
        }

        return $q->where(function (Builder $outer) use ($rules, $match) {
            foreach ($rules as $rule) {
                $outer->{$match === 'any' ? 'orWhere' : 'where'}(fn (Builder $q) => self::apply($q, $rule));
            }
        });
    }

    private static function live(Builder|\Illuminate\Database\Query\Builder $q): void
    {
        $q->whereNotNull('bookings.tour_departure_id')->where('bookings.status', '!=', 'cancelled');
    }

    private static function apply(Builder $q, array $rule): void
    {
        ['field' => $field, 'op' => $op, 'value' => $v] = $rule;
        $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
        $day = fn (string $d, bool $end) => ($end ? \Illuminate\Support\Carbon::parse($d, $tz)->endOfDay() : \Illuminate\Support\Carbon::parse($d, $tz)->startOfDay())->utc();
        $booked = fn (Builder $q, callable $extra = null, bool $not = false) => $q->{$not ? 'whereDoesntHave' : 'whereHas'}('bookings', function ($b) use ($extra) {
            self::live($b);
            if ($extra) {
                $extra($b);
            }
        });
        $lastTour = '(select b.tour_id from bookings b where b.customer_id = customers.id and b.tour_departure_id is not null and b.status <> \'cancelled\' order by b.created_at desc, b.id desc limit 1)';
        $lastTrip = '(select max(d.departs_at) from bookings b join tour_departures d on d.id = b.tour_departure_id where b.customer_id = customers.id and b.status <> \'cancelled\')';
        $count = '(select count(*) from bookings b where b.customer_id = customers.id and b.tour_departure_id is not null and b.status <> \'cancelled\')';
        $paid = '(select coalesce(sum(b.amount_paid), 0) from bookings b where b.customer_id = customers.id)';

        match ($field) {
            'signup_date' => $q->where('customers.created_at', $op === 'after' ? '>=' : '<=', $day($v, $op !== 'after')),
            'new_customer' => $q->where('customers.created_at', '>=', now()->subDays(max(1, (int) $v))),
            'birthday_month' => $q->whereNotNull('date_of_birth')->whereMonth('date_of_birth', (int) $v),
            'city' => $op === 'contains' ? $q->where('city', 'like', '%'.$v.'%') : $q->where('city', $v),
            'language' => $q->where('language', $v),
            'status' => $op === 'is_not' ? $q->where(fn ($w) => $w->whereNull('customer_status_id')->orWhere('customer_status_id', '!=', (int) $v)) : $q->where('customer_status_id', (int) $v),
            'tag' => $q->{$op === 'has_not' ? 'whereDoesntHave' : 'whereHas'}('tags', fn ($t) => $t->whereKey((int) $v)),
            'never_booked' => $booked($q, null, true),
            'tours_count' => $q->whereRaw($count.($op === 'gte' ? ' >= ?' : ' <= ?'), [(int) $v]),
            'spending' => $q->whereRaw($paid.($op === 'gte' ? ' >= ?' : ' <= ?'), [Money::of($v)]),
            'last_tour' => $q->whereRaw($lastTour.' = ?', [(int) $v]),
            'any_tour' => $booked($q, fn ($b) => $b->where('bookings.tour_id', (int) $v), $op === 'is_not'),
            'tour_category' => $booked($q, fn ($b) => $b->whereIn('bookings.tour_id', DB::table('tour_category')->where('tour_category_id', (int) $v)->select('tour_id'))),
            'last_trip_date' => $q->whereRaw($lastTrip.($op === 'after' ? ' >= ?' : ' <= ?'), [$day($v, $op !== 'after')]),
            'partner' => $q->where('partner_id', (int) $v),
            'source' => $q->where('source', $v),
        };
    }

    /**
     * Who is in the segment and who of them may get a campaign on $channel.
     *
     * @return array{total: int, eligible: int, blocked: array<string, int>}
     */
    public static function audience(array $rules, string $match, string $channel = 'email'): array
    {
        $total = self::query($rules, $match)->count();
        $eligible = self::eligibleQuery($rules, $match, $channel)->count();
        $noConsent = self::query($rules, $match)->where(self::column($channel), false)->count();

        return ['total' => $total, 'eligible' => $eligible, 'blocked' => array_filter([
            'No opt-in for this channel' => $noConsent,
            'No address, do-not-contact or paused' => max(0, $total - $eligible - $noConsent),
        ])];
    }

    /** The segment minus everyone who may not get promotions on this channel (all in SQL). */
    public static function eligibleQuery(array $rules, string $match, string $channel = 'email'): Builder
    {
        $q = self::query($rules, $match)->whereNull('customers.deleted_at')->whereNull('messages_paused_at')->where(self::column($channel), true);
        // A status such as "Do Not Contact" blocks every promotion, whatever the opt-in says.
        $q->where(fn ($w) => $w->whereNull('customer_status_id')->orWhereNotIn('customer_status_id', DB::table('customer_statuses')->where('blocks_marketing', true)->select('id')));
        if ($channel === 'email') {
            $q->where('email', 'like', '%_@_%._%')->whereNotIn(DB::raw('lower(email)'), DB::table('marketing_suppressions')->where('kind', 'email')->select('value'));
        } else {
            $q->where(fn ($w) => $w->whereNotNull('whatsapp')->orWhereNotNull('phone'))
                ->whereNotIn(DB::raw("regexp_replace(coalesce(whatsapp, phone), '[^0-9]', '')"), DB::table('marketing_suppressions')->where('kind', 'phone')->select('value'));
        }

        return $q;
    }

    private static function column(string $channel): string
    {
        return ['email' => 'marketing_opt_in', 'sms' => 'sms_opt_in', 'whatsapp' => 'whatsapp_opt_in'][$channel];
    }

    /** "Birthday month is March AND Number of trips booked at least 2" — for lists. */
    public static function describe(Segment $segment): string
    {
        $opts = self::options();
        $parts = collect(self::clean($segment->rules ?? []))->map(function ($r) use ($opts) {
            [$label, $type, $ops] = self::FIELDS[$r['field']];
            $value = isset($opts[$type]) ? ($opts[$type][$r['value']] ?? $r['value']) : $r['value'];

            return trim($label.' '.$ops[$r['op']].' '.($type === 'none' ? '' : $value));
        });

        return $parts->isEmpty() ? 'Everyone' : $parts->implode($segment->match === 'any' ? ' OR ' : ' AND ');
    }
}
