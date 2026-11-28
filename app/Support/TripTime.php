<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Trip times (tour_departures.departs_at / returns_at) are stored as the Toronto wall-clock time staff typed.
 * The model casts them (App\Casts\TripWallClock) to Toronto Carbons, so in PHP they compare correctly with
 * now() and format as typed. In SQL compare them with TripTime::now() (a wall-clock string), never now().
 *   - to SHOW a trip time: format departs_at directly;
 *   - instant(): the same moment in UTC, e.g. for countdowns.
 * System timestamps (created_at, attendance_at, stop times, messages…) are real UTC and are shown with
 * ->timezone(Toronto) as usual.
 */
class TripTime
{
    public static function tz(): string
    {
        return \App\Http\Controllers\Admin\ActivityLogController::DISPLAY_TIMEZONE;
    }

    /** The trip time as a Toronto moment (same wall clock). */
    public static function local(?CarbonInterface $at): ?Carbon
    {
        return $at ? Carbon::createFromFormat('Y-m-d H:i:s', $at->format('Y-m-d H:i:s'), self::tz()) : null;
    }

    /** The trip time as a real UTC instant, for comparing with now() or with system timestamps. */
    public static function instant(?CarbonInterface $at): ?Carbon
    {
        return self::local($at)?->utc();
    }

    /** "Now" as a Toronto wall-clock string, for SQL comparisons with departs_at / returns_at. */
    public static function now(): string
    {
        return now(self::tz())->format('Y-m-d H:i:s');
    }

    /** Today's date in Toronto, to compare with a trip time's date. */
    public static function today(): string
    {
        return now(self::tz())->toDateString();
    }
}
