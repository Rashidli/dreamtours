<?php

namespace App\Support;

use App\Models\PickupPoint;
use App\Models\TourCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Trip category and departure point filters shared by the bookings and payments lists, matching how the dashboard
 * filters: a booking belongs to a category through its tour, and to a departure point through bookings.pickup_point_id.
 * The dashboard passes them in its links so a filtered card opens the same rows.
 */
class ListScope
{
    /** @return int[] category ids from ?category=3 or ?category[]=3&category[]=5 */
    public static function categories(Request $r): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) $r->input('category', [])))));
    }

    public static function departurePoint(Request $r): int
    {
        return max(0, (int) $r->input('departure_point'));
    }

    /** Limits a query on bookings (or one joined to bookings) to the request's categories and departure point. */
    public static function apply($query, Request $r, string $bookings = 'bookings')
    {
        $cats = self::categories($r);
        $point = self::departurePoint($r);

        return $query
            ->when($cats, fn ($q) => $q->whereIn($bookings.'.tour_id', DB::table('tour_category')->whereIn('tour_category_id', $cats)->select('tour_id')))
            ->when($point, fn ($q) => $q->where($bookings.'.pickup_point_id', $point));
    }

    /** Readable chips: [[label, param]] */
    public static function labels(Request $r): array
    {
        $out = [];
        if ($cats = self::categories($r)) {
            $names = TourCategory::withTranslation()->whereIn('id', $cats)->get()->map(fn ($c) => $c->name)->filter()->implode(', ');
            $out[] = ['Category: '.($names ?: '#'.implode(', #', $cats)), 'category'];
        }
        if ($point = self::departurePoint($r)) {
            $out[] = ['Departure point: '.(PickupPoint::withTranslation()->find($point)?->name ?? '#'.$point), 'departure_point'];
        }

        return $out;
    }

    /** Hidden inputs that keep these filters when a list's own filter form is submitted. */
    public static function hiddenInputs(Request $r): string
    {
        $html = '';
        foreach (self::categories($r) as $id) {
            $html .= '<input type="hidden" name="category[]" value="'.$id.'">';
        }
        if ($point = self::departurePoint($r)) {
            $html .= '<input type="hidden" name="departure_point" value="'.$point.'">';
        }

        return $html;
    }
}
