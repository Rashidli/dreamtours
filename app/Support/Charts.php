<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Sprint notes 27–28: figures over time for the dashboard and Admin › Charts. Each metric is one series, bucketed
 * by day / week / month in Toronto time. Money metrics need view-financial-info.
 */
class Charts
{
    /** key => [label, unit (count|money), permission, what it counts] */
    public const METRICS = [
        'bookings' => ['Bookings made', 'count', 'list-bookings', 'Bookings and requests created (cancelled ones included)'],
        'passengers' => ['Passengers booked', 'count', 'list-bookings', 'Passengers on bookings created in the period (not cancelled)'],
        'trip_passengers' => ['Passengers travelling', 'count', 'list-bookings', 'Passengers by the date their trip leaves (not cancelled)'],
        'booked_revenue' => ['Booked revenue', 'money', 'view-financial-info', 'Booking totals after discounts, by booking date (not cancelled) — not cash'],
        'payments' => ['Payments received', 'money', 'view-financial-info', 'Confirmed payments, by the date paid (refunds not deducted)'],
        'leads' => ['New leads', 'count', 'list-leads', 'Leads created'],
        'customers' => ['New customers', 'count', 'list-customers', 'Customer records created'],
    ];

    public const GROUPS = ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'];

    /** @return array<string, array> the metrics this person may chart */
    public static function allowed(User $user): array
    {
        return array_filter(self::METRICS, fn ($m) => $user->can($m[2]));
    }

    /**
     * @return list<array{key: string, label: string, value: float}>
     */
    public static function series(string $metric, Carbon $from, Carbon $to, string $group, ?int $tourId = null): array
    {
        $tz = TripTime::tz();
        $from = $from->copy()->timezone($tz)->startOfDay();
        $to = $to->copy()->timezone($tz)->endOfDay();
        $buckets = [];
        for ($c = self::start($from, $group); $c->lte($to); $c = self::next($c, $group)) {
            $buckets[self::key($c, $group)] = ['key' => self::key($c, $group), 'label' => self::label($c, $group), 'value' => 0.0];
        }
        $utc = [$from->copy()->utc(), $to->copy()->utc()];

        $rows = match ($metric) {
            'bookings' => Booking::query()->whereBetween('created_at', $utc)->when($tourId, fn ($q) => $q->where('tour_id', $tourId))->get(['created_at'])->map(fn ($b) => [$b->created_at, 1]),
            'passengers' => Booking::query()->where('status', '!=', 'cancelled')->whereBetween('created_at', $utc)->when($tourId, fn ($q) => $q->where('tour_id', $tourId))->get(['created_at', 'participant_count'])->map(fn ($b) => [$b->created_at, (int) $b->participant_count]),
            'trip_passengers' => Booking::query()->where('bookings.status', '!=', 'cancelled')->join('tour_departures', 'tour_departures.id', '=', 'bookings.tour_departure_id')
                ->whereBetween('tour_departures.departs_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')]) // wall-clock column
                ->when($tourId, fn ($q) => $q->where('bookings.tour_id', $tourId))->get(['tour_departures.departs_at as day', 'bookings.participant_count'])
                ->map(fn ($b) => [Carbon::parse($b->day, $tz), (int) $b->participant_count]),
            'booked_revenue' => Booking::query()->where('status', '!=', 'cancelled')->whereBetween('created_at', $utc)->when($tourId, fn ($q) => $q->where('tour_id', $tourId))->get(['created_at', 'total_amount', 'discount_amount'])
                ->map(fn ($b) => [$b->created_at, (float) $b->total_amount - (float) $b->discount_amount]),
            'payments' => BookingPayment::query()->where('status', 'confirmed')->where('kind', 'payment')->whereBetween('paid_on', [$from->toDateString(), $to->toDateString()])
                ->when($tourId, fn ($q) => $q->whereHas('booking', fn ($b) => $b->where('tour_id', $tourId)))->get(['paid_on', 'amount'])
                ->map(fn ($p) => [Carbon::parse($p->paid_on->toDateString(), $tz), (float) $p->amount]),
            'leads' => Lead::query()->whereBetween('created_at', $utc)->when($tourId, fn ($q) => $q->where('tour_id', $tourId))->get(['created_at'])->map(fn ($l) => [$l->created_at, 1]),
            'customers' => Customer::query()->whereBetween('created_at', $utc)->get(['created_at'])->map(fn ($c) => [$c->created_at, 1]),
            default => collect(),
        };
        foreach ($rows as [$at, $value]) {
            $k = self::key(self::start($at->copy()->timezone($tz), $group), $group);
            if (isset($buckets[$k])) {
                $buckets[$k]['value'] += $value;
            }
        }

        return array_values(array_map(fn ($b) => $b + ['value' => round($b['value'], 2)], $buckets));
    }

    /** Leads per source in the last $days days, largest first. */
    public static function leadSources(int $days = 30): array
    {
        return Lead::query()->where('created_at', '>=', now()->subDays($days))->selectRaw('source, count(*) n')->groupBy('source')->orderByDesc('n')->get()
            ->map(fn ($r) => ['label' => Lead::SOURCES[$r->source] ?? ucfirst(str_replace('_', ' ', (string) $r->source)) ?: 'Unknown', 'value' => (int) $r->n])->all();
    }

    private static function start(Carbon $at, string $group): Carbon
    {
        return match ($group) { 'week' => $at->copy()->startOfWeek(Carbon::MONDAY), 'month' => $at->copy()->startOfMonth(), default => $at->copy()->startOfDay() };
    }

    private static function next(Carbon $at, string $group): Carbon
    {
        return match ($group) { 'week' => $at->copy()->addWeek(), 'month' => $at->copy()->addMonthNoOverflow(), default => $at->copy()->addDay() };
    }

    private static function key(Carbon $at, string $group): string
    {
        return $at->format($group === 'month' ? 'Y-m' : 'Y-m-d');
    }

    private static function label(Carbon $at, string $group): string
    {
        return match ($group) { 'month' => $at->format('M Y'), 'week' => 'Week of '.$at->format('M j'), default => $at->format('M j') };
    }
}
