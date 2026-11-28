<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\ExpenseAllocation;
use App\Models\TourDeparture;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Money per trip date (CRM §21). Three things are always kept apart:
 *
 *   booked      what live (not cancelled) bookings owe in total, after discounts — revenue on paper
 *   collected   confirmed payments less refunds — cash actually in
 *   profit      booked or collected minus approved expenses and partner commissions
 *
 *   projected margin = booked − expenses − commissions          (what the trip should earn)
 *   cash position    = collected − expenses − commissions        (where cash stands now; not final profit)
 *   realized profit  = the cash position of a trip that has already left
 *
 * Expenses count only when approved. A shared expense counts on each date by its allocation. Commissions count
 * unless reversed. All sums are done in SQL on the filtered rows; amounts are added with bcmath.
 */
class Finance
{
    /** @param list<int> $ids  @return array<int, array<string, string|int>> by departure id */
    public static function forDepartures(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $bookings = DB::table('bookings')->whereIn('tour_departure_id', $ids)->where('status', '!=', 'cancelled')
            ->groupBy('tour_departure_id')->selectRaw('tour_departure_id id, sum(total_amount - discount_amount) booked, sum(amount_paid) collected, sum(outstanding_amount) outstanding, sum(refunded_amount) refunds, sum(participant_count) passengers, count(*) bookings')
            ->get()->keyBy('id');
        // Cash kept from cancelled bookings (not refunded) is still collected money.
        $kept = DB::table('bookings')->whereIn('tour_departure_id', $ids)->where('status', 'cancelled')->groupBy('tour_departure_id')
            ->selectRaw('tour_departure_id id, sum(amount_paid) collected, sum(refunded_amount) refunds')->get()->keyBy('id');
        $direct = DB::table('expenses')->whereIn('tour_departure_id', $ids)->where('scope', 'departure')->where('status', 'approved')
            ->groupBy('tour_departure_id')->selectRaw('tour_departure_id id, sum(amount) total')->pluck('total', 'id');
        $shared = DB::table('expense_allocations')->join('expenses', 'expenses.id', '=', 'expense_allocations.expense_id')
            ->whereIn('expense_allocations.tour_departure_id', $ids)->where('expenses.status', 'approved')
            ->groupBy('expense_allocations.tour_departure_id')->selectRaw('expense_allocations.tour_departure_id id, sum(expense_allocations.amount) total')->pluck('total', 'id');
        $commissions = DB::table('partner_commissions')->join('bookings', 'bookings.id', '=', 'partner_commissions.booking_id')
            ->whereIn('bookings.tour_departure_id', $ids)->where('partner_commissions.status', '!=', 'reversed')
            ->groupBy('bookings.tour_departure_id')->selectRaw('bookings.tour_departure_id id, sum(partner_commissions.amount) total')->pluck('total', 'id');

        $out = [];
        foreach ($ids as $id) {
            $b = $bookings[$id] ?? null;
            $k = $kept[$id] ?? null;
            $expenses = Money::add($direct[$id] ?? 0, $shared[$id] ?? 0);
            $comm = Money::of($commissions[$id] ?? 0);
            $booked = Money::of($b->booked ?? 0);
            $collected = Money::add($b->collected ?? 0, $k->collected ?? 0);
            $out[$id] = [
                'bookings' => (int) ($b->bookings ?? 0),
                'passengers' => (int) ($b->passengers ?? 0),
                'booked' => $booked,
                'collected' => $collected,
                'refunds' => Money::add($b->refunds ?? 0, $k->refunds ?? 0),
                'outstanding' => Money::of($b->outstanding ?? 0),
                'expenses' => $expenses,
                'commissions' => $comm,
                'projected' => Money::sub(Money::sub($booked, $expenses), $comm),
                'cash_position' => Money::sub(Money::sub($collected, $expenses), $comm),
            ];
        }

        return $out;
    }

    /** Totals of several rows from forDepartures(). */
    public static function sum(array $rows): array
    {
        $keys = ['booked', 'collected', 'refunds', 'outstanding', 'expenses', 'commissions', 'projected', 'cash_position'];
        $total = array_fill_keys($keys, '0.00') + ['bookings' => 0, 'passengers' => 0];
        foreach ($rows as $r) {
            foreach ($keys as $k) {
                $total[$k] = Money::add($total[$k], $r[$k]);
            }
            $total['bookings'] += $r['bookings'];
            $total['passengers'] += $r['passengers'];
        }

        return $total;
    }

    /**
     * Split a shared expense over departures. "passengers" follows live passengers on each date (equal if none);
     * the leftover cents go to the first dates so the parts add up exactly to the amount.
     *
     * @param  list<int>  $departureIds
     * @return array<int, string> departure id => amount
     */
    public static function split(string $amount, array $departureIds, string $method): array
    {
        $ids = array_values(array_unique(array_map('intval', $departureIds)));
        if (!$ids) {
            return [];
        }
        $weights = array_fill_keys($ids, 1);
        if ($method === 'passengers') {
            $pax = DB::table('bookings')->whereIn('tour_departure_id', $ids)->where('status', '!=', 'cancelled')->groupBy('tour_departure_id')->selectRaw('tour_departure_id id, sum(participant_count) n')->pluck('n', 'id');
            if ($pax->sum() > 0) {
                $weights = array_map(fn ($id) => (int) ($pax[$id] ?? 0), array_combine($ids, $ids));
            }
        }
        $cents = (int) bcmul(Money::of($amount), '100', 0);
        $totalWeight = array_sum($weights);
        $parts = [];
        $given = 0;
        foreach ($weights as $id => $w) {
            $parts[$id] = intdiv($cents * $w, $totalWeight);
            $given += $parts[$id];
        }
        foreach (array_keys($parts) as $id) { // hand out the leftover cents, one each
            if ($given >= $cents) {
                break;
            }
            if ($weights[$id] > 0) {
                $parts[$id]++;
                $given++;
            }
        }

        return array_map(fn ($c) => bcdiv((string) $c, '100', 2), $parts);
    }

    public static function saveAllocations(Expense $expense, array $departureIds): void
    {
        $expense->allocations()->delete();
        if ($expense->scope !== 'shared') {
            return;
        }
        foreach (self::split($expense->amount, $departureIds, $expense->allocation ?? 'equal') as $id => $part) {
            ExpenseAllocation::create(['expense_id' => $expense->id, 'tour_departure_id' => $id, 'amount' => $part]);
        }
    }

    /** Approved overhead (not tied to any date) in a date range. */
    public static function overhead(string $from, string $to): string
    {
        return Money::of(DB::table('expenses')->where('scope', 'overhead')->where('status', 'approved')->whereBetween('spent_on', [$from, $to])->sum('amount'));
    }

    /** Departures that left between two dates (Toronto days). @return Collection<int, TourDeparture> */
    public static function departuresBetween(string $from, string $to): Collection
    {
        $tz = \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;

        return TourDeparture::with('tour.translations')
            ->whereBetween('departs_at', [\Illuminate\Support\Carbon::parse($from, $tz)->startOfDay()->utc(), \Illuminate\Support\Carbon::parse($to, $tz)->endOfDay()->utc()])
            ->orderBy('departs_at')->get();
    }
}
