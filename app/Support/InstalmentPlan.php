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
