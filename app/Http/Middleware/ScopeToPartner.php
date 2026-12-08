<?php

namespace App\Http\Middleware;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\RegistrationLink;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprint note 40: a partner's login only ever sees the leads, customers, bookings and registration links attributed
 * to that partner — whatever permissions the role gives. Lists, search, exports and detail pages are all filtered
 * (a global scope for this request), records the partner creates are credited to them, and a URL to someone
 * else's record answers 404. The superadmin is never scoped.
 */
class ScopeToPartner
{
    public const MODELS = [Lead::class, Customer::class, Booking::class, RegistrationLink::class];

    /** The partner of the current request (null = none). Reset after every request, so nothing leaks between them. */
    private static ?int $current = null;

    public function handle(Request $request, Closure $next): Response
    {
        self::$current = self::partnerId($request->user());
        if (!self::$current) {
            return $next($request);
        }
        self::register();
        try {
            foreach ($request->route()?->parameters() ?? [] as $value) {
                if ($value instanceof Model && in_array($value::class, self::MODELS, true) && (int) $value->partner_id !== self::$current) {
                    abort(404);
                }
            }

            return $next($request);
        } finally {
            self::$current = null;
        }
    }

    private static function register(): void
    {
        if (Lead::hasGlobalScope('partner')) { // registered once per application (tests boot a fresh one each time)
            return;
        }
        foreach (self::MODELS as $model) {
            $model::addGlobalScope('partner', fn (Builder $q) => self::$current ? $q->where($q->getModel()->qualifyColumn('partner_id'), self::$current) : null);
            $model::creating(function (Model $m) {
                if (self::$current) {
                    $m->partner_id ??= self::$current;
                }
            });
        }
    }

    public static function partnerId($user): ?int
    {
        if (!$user || !$user->partner_id || $user->hasRole('superadmin')) {
            return null;
        }

        return (int) $user->partner_id;
    }
}
