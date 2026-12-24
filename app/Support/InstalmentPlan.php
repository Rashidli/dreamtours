<?php

namespace App\Support;

use App\Models\Tour;
use App\Models\TourDeparture;
use Illuminate\Support\Carbon;

/**
 * Monthly instalments (tour settings brief §5–6, decisions of 2026-12-15):
 *  - the deposit (the tour's per-person deposit) is paid at registration;
 *  - final payment date = departure date − the tour's "final payment deadline" days;
 *  - payments fall one month apart, the first one month after registration, and only
 *    dates on or before the final payment date count;
 *  - the balance is split equally, the last payment takes the rounding cents;
 *  - when no payment fits (a late booking) instalments are not offered.
 * Dates are calendar dates in Toronto. The booking page runs the same arithmetic in the
 * browser (app.js instalmentPlan); the server's plan is what is stored and emailed.
 */
class InstalmentPlan
{
    public const FREQUENCY = 'monthly';

    /**
     * @return array{frequency: string, total: string, deposit: string, balance: string, count: int, final_due_date: string, registered_on: string, items: list<array{n: int, due_date: string, amount: string}>}|null
     */
    public static function make(Tour $tour, TourDeparture $departure, float|string $total, float|string $deposit, ?Carbon $today = null): ?array
    {
        if (!$tour->instalments_enabled) {
            return null;
        }

        return self::calculate((string) $total, (string) $deposit, self::departureDate($departure), self::deadlineDays($tour), $today ?? self::today());
    }

    /** The arithmetic alone, for given dates (Y-m-d strings / Carbon dates). */
    public static function calculate(string $total, string $deposit, Carbon $departureDate, int $deadlineDays, Carbon $today): ?array
    {
        $total = Money::of($total);
        $deposit = Money::of($deposit);
        $balance = Money::sub($total, $deposit);
        if (Money::cmp($balance, 0) <= 0) {
            return null;
        }

        $final = $departureDate->copy()->startOfDay()->subDays($deadlineDays);
        $today = $today->copy()->startOfDay();
        $dates = [];
        // Each date counts from the registration day itself (Jan 31 → Feb 28 → Mar 31), never drifting.
        for ($k = 1; $k <= 120; $k++) {
            $due = $today->copy()->addMonthsNoOverflow($k);
            if ($due->gt($final)) {
                break;
            }
            $dates[] = $due;
        }
        if ($dates === []) {
            return null;
        }

        $count = count($dates);
        $cents = (int) round((float) $balance * 100);
        $each = intdiv($cents, $count);
        $items = [];
        foreach ($dates as $i => $date) {
            $amount = $i === $count - 1 ? $cents - $each * ($count - 1) : $each;
            $items[] = ['n' => $i + 1, 'due_date' => $date->toDateString(), 'amount' => number_format($amount / 100, 2, '.', '')];
        }

        return [
            'frequency' => self::FREQUENCY,
            'total' => $total,
            'deposit' => $deposit,
            'balance' => $balance,
            'count' => $count,
            'final_due_date' => $final->toDateString(),
            'registered_on' => $today->toDateString(),
            'items' => $items,
        ];
    }

    /**
     * The plan as it stands now. The accepted plan is kept as it was; when the price has changed since (discount,
     * passenger cancelled, new price) the difference is taken off, or added to, the last payments, so earlier
     * instalments never change and the payments always add up to what the booking costs.
     */
    public static function current(\App\Models\Booking $booking): ?array
    {
        $plan = $booking->payment_plan;

        return empty($plan['items']) ? null : self::fit($plan, BookingMoney::summary($booking)['due']);
    }

    /** Make a plan's payments add up to $total. */
    public static function fit(array $plan, string $total): array
    {
        $deposit = Money::of($plan['deposit'] ?? 0);
        $items = array_values($plan['items']);
        $diff = Money::sub($total, Money::add($deposit, ...array_column($items, 'amount')));
        if (Money::isZero($diff)) {
            return $plan;
        }
        if (Money::cmp($diff, 0) > 0) {
            $last = count($items) - 1;
            $items[$last]['amount'] = Money::add($items[$last]['amount'], $diff);
        } else {
            $off = Money::sub(0, $diff);
            for ($i = count($items) - 1; $i >= 0 && Money::cmp($off, 0) > 0; $i--) {
                $take = Money::min($off, $items[$i]['amount']);
                $items[$i]['amount'] = Money::sub($items[$i]['amount'], $take);
                $off = Money::sub($off, $take);
            }
            $deposit = Money::max0(Money::sub($deposit, $off));
            $items = array_values(array_filter($items, fn ($item) => !Money::isZero($item['amount'])));
        }

        return ['total' => Money::of($total), 'deposit' => $deposit, 'balance' => Money::sub($total, $deposit), 'count' => count($items), 'items' => $items, 'changed' => true] + $plan;
    }

    /** The plan for a booking moved to another date: same registration day, the new date's price and deadline. */
    public static function forNewDate(array $plan, Tour $tour, TourDeparture $to, string $total, string $deposit): ?array
    {
        return self::calculate($total, $deposit, self::departureDate($to), self::deadlineDays($tour), Carbon::parse($plan['registered_on'] ?? self::today()));
    }

    public static function deadlineDays(Tour $tour): int
    {
        return \App\Http\Controllers\BookingPageController::balanceDueDays($tour);
    }

    /** The departure's calendar date (departs_at is Toronto wall-clock time; never converted). */
    public static function departureDate(TourDeparture $departure): Carbon
    {
        return Carbon::parse($departure->departs_at->format('Y-m-d'));
    }

    public static function today(): Carbon
    {
        return Carbon::parse(now(TripTime::tz())->format('Y-m-d'));
    }
}
