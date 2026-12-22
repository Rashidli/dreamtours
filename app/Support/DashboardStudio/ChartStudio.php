<?php

namespace App\Support\DashboardStudio;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Lead;
use App\Models\Tour;
use App\Support\Finance;
use App\Support\TripTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Statistics & Charts (guide step 6). A chart is a dashboard widget (type custom_chart) whose definition lives in
 * its filters.chart: source, up to three metrics of one unit, a grouping and a chart type. The server returns
 * labels + series; the page draws them (SVG). Every source reads through the dashboard's own scoped queries,
 * so category / departure filters, partner and region scopes and the role matrix all apply.
 */
class ChartStudio extends Metrics
{
    public const TYPES = ['bar' => 'Bar', 'stacked_bar' => 'Stacked bar', 'hbar' => 'Horizontal bar', 'line' => 'Line', 'area' => 'Area', 'pie' => 'Pie', 'donut' => 'Donut'];

    public const GROUPS = [
        'day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'category' => 'Trip category', 'destination' => 'Destination', 'tour' => 'Tour',
        'staff' => 'Staff member', 'partner' => 'Partner', 'status' => 'Booking status', 'method' => 'Payment method', 'source' => 'Lead source',
        'departure' => 'Departure', 'expense_category' => 'Expense category', 'total' => 'Total (no grouping)',
    ];

    /** source => [label, note, metrics [key => [label, unit, domain]], groups] */
    public const SOURCES = [
        'bookings' => ['Bookings', 'By booking date', [
            'count' => ['Bookings', 'count', 'bookings'], 'passengers' => ['Passengers', 'count', 'bookings'],
            'value' => ['Sales value', 'money', 'revenue'], 'avg_value' => ['Average booking value', 'money', 'revenue'],
            'cancelled' => ['Cancellations', 'count', 'bookings'], 'cancel_rate' => ['Cancellation rate', 'percent', 'bookings'],
        ], ['day', 'week', 'month', 'category', 'destination', 'tour', 'staff', 'partner', 'status', 'total']],
        'payments' => ['Payments', 'By payment date, confirmed only', [
            'received' => ['Payments received', 'money', 'payments'], 'count' => ['Number of payments', 'count', 'payments'], 'refunds' => ['Refunds', 'money', 'payments'],
        ], ['day', 'week', 'month', 'method', 'category', 'tour', 'total']],
        'leads' => ['Leads', 'By date received', [
            'count' => ['Leads', 'count', 'marketing'], 'converted' => ['Converted leads', 'count', 'marketing'], 'conversion_rate' => ['Conversion rate', 'percent', 'marketing'],
        ], ['day', 'week', 'month', 'source', 'category', 'tour', 'staff', 'total']],
        'occupancy' => ['Occupancy', 'Departures leaving in the period', [
            'occupancy' => ['Occupancy', 'percent', 'bookings'], 'seats_taken' => ['Seats taken', 'count', 'bookings'], 'seats_left' => ['Seats left', 'count', 'bookings'],
        ], ['departure', 'tour', 'category', 'month', 'week']],
        'expenses' => ['Expenses', 'Approved, by date spent', [
            'total' => ['Expenses', 'money', 'expenses'], 'count' => ['Number of expenses', 'count', 'expenses'],
        ], ['day', 'week', 'month', 'expense_category', 'tour', 'total']],
        'finance' => ['Trip finance', 'Departures leaving in the period', [
            'revenue' => ['Sales', 'money', 'revenue'], 'expenses' => ['Trip costs', 'money', 'expenses'], 'profit' => ['Profit', 'money', 'profit'],
            'collected' => ['Received', 'money', 'payments'], 'outstanding' => ['Outstanding', 'money', 'payments'],
        ], ['month', 'week', 'tour', 'category', 'departure', 'total']],
        'forecast' => ['Payment forecast', 'Payments due in the next N days (set Days ahead)', [
            'due_balances' => ['Balances due', 'money', 'payments'], 'due_instalments' => ['Instalments due', 'money', 'payments'],
        ], ['day', 'week', 'total']],
        'marketing' => ['Advertising', 'Ads expenses and the sales from paid leads', [
            'ad_spend' => ['Advertising spend', 'money', 'expenses'], 'attributed_revenue' => ['Sales from paid leads', 'money', 'revenue'],
        ], ['month', 'week', 'total']],
    ];

    /** The guide's 12 recommended charts. [name, config, width, date range] */
    public const TEMPLATES = [
        'tpl_revenue_expenses' => ['Monthly revenue & expenses', ['source' => 'finance', 'metrics' => ['revenue', 'expenses'], 'group' => 'month', 'type' => 'bar'], 'w-xl', 'this_year'],
        'tpl_booking_growth' => ['Booking volume growth', ['source' => 'bookings', 'metrics' => ['count'], 'group' => 'month', 'type' => 'line', 'compare_year' => true], 'w-lg', 'this_year'],
        'tpl_profitable_tours' => ['Most profitable tours', ['source' => 'finance', 'metrics' => ['profit'], 'group' => 'tour', 'type' => 'bar', 'limit' => 10], 'w-lg', 'this_year'],
        'tpl_leads_channel' => ['Leads by channel', ['source' => 'leads', 'metrics' => ['count'], 'group' => 'source', 'type' => 'donut'], 'w-md', 'this_year'],
        'tpl_fleet_occupancy' => ['Occupancy by departure', ['source' => 'occupancy', 'metrics' => ['occupancy'], 'group' => 'departure', 'type' => 'bar', 'threshold' => 60, 'limit' => 15], 'w-xl', 'next_30_days'],
        'tpl_collection_forecast' => ['30-day payment forecast', ['source' => 'forecast', 'metrics' => ['due_balances', 'due_instalments'], 'group' => 'week', 'type' => 'stacked_bar', 'days' => 30], 'w-lg', 'default'],
        'tpl_sales_by_agent' => ['Sales by staff member', ['source' => 'bookings', 'metrics' => ['value'], 'group' => 'staff', 'type' => 'hbar'], 'w-md', 'this_year'],
        'tpl_partner_sales' => ['Sales by partner', ['source' => 'bookings', 'metrics' => ['value'], 'group' => 'partner', 'type' => 'bar'], 'w-md', 'this_year'],
        'tpl_category_bookings' => ['Bookings by trip category', ['source' => 'bookings', 'metrics' => ['count'], 'group' => 'category', 'type' => 'pie'], 'w-md', 'this_year'],
        'tpl_received_outstanding' => ['Received vs outstanding', ['source' => 'finance', 'metrics' => ['collected', 'outstanding'], 'group' => 'total', 'type' => 'donut'], 'w-md', 'this_year'],
        'tpl_ads_vs_revenue' => ['Advertising spend vs sales from ads', ['source' => 'marketing', 'metrics' => ['ad_spend', 'attributed_revenue'], 'group' => 'month', 'type' => 'line'], 'w-lg', 'this_year'],
        'tpl_cancellation_rate' => ['Cancellation rate by month', ['source' => 'bookings', 'metrics' => ['cancel_rate'], 'group' => 'month', 'type' => 'line'], 'w-lg', 'this_year'],
    ];

    private const MAX_BUCKETS = 120;
    private const MAX_CATEGORIES = 15;

    // ── Definition ───────────────────────────────────────────────────────────────────────────

    /** A safe chart definition from anything the browser sent. */
    public static function clean(mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $source = array_key_exists($in['source'] ?? '', self::SOURCES) ? $in['source'] : 'bookings';
        [, , $metrics, $groups] = self::SOURCES[$source];
        $picked = array_values(array_unique(array_filter((array) ($in['metrics'] ?? []), fn ($m) => is_string($m) && isset($metrics[$m]))));
        $picked = $picked ?: [array_key_first($metrics)];
        $unit = $metrics[$picked[0]][1];
        $picked = array_slice(array_values(array_filter($picked, fn ($m) => $metrics[$m][1] === $unit)), 0, 3); // one axis: one unit
        $type = array_key_exists($in['type'] ?? '', self::TYPES) ? $in['type'] : 'bar';
        $group = in_array($in['group'] ?? '', $groups, true) ? $in['group'] : $groups[0];
        if (in_array($type, ['pie', 'donut'], true) && $group !== 'total') {
            $picked = array_slice($picked, 0, 1); // a pie shows the shares of one measure; ungrouped, each measure is a slice
        }

        return array_filter([
            'source' => $source, 'metrics' => $picked, 'group' => $group, 'type' => $type,
            'status' => in_array($in['status'] ?? '', ['all', 'active', 'confirmed', 'cancelled'], true) ? $in['status'] : 'all',
            'limit' => isset($in['limit']) && is_numeric($in['limit']) ? max(3, min(30, (int) $in['limit'])) : null,
            'threshold' => isset($in['threshold']) && is_numeric($in['threshold']) && $in['threshold'] !== '' ? max(0, min(100000, (float) $in['threshold'])) : null,
            'days' => isset($in['days']) && is_numeric($in['days']) ? max(1, min(365, (int) $in['days'])) : null,
            'show_values' => !empty($in['show_values']), 'show_percent' => !empty($in['show_percent']), 'show_legend' => !array_key_exists('show_legend', $in) || !empty($in['show_legend']),
            // A second line for the same months a year earlier: one measure over time, lines / areas / bars.
            'compare_year' => !empty($in['compare_year']) && count($picked) === 1 && in_array($group, ['day', 'week', 'month'], true) && in_array($type, ['line', 'area', 'bar'], true) && $source !== 'forecast',
        ], fn ($v) => $v !== null);
    }

    /** Every access domain the chart needs: a person sees it only with all of them. */
    public static function domains(array $cfg): array
    {
        $cfg = self::clean($cfg);
        $metrics = self::SOURCES[$cfg['source']][2];

        return array_values(array_unique(array_map(fn ($m) => $metrics[$m][2], $cfg['metrics'])));
    }

    public static function allowed(\App\Models\User $user, array $cfg): bool
    {
        foreach (self::domains($cfg) as $d) {
            if (!Access::can($user, $d)) {
                return false;
            }
        }

        return true;
    }

    // ── Evaluation ───────────────────────────────────────────────────────────────────────────

    public static function build(Context $c): array
    {
        self::$categoryOf = [];
        self::$destinationOf = [];
        $cfg = self::clean($c->option('chart', []));
        $metrics = self::SOURCES[$cfg['source']][2];
        $facts = match ($cfg['source']) {
            'bookings' => self::bookingFacts($c, $cfg),
            'payments' => self::paymentFacts($c),
            'leads' => self::leadFacts($c),
            'occupancy' => self::occupancyFacts($c),
            'expenses' => self::expenseFacts($c),
            'finance' => self::financeFacts($c),
            'forecast' => self::forecastFacts($c, $cfg),
            'marketing' => self::marketingFacts($c),
        };
        $group = $cfg['group'];
        $note = null;
        $timeGroup = in_array($group, ['day', 'week', 'month'], true);
        if ($timeGroup) {
            [$from, $to] = self::span($c, $cfg, $facts);
            // Too many points for the period: step up to weeks / months.
            while ($group !== 'month' && self::bucketCount($from, $to, $group) > self::MAX_BUCKETS) {
                $group = $group === 'day' ? 'week' : 'month';
                $note = 'Shown by '.self::GROUPS[$group].' — too many points by '.strtolower(self::GROUPS[$cfg['group']]).' for this period';
            }
            $keys = self::buckets($from, $to, $group);
        }
        $grouped = [];
        foreach ($facts as $f) {
            $k = self::groupKey($f, $group);
            if ($k === null) {
                continue;
            }
            $grouped[$k][] = $f;
        }
        if (!$timeGroup) {
            $keys = array_keys($grouped);
        }
        $series = [];
        foreach ($cfg['metrics'] as $m) {
            $data = [];
            foreach ($keys as $k) {
                $data[] = self::aggregate($cfg['source'], $m, $grouped[$k] ?? []);
            }
            $series[] = ['key' => $m, 'label' => $metrics[$m][0], 'unit' => $metrics[$m][1], 'data' => $data];
        }
        // Categories: largest first, the top N kept.
        if (!$timeGroup && $group !== 'total' && $keys) {
            // Rows with nothing in any series are left out (a tour with no sales is not "ranked").
            $order = array_values(array_filter(array_keys($series[0]['data']), fn ($i) => $group === 'departure' || array_filter(array_map(fn ($s) => (float) ($s['data'][$i] ?? 0), $series))));
            if ($group !== 'departure') {
                usort($order, fn ($a, $b) => ($series[0]['data'][$b] ?? 0) <=> ($series[0]['data'][$a] ?? 0));
            }
            $limit = $cfg['limit'] ?? self::MAX_CATEGORIES;
            if (count($order) > $limit) {
                $note = 'Top '.$limit.' of '.count($order);
                $order = array_slice($order, 0, $limit);
            }
            $keys = array_map(fn ($i) => $keys[$i], $order);
            foreach ($series as &$s) {
                $s['data'] = array_map(fn ($i) => $s['data'][$i], $order);
            }
            unset($s);
        }
        if (!empty($cfg['compare_year']) && $timeGroup && count($series) === 1) {
            // The same buckets one year earlier, matched by position (Jan ↔ Jan).
            $p = clone $c;
            $p->from = $c->from->copy()->subYear();
            $p->to = $c->to->copy()->subYear();
            $prevFacts = match ($cfg['source']) {
                'bookings' => self::bookingFacts($p, $cfg), 'payments' => self::paymentFacts($p), 'leads' => self::leadFacts($p),
                'occupancy' => self::occupancyFacts($p), 'expenses' => self::expenseFacts($p), 'finance' => self::financeFacts($p),
                'marketing' => self::marketingFacts($p), default => [],
            };
            $prevKeys = self::buckets($from->subYear(), $to->subYear(), $group);
            $prevGrouped = [];
            foreach ($prevFacts as $f) {
                if (($k = self::groupKey($f, $group)) !== null) {
                    $prevGrouped[$k][] = $f;
                }
            }
            $m = $cfg['metrics'][0];
            $thisYear = $c->rangeKey === 'this_year';
            $series[0]['label'] = $thisYear ? 'This year' : $series[0]['label'];
            $series[] = ['key' => $m.'_last_year', 'label' => $thisYear ? 'Last year' : 'Same period last year', 'unit' => $metrics[$m][1],
                'data' => array_map(fn ($i) => isset($prevKeys[$i]) ? self::aggregate($cfg['source'], $m, $prevGrouped[$prevKeys[$i]] ?? []) : null, array_keys($keys))];
        }
        $labels = self::labels($keys, $group, $facts);
        if ($group === 'total' && in_array($cfg['type'], ['pie', 'donut'], true) && count($series) > 1) {
            // Ungrouped pie: each measure is one slice (Received vs outstanding).
            $labels = array_column($series, 'label');
            $series = [['key' => 'share', 'label' => 'Total', 'unit' => $series[0]['unit'], 'data' => array_map(fn ($x) => $x['data'][0] ?? 0, $series)]];
        }
        $unit = $series[0]['unit'];
        $first = $series[0]['data'];
        $total = in_array($unit, ['money', 'count'], true) ? round(array_sum(array_map('floatval', $first)), 2) : null;

        return [
            'value' => $total, 'unit' => 'chart', 'valueUnit' => $unit,
            'chart' => ['type' => $cfg['type'], 'labels' => $labels, 'series' => $series, 'unit' => $unit, 'group' => $group, 'threshold' => $cfg['threshold'] ?? null,
                'show_values' => $cfg['show_values'], 'show_percent' => $cfg['show_percent'], 'show_legend' => $cfg['show_legend']],
            'note' => trim(implode(' · ', array_filter([$cfg['source'] === 'forecast' ? 'Payments due in the next '.($cfg['days'] ?? 30).' days' : self::SOURCES[$cfg['source']][1], $note]))),
            // 0% is a real occupancy; for counts and money an all-zero chart has nothing to show.
            'empty' => !$labels || ($unit === 'percent'
                ? !array_filter(array_merge(...array_map(fn ($s) => $s['data'], $series)), fn ($v) => $v !== null)
                : !array_filter(array_merge(...array_map(fn ($s) => array_map(fn ($v) => (float) $v, $s['data']), $series)))),
            'period' => $cfg['source'] === 'forecast' ? 'Next '.($cfg['days'] ?? 30).' days' : null,
        ];
    }

    /** @param list<array> $facts */
    private static function aggregate(string $source, string $metric, array $facts): float|int|null
    {
        $sum = fn (string $f) => round(array_sum(array_column($facts, $f)), 2);
        $n = count($facts);

        return match ("$source.$metric") {
            'bookings.count' => count(array_filter($facts, fn ($f) => $f['status'] !== 'cancelled')),
            'bookings.passengers' => (int) array_sum(array_map(fn ($f) => $f['status'] !== 'cancelled' ? $f['pax'] : 0, $facts)),
            'bookings.value' => round(array_sum(array_map(fn ($f) => $f['status'] !== 'cancelled' ? $f['value'] : 0, $facts)), 2),
            'bookings.avg_value' => ($live = array_filter($facts, fn ($f) => $f['status'] !== 'cancelled')) ? round(array_sum(array_column($live, 'value')) / count($live), 2) : null,
            'bookings.cancelled' => count(array_filter($facts, fn ($f) => $f['status'] === 'cancelled')),
            'bookings.cancel_rate' => $n ? round(count(array_filter($facts, fn ($f) => $f['status'] === 'cancelled')) / $n * 100, 1) : null,
            'payments.received' => round(array_sum(array_map(fn ($f) => $f['kind'] === 'payment' ? $f['amount'] : 0, $facts)), 2),
            'payments.count' => count(array_filter($facts, fn ($f) => $f['kind'] === 'payment')),
            'payments.refunds' => round(array_sum(array_map(fn ($f) => $f['kind'] === 'refund' ? $f['amount'] : 0, $facts)), 2),
            'leads.count' => $n,
            'leads.converted' => count(array_filter($facts, fn ($f) => $f['won'])),
            'leads.conversion_rate' => $n ? round(count(array_filter($facts, fn ($f) => $f['won'])) / $n * 100, 1) : null,
            'occupancy.occupancy' => ($cap = array_sum(array_column($facts, 'capacity'))) ? round(array_sum(array_column($facts, 'taken')) / $cap * 100, 1) : null,
            'occupancy.seats_taken' => (int) $sum('taken'),
            'occupancy.seats_left' => (int) array_sum(array_map(fn ($f) => max(0, $f['capacity'] - $f['taken']), $facts)),
            'expenses.total' => $sum('amount'),
            'expenses.count' => $n,
            'finance.revenue' => $sum('revenue'), 'finance.expenses' => $sum('expenses'), 'finance.profit' => $sum('profit'),
            'finance.collected' => $sum('collected'), 'finance.outstanding' => $sum('outstanding'),
            'forecast.due_balances' => round(array_sum(array_map(fn ($f) => $f['plan'] ? 0 : $f['amount'], $facts)), 2),
            'forecast.due_instalments' => round(array_sum(array_map(fn ($f) => $f['plan'] ? $f['amount'] : 0, $facts)), 2),
            'marketing.ad_spend' => $sum('spend'), 'marketing.attributed_revenue' => $sum('revenue'),
            default => null,
        };
    }

    // ── Facts per source: plain rows with a Toronto date and the fields groupings need ─────────

    private static function localDate($utc): string
    {
        return CarbonImmutable::parse($utc, 'UTC')->setTimezone(TripTime::tz())->toDateString();
    }

    private static function bookingFacts(Context $c, array $cfg): array
    {
        $q = self::inRange(self::bookings($c, in_array('value', $cfg['metrics'], true) || in_array('avg_value', $cfg['metrics'], true) ? 'revenue' : 'bookings'), $c);
        match ($cfg['status'] ?? 'all') {
            'active' => $q->whereNotIn('bookings.status', ['cancelled']),
            'confirmed' => $q->whereIn('bookings.status', ['confirmed', 'completed']),
            'cancelled' => $q->where('bookings.status', 'cancelled'),
            default => null,
        };

        return $q->get(['bookings.id', 'bookings.created_at', 'bookings.tour_id', 'bookings.sold_by', 'bookings.partner_id', 'bookings.status', 'bookings.participant_count', 'bookings.total_amount', 'bookings.discount_amount'])
            ->map(fn (Booking $b) => ['date' => self::localDate($b->getRawOriginal('created_at')), 'tour' => $b->tour_id, 'staff' => $b->sold_by, 'partner' => $b->partner_id, 'status' => $b->status,
                'pax' => (int) $b->participant_count, 'value' => (float) $b->total_amount - (float) $b->discount_amount])->all();
    }

    private static function paymentFacts(Context $c): array
    {
        $rows = BookingPayment::query()->whereIn('booking_payments.kind', ['payment', 'refund'])->where('booking_payments.status', 'confirmed')
            ->whereBetween('paid_on', [$c->fromDate(), $c->toDate()])
            ->whereIn('booking_id', self::bookings($c, 'payments')->select('bookings.id'))
            ->with('booking:id,tour_id')->get(['booking_payments.id', 'booking_id', 'kind', 'method', 'amount', 'paid_on']);

        return $rows->map(fn ($p) => ['date' => (string) \Illuminate\Support\Carbon::parse($p->paid_on)->toDateString(), 'tour' => $p->booking?->tour_id, 'method' => $p->method, 'kind' => $p->kind, 'amount' => (float) $p->amount])->all();
    }

    private static function leadFacts(Context $c): array
    {
        $won = DB::table('lead_stages')->where('kind', 'won')->pluck('id')->all();

        return self::inRange(self::leads($c), $c)->get(['leads.id', 'leads.created_at', 'leads.tour_id', 'leads.source', 'leads.assigned_user_id', 'leads.booking_id', 'leads.lead_stage_id'])
            ->map(fn (Lead $l) => ['date' => self::localDate($l->getRawOriginal('created_at')), 'tour' => $l->tour_id, 'source' => $l->source ?: 'other', 'staff' => $l->assigned_user_id,
                'won' => $l->booking_id !== null || in_array($l->lead_stage_id, $won, false)])->all();
    }

    private static function occupancyFacts(Context $c): array
    {
        return self::departsIn(self::departures($c), $c)->whereNotIn('tour_departures.status', ['cancelled', 'hidden'])->where('capacity', '>', 0)
            ->with(['tour' => fn ($q) => $q->with('translations')])->orderBy('departs_at')->get()
            ->map(fn ($d) => ['date' => $d->departs_at->format('Y-m-d'), 'tour' => $d->tour_id, 'departure' => $d->id,
                'departureLabel' => self::niceName($d->tour?->name ?? 'Tour').' · '.$d->departs_at->format('M j'), 'capacity' => (int) $d->capacity, 'taken' => (int) $d->reserved_seats])->all();
    }

    private static function expenseFacts(Context $c): array
    {
        return self::expenses($c)->get(['id', 'spent_on', 'amount', 'expense_category_id', 'tour_departure_id'])->map(function ($e) {
            return ['date' => (string) $e->spent_on, 'expense_category' => $e->expense_category_id, 'departure' => $e->tour_departure_id, 'amount' => (float) $e->amount];
        })->pipe(function (Collection $rows) {
            $tours = DB::table('tour_departures')->whereIn('id', $rows->pluck('departure')->filter()->unique())->pluck('tour_id', 'id');

            return $rows->map(fn ($r) => $r + ['tour' => $tours[$r['departure']] ?? null])->all();
        });
    }

    private static function financeFacts(Context $c): array
    {
        $deps = self::departsIn(self::departures($c, 'revenue'), $c)->where('tour_departures.status', '!=', 'cancelled')->with(['tour' => fn ($q) => $q->with('translations')])->get();
        $fin = Finance::forDepartures($deps->pluck('id')->all());

        return $deps->map(function ($d) use ($fin) {
            $f = $fin[$d->id] ?? [];

            return ['date' => $d->departs_at->format('Y-m-d'), 'tour' => $d->tour_id, 'departure' => $d->id, 'departureLabel' => self::niceName($d->tour?->name ?? 'Tour').' · '.$d->departs_at->format('M j'),
                'revenue' => (float) ($f['booked'] ?? 0), 'expenses' => (float) \App\Support\Money::add($f['expenses'] ?? 0, $f['commissions'] ?? 0), 'profit' => (float) ($f['projected'] ?? 0),
                'collected' => (float) ($f['collected'] ?? 0), 'outstanding' => (float) ($f['outstanding'] ?? 0)];
        })->all();
    }

    private static function forecastFacts(Context $c, array $cfg): array
    {
        $today = TripTime::today();
        $end = now(TripTime::tz())->addDays(($cfg['days'] ?? 30) - 1)->toDateString();
        $facts = [];
        self::bookings($c, 'payments')->where('bookings.status', '!=', 'cancelled')->where('outstanding_amount', '>', 0)
            ->get(['id', 'tour_id', 'amount_paid', 'outstanding_amount', 'payment_plan', 'balance_due_date'])
            ->each(function (Booking $b) use (&$facts, $today, $end) {
                $plan = is_array($b->payment_plan) && !empty($b->payment_plan['items']);
                foreach (self::schedule($b, $today)['due'] as [$date, $amount]) {
                    if ($date >= $today && $date <= $end) {
                        $facts[] = ['date' => $date, 'tour' => $b->tour_id, 'plan' => $plan, 'amount' => (float) $amount];
                    }
                }
            });

        return $facts;
    }

    private static function marketingFacts(Context $c): array
    {
        $cat = DB::table('expense_categories')->where('key', 'marketing')->value('id');
        $spend = $cat ? DB::table('expenses')->where('status', 'approved')->where('expense_category_id', $cat)->whereBetween('spent_on', [$c->fromDate(), $c->toDate()])->get(['spent_on', 'amount'])
            ->map(fn ($e) => ['date' => (string) $e->spent_on, 'spend' => (float) $e->amount, 'revenue' => 0.0])->all() : [];
        $sales = self::inRange(self::bookings($c, 'revenue'), $c)->where('bookings.status', '!=', 'cancelled')
            ->whereExists(fn ($s) => $s->from('leads')->where(fn ($l) => $l->whereColumn('leads.booking_id', 'bookings.id')->orWhereColumn('leads.request_booking_id', 'bookings.id'))
                ->whereNull('leads.deleted_at')->where(fn ($l) => $l->whereIn('leads.source', self::PAID_SOURCES)->orWhereNotNull('leads.utm_source')))
            ->get(['bookings.created_at', 'total_amount', 'discount_amount'])
            ->map(fn ($b) => ['date' => self::localDate($b->getRawOriginal('created_at')), 'spend' => 0.0, 'revenue' => (float) $b->total_amount - (float) $b->discount_amount])->all();

        return array_merge($spend, $sales);
    }

    // ── Grouping ─────────────────────────────────────────────────────────────────────────────

    private static array $categoryOf = [];

    private static function groupKey(array $f, string $group): ?string
    {
        return match ($group) {
            'day' => $f['date'],
            'week' => CarbonImmutable::parse($f['date'])->startOfWeek()->toDateString(),
            'month' => substr($f['date'], 0, 7),
            'total' => 'total',
            'category' => ($t = $f['tour'] ?? null) ? (string) (self::primaryCategory((int) $t) ?? 'none') : 'none',
            'destination' => ($t = $f['tour'] ?? null) ? (string) (self::destinationOf((int) $t) ?? 'none') : 'none',
            'tour' => isset($f['tour']) ? (string) $f['tour'] : 'none',
            'staff' => isset($f['staff']) ? (string) $f['staff'] : 'none',
            'partner' => isset($f['partner']) ? (string) $f['partner'] : 'direct',
            'status', 'method', 'source', 'expense_category' => isset($f[$group]) ? (string) $f[$group] : 'none',
            'departure' => isset($f['departure']) ? (string) $f['departure'] : null,
            default => null,
        };
    }

    /** A tour in several categories counts once, under its first category (so pie shares add up). */
    private static function primaryCategory(int $tourId): ?int
    {
        if (!array_key_exists('__loaded', self::$categoryOf)) {
            $order = array_flip(array_column(Studio::categories(), 'id'));
            self::$categoryOf = DB::table('tour_category')->get(['tour_id', 'tour_category_id'])->groupBy('tour_id')
                ->map(fn ($rows) => $rows->pluck('tour_category_id')->sortBy(fn ($id) => $order[$id] ?? 999)->first())->all() + ['__loaded' => true];
        }

        return self::$categoryOf[$tourId] ?? null;
    }

    private static array $destinationOf = [];

    private static function destinationOf(int $tourId): ?int
    {
        return self::$destinationOf[$tourId] ??= (int) DB::table('tours')->where('id', $tourId)->value('destination_id') ?: null;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function span(Context $c, array $cfg, array $facts): array
    {
        if ($cfg['source'] === 'forecast') {
            return [CarbonImmutable::parse(TripTime::today()), CarbonImmutable::parse(TripTime::today())->addDays(($cfg['days'] ?? 30) - 1)];
        }
        $from = CarbonImmutable::parse($c->fromDate());
        $to = CarbonImmutable::parse($c->toDate());
        // "All time" runs from the first record to today (not from year 2000 to five years ahead).
        if ($c->rangeKey === 'all_time') {
            $dates = array_column($facts, 'date');
            $from = $dates ? CarbonImmutable::parse(min($dates)) : CarbonImmutable::parse(TripTime::today())->startOfMonth();
            $to = $dates ? CarbonImmutable::parse(max(max($dates), TripTime::today())) : CarbonImmutable::parse(TripTime::today());
        }

        return [$from, $to];
    }

    private static function bucketCount(CarbonImmutable $from, CarbonImmutable $to, string $group): int
    {
        return match ($group) {
            'day' => (int) $from->diffInDays($to) + 1,
            'week' => (int) floor($from->startOfWeek()->diffInDays($to) / 7) + 1,
            default => (int) $from->startOfMonth()->diffInMonths($to->startOfMonth()) + 1,
        };
    }

    private static function buckets(CarbonImmutable $from, CarbonImmutable $to, string $group): array
    {
        $keys = [];
        $cur = match ($group) { 'day' => $from, 'week' => $from->startOfWeek(), default => $from->startOfMonth() };
        while ($cur <= $to && count($keys) < 400) {
            $keys[] = match ($group) { 'month' => $cur->format('Y-m'), default => $cur->toDateString() };
            $cur = match ($group) { 'day' => $cur->addDay(), 'week' => $cur->addWeek(), default => $cur->addMonthNoOverflow() };
        }

        return $keys;
    }

    private static function labels(array $keys, string $group, array $facts): array
    {
        if (!$keys) {
            return [];
        }
        $ids = array_values(array_filter($keys, 'is_numeric'));
        $names = match ($group) {
            'category' => collect(Studio::categories())->pluck('name', 'id')->all(),
            'tour' => Tour::withTrashed()->with('translations')->whereIn('id', $ids)->get()->mapWithKeys(fn ($t) => [$t->id => self::niceName($t->name ?: 'Tour #'.$t->id)])->all(),
            'destination' => \App\Models\Destination::withTrashed()->with('translations')->whereIn('id', $ids)->get()->mapWithKeys(fn ($d) => [$d->id => $d->name ?: 'Destination #'.$d->id])->all(),
            'staff' => DB::table('users')->whereIn('id', $ids)->pluck('name', 'id')->all(),
            'partner' => DB::table('partners')->whereIn('id', $ids)->pluck('name', 'id')->all(),
            'expense_category' => DB::table('expense_categories')->whereIn('id', $ids)->pluck('name', 'id')->all(),
            'status' => ['new' => 'New', 'contacted' => 'Contacted', 'payment_pending' => 'Payment pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'],
            'method' => BookingPayment::METHODS,
            'source' => Lead::SOURCES,
            'departure' => collect($facts)->pluck('departureLabel', 'departure')->all(),
            default => [],
        };
        $none = ['category' => 'No category', 'destination' => 'No destination', 'tour' => 'No tour', 'staff' => 'Website (no staff)', 'partner' => 'Direct (no partner)', 'expense_category' => 'Other', 'status' => 'Unknown', 'method' => 'Other', 'source' => 'Other'];

        return array_map(fn ($k) => match ($group) {
            'day' => CarbonImmutable::parse($k)->format('M j'),
            'week' => CarbonImmutable::parse($k)->format('M j'),
            'month' => CarbonImmutable::parse($k.'-01')->format('M Y'),
            'total' => 'Total',
            default => $names[$k] ?? ($none[$group] ?? $k),
        }, $keys);
    }
}
