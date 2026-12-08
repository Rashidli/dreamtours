<?php

namespace App\Http\Middleware;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprint note 47: a staff login with destinations and/or tours set on its account (Users › Regions & tours) sees
 * only those tours, their dates and bookings, the leads about them (plus leads assigned to them), and customers who
 * booked or asked about them (plus customers assigned to them). Lists, search, exports and detail pages are all
 * filtered for the request; a URL to anything outside answers 404. No regions set = no limit. Superadmin: never.
 */
class ScopeToRegion
{
    public const MODELS = [Tour::class, TourDeparture::class, Booking::class, Lead::class, Customer::class];

    /** The limit for the current request (null = none). Reset after every request, so nothing leaks between them. */
    private static ?array $tours = null;
    private static ?int $userId = null;

    public function handle(Request $request, Closure $next): Response
    {
        self::$tours = self::allowedTours($request->user());
        self::$userId = $request->user()?->id;
        if (self::$tours === null) {
            return $next($request);
        }
        self::register();
        try {
            foreach ($request->route()?->parameters() ?? [] as $value) {
                if ($value instanceof Model && in_array($value::class, self::MODELS, true) && !$value::query()->whereKey($value->getKey())->exists()) {
                    abort(404);
                }
            }

            return $next($request);
        } finally {
            self::$tours = self::$userId = null;
        }
    }

    private static function register(): void
    {
        if (Tour::hasGlobalScope('region')) { // registered once per application (tests boot a fresh one each time)
            return;
        }
        $on = fn (Builder $q, Closure $apply) => self::$tours === null ? null : $apply($q, self::$tours, self::$userId);
        Tour::addGlobalScope('region', fn (Builder $q) => $on($q, fn ($q, $t) => $q->whereIn($q->getModel()->qualifyColumn('id'), $t)));
        TourDeparture::addGlobalScope('region', fn (Builder $q) => $on($q, fn ($q, $t) => $q->whereIn($q->getModel()->qualifyColumn('tour_id'), $t)));
        Booking::addGlobalScope('region', fn (Builder $q) => $on($q, fn ($q, $t) => $q->whereIn($q->getModel()->qualifyColumn('tour_id'), $t)));
        Lead::addGlobalScope('region', fn (Builder $q) => $on($q, fn ($q, $t, $u) => $q->where(fn ($w) => $w->whereIn($q->getModel()->qualifyColumn('tour_id'), $t)->orWhere($q->getModel()->qualifyColumn('assigned_user_id'), $u))));
        Customer::addGlobalScope('region', fn (Builder $q) => $on($q, fn ($q, $t, $u) => $q->where(fn ($w) => $w->where($q->getModel()->qualifyColumn('assigned_user_id'), $u)
            ->orWhereIn($q->getModel()->qualifyColumn('id'), DB::table('bookings')->select('customer_id')->whereIn('tour_id', $t)->whereNotNull('customer_id'))
            ->orWhereIn($q->getModel()->qualifyColumn('id'), DB::table('leads')->select('customer_id')->whereIn('tour_id', $t)->whereNotNull('customer_id')))));
    }

    /** Tour ids a user is limited to, or null when not limited. */
    public static function allowedTours(?User $user): ?array
    {
        if (!$user || $user->hasRole('superadmin')) {
            return null;
        }
        $destinations = DB::table('user_destinations')->where('user_id', $user->id)->pluck('destination_id');
        $tours = DB::table('user_tours')->where('user_id', $user->id)->pluck('tour_id');
        if ($destinations->isEmpty() && $tours->isEmpty()) {
            return null;
        }

        return DB::table('tours')->where(fn ($q) => $q->whereIn('id', $tours)->orWhereIn('destination_id', $destinations))->pluck('id')->push(0)->all();
    }
}
