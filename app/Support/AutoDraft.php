<?php

namespace App\Support;

use App\Models\Tour;

/**
 * Sprint note 1: published tours with "Move to Draft when finished" switched on go to Draft
 * the day after their last date ends (returns_at for multi-day trips, otherwise the departure day).
 * Only tours that have dates at all; bookings, passengers and accounts are untouched.
 */
class AutoDraft
{
    /** @return array<int, string> names of the tours moved to Draft */
    public static function run(): array
    {
        $today = TripTime::today();
        $moved = [];
        Tour::where('status', 'published')->where('auto_draft', true)->whereHas('departures')
            ->whereDoesntHave('departures', fn ($q) => $q->where('status', '!=', 'cancelled')
                ->whereRaw('DATE(COALESCE(returns_at, departs_at)) >= ?', [$today]))
            ->get()->each(function (Tour $tour) use (&$moved) {
                $tour->update(['status' => 'draft']);
                Activity::record('tour_auto_drafted', $tour, ['reason' => 'Last date has ended']);
                $moved[] = (string) $tour->name;
            });

        return $moved;
    }
}
