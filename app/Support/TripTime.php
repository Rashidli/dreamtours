<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Trip times (tour_departures.departs_at / returns_at) are stored as the Toronto wall-clock time staff typed,
 * in a column the app reads as UTC — the website and admin show them as they are. So:
 *   - to SHOW a trip time: format departs_at directly (never ->timezone(...) it);
 *   - to compare it with real time (now(), reminders, "has it left?"): use instant().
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

    /** Today's date in Toronto, to compare with a trip time's date. */
    public static function today(): string
    {
        return now(self::tz())->toDateString();
    }
}
