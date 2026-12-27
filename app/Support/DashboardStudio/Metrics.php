<?php

namespace App\Support\DashboardStudio;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\BookingPayment;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Support\Finance;
use App\Support\Money;
use App\Support\TripTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Computes catalog widgets. Every query goes through Eloquent models where they exist, so the partner and region
 * scopes (ScopeToPartner, ScopeToRegion) apply to dashboard figures exactly as they do to lists.
 *
 * A result: ['value' => number|null, 'unit' => count|money|percent|list|feed, 'note' => text, 'url' => link,
 *            'rows' => [['label', 'value', 'sub', 'url']], 'columns' => […] (tables), 'progress' => [value, max],
 *            'unavailable' => why it cannot be shown]
 */
class Metrics
{
    /** Leads counted as coming from paid / social campaigns, for ROAS. */
    protected const PAID_SOURCES = ['facebook', 'instagram', 'google'];

    public static function compute(string $key, Context $c): array
    {
        $w = Catalog::get($key);
        $method = 'm_'.$key;
        if (!$w || !method_exists(self::class, $method)) {
            return ['unavailable' => 'Unknown widget'];
        }
        self::$linkScope = self::linkScope($c);
        $out = self::$method($c) + ['unit' => $w['unit']];
        if (isset($out['unavailable'])) {
            return $out;
        }
        if ($w['kind'] === 'range' && $c->previous && in_array($w['unit'], ['count', 'money', 'percent'], true) && !isset($out['no_compare'])) {
            $prev = self::$method($c->previous);
            $out['previous'] = $prev['value'] ?? null;
            $out['previousLabel'] = self::periodLabel($c->previous);
        }
        unset($out['no_compare']);

        return $out;
    }

    /**
     * The same figure day by day (weeks / months for longer periods), for the Line chart display. Each point is the
     * widget's own calculation over that slice, so filters, permissions and definitions match the number above it.
     */
    public static function trend(string $key, Context $c): array
    {
        $w = Catalog::get($key);
        [$from, $to] = [$c->from->copy(), $c->to->copy()];
        $now = now($from->getTimezone());
        if ($from->diffInMonths($to) > 24) { // "All time" and very long ranges: the latest 24 months
            $to = $to->min($now)->copy()->endOfMonth();
            $from = $to->copy()->subMonthsNoOverflow(23)->startOfMonth();
        }
        $days = (int) ceil($from->diffInDays($to));
        $step = $days <= 31 ? 'day' : ($days <= 186 ? 'week' : 'month');
        $labels = $data = $future = [];
        for ($start = $from->copy(); $start->lte($to); $start = $end->copy()->addSecond()->startOfDay()) {
            $end = (match ($step) { 'day' => $start->copy()->endOfDay(), 'week' => $start->copy()->endOfWeek(), default => $start->copy()->endOfMonth() })->min($to)->copy();
            $slice = clone $c;
            [$slice->from, $slice->to, $slice->previous] = [$start->copy(), $end->copy(), null];
            $value = self::{'m_'.$key}($slice)['value'] ?? null;
            $labels[] = $start->format($step === 'month' ? 'M Y' : 'M j');
            $data[] = $value === null ? null : (float) $value;
            $future[] = $start->gt($now);
        }
        // Days still to come stay off the line unless they already hold something (e.g. trips leaving later).
        while (count($data) > 1 && end($future) && !end($data)) {
            array_pop($labels);
            array_pop($data);
            array_pop($future);
        }

        return ['type' => 'line', 'unit' => $w['unit'], 'labels' => $labels, 'show_legend' => false, 'threshold' => null,
            'series' => [['key' => $key, 'label' => $w['label'], 'unit' => $w['unit'], 'data' => $data]]];
    }

    protected static function m_custom_chart(Context $c): array
    {
        return ChartStudio::build($c);
    }

    public static function periodLabel(Context $c): string
    {
        if ($c->from->isSameDay($c->to)) {
            return $c->from->format('M j, Y');
        }
        if ($c->from->isSameDay($c->from->copy()->startOfMonth()) && $c->to->isSameDay($c->from->copy()->endOfMonth())) {
            return $c->from->format('F Y');
        }

        return $c->from->format('M j').' – '.$c->to->format('M j, Y');
    }

    // ── Shared filters ──────────────────────────────────────────────────────────────────────────

    /** Tour ids the filters allow (category on the dashboard / widget, chosen tours), or null for no limit. */
    protected static function tourIds(Context $c): ?array
    {
        $cats = array_filter(array_map('intval', array_merge((array) $c->option('categories', []), [$c->option('category')])));
        $tours = array_filter(array_map('intval', (array) $c->option('tours', [])));
        $ids = null;
        if ($cats) {
            $ids = DB::table('tour_category')->whereIn('tour_category_id', $cats)->pluck('tour_id')->map(fn ($v) => (int) $v)->all();
        }
        if ($tours) {
            $ids = $ids === null ? $tours : array_values(array_intersect($ids, $tours));
        }
        $destinations = array_filter(array_map('intval', (array) $c->option('destinations', [])));
        if ($destinations) {
            $inDest = DB::table('tours')->whereIn('destination_id', $destinations)->pluck('id')->map(fn ($v) => (int) $v)->all();
            $ids = $ids === null ? $inDest : array_values(array_intersect($ids, $inDest));
        }

        return $ids === null ? null : ($ids ?: [0]);
    }

    /** Departures a "assigned only" person may see (their own trips), or null. */
    protected static function assignedDepartures(Context $c, string $domain): ?array
    {
        if (Access::level($c->user, $domain) !== 'assigned') {
            return null;
        }

        return DB::table('departure_staff')->where('user_id', $c->user->id)->pluck('tour_departure_id')->map(fn ($v) => (int) $v)->all() ?: [0];
    }

    protected static function bookings(Context $c, string $domain = 'bookings'): Builder
    {
        $tours = self::tourIds($c);
        $assigned = self::assignedDepartures($c, $domain);
        $location = (int) $c->option('location');

        $paid = self::paymentStatuses($c);

        return Booking::query()
            ->when($paid, fn ($q) => $q->whereIn('bookings.payment_status', $paid))
            ->when($tours !== null, fn ($q) => $q->whereIn('bookings.tour_id', $tours))
            ->when($assigned !== null, fn ($q) => $q->whereIn('bookings.tour_departure_id', $assigned))
            ->when($location, fn ($q) => $q->where('bookings.pickup_point_id', $location));
    }

    protected static function departures(Context $c, string $domain = 'bookings'): Builder
    {
        $tours = self::tourIds($c);
        $assigned = self::assignedDepartures($c, $domain);
        $location = (int) $c->option('location');

        return TourDeparture::query()
            ->when($tours !== null, fn ($q) => $q->whereIn('tour_departures.tour_id', $tours))
            ->when($assigned !== null, fn ($q) => $q->whereIn('tour_departures.id', $assigned))
            // A departure belongs to a departure point when it stops there or when someone booked from there
            // (bookings are filtered by their own pickup point, so trip figures must match them).
            ->when($location, fn ($q) => $q->where(fn ($w) => $w
                ->whereExists(fn ($s) => $s->from('tour_departure_pickup_point')->whereColumn('tour_departure_pickup_point.tour_departure_id', 'tour_departures.id')->where('pickup_point_id', $location))
                ->orWhereExists(fn ($s) => $s->from('bookings')->whereColumn('bookings.tour_departure_id', 'tour_departures.id')->where('bookings.pickup_point_id', $location)->where('bookings.status', '!=', 'cancelled'))));
    }

    /** Departures leaving in the next N days (the widget's "days", default 30), not cancelled or hidden. */
    protected static function upcoming(Context $c, string $domain = 'bookings'): Builder
    {
        $days = max(1, min(365, (int) $c->option('days', 30)));

        return self::departures($c, $domain)->whereNotIn('tour_departures.status', ['cancelled', 'hidden'])
            ->where('tour_departures.departs_at', '>=', TripTime::now())
            ->where('tour_departures.departs_at', '<=', now(TripTime::tz())->addDays($days)->endOfDay()->format('Y-m-d H:i:s'));
    }

    protected static function leads(Context $c): Builder
    {
        $tours = self::tourIds($c);

        return Lead::query()->when($tours !== null, fn ($q) => $q->whereIn('leads.tour_id', $tours));
    }

    protected static function payments(Context $c, string $kind = 'payment'): Builder
    {
        $tours = self::tourIds($c);
        $location = (int) $c->option('location');

        // whereHas('booking') applies the booking's partner / region scopes too.
        return BookingPayment::query()->where('booking_payments.kind', $kind)
            ->whereHas('booking', fn ($b) => $b->when($tours !== null, fn ($q) => $q->whereIn('tour_id', $tours))->when($location, fn ($q) => $q->where('pickup_point_id', $location))
                ->when(self::paymentStatuses($c), fn ($q, $paid) => $q->whereIn('payment_status', $paid)));
    }

    /** The widget's payment status filter (Unpaid, Deposit paid, …), or [] for all. */
    protected static function paymentStatuses(Context $c): array
    {
        return array_values(array_intersect((array) $c->option('payment_status', []), array_keys(Booking::PAYMENT_STATUSES)));
    }

    protected static function inRange(Builder $q, Context $c, string $column = 'created_at'): Builder
    {
        return $q->whereBetween($q->getModel()->qualifyColumn($column), [$c->fromUtc(), $c->toUtc()]);
    }

    protected static function departsIn(Builder $q, Context $c): Builder
    {
        return $q->whereBetween('tour_departures.departs_at', [$c->fromWall(), $c->toWall()]);
    }

    protected static function money($v): float { return round((float) $v, 2); }

    /** An amount in a note, written like the cards write it ("$1,234"). */
    protected static function moneyText($v): string
    {
        $n = (float) $v;

        return ($n < 0 ? '-' : '').'$'.number_format(abs($n), fmod($n, 1.0) == 0.0 ? 0 : 2);
    }

    /** The dashboard / widget filters a card's link carries, so the list opens the same rows (set per widget). */
    protected static array $linkScope = [];

    protected static function linkScope(Context $c): array
    {
        return [
            'categories' => array_values(array_unique(array_filter(array_map('intval', array_merge((array) $c->option('categories', []), [$c->option('category')]))))),
            'location' => (int) $c->option('location'),
        ];
    }

    protected static function url(string $route, array $params = []): ?string
    {
        if (!\Route::has($route)) {
            return null;
        }
        $cats = self::$linkScope['categories'] ?? [];
        $point = self::$linkScope['location'] ?? 0;
        if (in_array($route, ['bookings.index', 'payments.index'], true)) {
            $params += ['category' => $cats ?: null, 'departure_point' => $point ?: null];
        } elseif ($route === 'tours.index' && $cats) {
            $params += ['category_id' => $cats];
        } elseif ($route === 'finance.index' && count($cats) === 1) {
            $params += ['category' => $cats[0]];
        }

        return route($route, array_filter($params, fn ($v) => $v !== null && $v !== '' && $v !== []));
    }

    private static function bookedRange(Context $c): array { return ['booked_from' => $c->fromDate(), 'booked_to' => $c->toDate()]; }

    private static function unavailable(string $why, ?string $link = null): array
    {
        return ['unavailable' => $why] + ($link ? ['url' => $link] : []);
    }

    /** Tour names are often typed in capitals; show them in a readable case. */
    protected static function niceName(?string $name): string
    {
        $name = trim((string) $name);

        return ($name !== '' && $name === mb_strtoupper($name)) ? mb_convert_case(mb_strtolower($name), MB_CASE_TITLE) : $name;
    }

    private static function tripLabel(TourDeparture $d): string
    {
        return self::niceName($d->tour?->name ?? 'Tour');
    }

    // ── A. Sales & Bookings ─────────────────────────────────────────────────────────────────────

    private static function m_sales_total_bookings(Context $c): array
    {
        return ['value' => self::inRange(self::bookings($c), $c)->where('status', '!=', 'cancelled')->count(), 'url' => self::url('bookings.index', self::bookedRange($c))];
    }

    private static function m_sales_new_bookings(Context $c): array
    {
        return ['value' => self::inRange(self::bookings($c), $c)->count(), 'url' => self::url('bookings.index', self::bookedRange($c))];
    }

    private static function m_sales_confirmed_bookings(Context $c): array
    {
        return ['value' => self::inRange(self::bookings($c), $c)->whereIn('status', ['confirmed', 'completed'])->count(), 'url' => self::url('bookings.index', self::bookedRange($c) + ['status' => 'confirmed'])];
    }

    private static function m_sales_pending_bookings(Context $c): array
    {
        return ['value' => self::bookings($c)->whereIn('status', ['new', 'contacted', 'payment_pending'])->count(), 'url' => self::url('bookings.index', ['status' => 'new'])];
    }

    private static function m_sales_cancelled_bookings(Context $c): array
    {
        return ['value' => self::inRange(self::bookings($c), $c)->where('status', 'cancelled')->count(), 'url' => self::url('bookings.index', self::bookedRange($c) + ['status' => 'cancelled'])];
    }

    private static function m_sales_total_passengers(Context $c): array
    {
        $q = self::inRange(self::bookings($c), $c)->where('status', '!=', 'cancelled');

        return ['value' => (int) (clone $q)->sum('participant_count'), 'note' => (clone $q)->count().' bookings', 'url' => self::url('bookings.index', self::bookedRange($c))];
    }

    private static function firstBookings(Context $c): Builder
    {
        return self::bookings($c, 'customers')->whereNotNull('customer_id')->groupBy('customer_id')->selectRaw('customer_id, min(bookings.created_at) first_at');
    }

    private static function m_sales_new_customers(Context $c): array
    {
        $n = DB::query()->fromSub(self::firstBookings($c), 'f')->whereBetween('first_at', [$c->fromUtc(), $c->toUtc()])->count();

        return ['value' => $n, 'url' => self::url('customers.index', ['first_booking_from' => $c->fromDate(), 'first_booking_to' => $c->toDate(), 'sort' => 'newest'])];
    }

    private static function m_sales_returning_customers(Context $c): array
    {
        $from = $c->fromUtc();
        $n = self::inRange(self::bookings($c, 'customers'), $c)->whereNotNull('customer_id')
            ->whereExists(fn ($s) => $s->from('bookings as earlier')->whereColumn('earlier.customer_id', 'bookings.customer_id')->where('earlier.created_at', '<', $from))
            ->distinct()->count('customer_id');

        return ['value' => $n, 'url' => self::url('customers.index', ['min_trips' => 2, 'trip_from' => $c->fromDate(), 'trip_to' => $c->toDate()])];
    }

    private static function m_sales_new_leads(Context $c): array
    {
        return ['value' => self::inRange(self::leads($c), $c)->count(), 'url' => self::url('leads.index', ['view' => 'list', 'from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    private static function m_sales_unanswered_leads(Context $c): array
    {
        $open = DB::table('lead_stages')->where('kind', 'open')->pluck('id');
        $n = self::leads($c)->whereIn('lead_stage_id', $open)->whereNull('last_contacted_at')->where(fn ($q) => $q->whereNull('contact_attempts')->orWhere('contact_attempts', 0))->count();

        return ['value' => $n, 'url' => self::url('leads.index', ['view' => 'list'])];
    }

    private static function m_sales_conversion_rate(Context $c): array
    {
        $q = self::inRange(self::leads($c), $c);
        $all = (clone $q)->count();
        $won = DB::table('lead_stages')->where('kind', 'won')->pluck('id');
        $converted = (clone $q)->where(fn ($w) => $w->whereNotNull('booking_id')->orWhereIn('lead_stage_id', $won))->count();

        return ['value' => $all ? round($converted / $all * 100, 1) : null, 'note' => "{$converted} of {$all} leads", 'progress' => [$converted, $all], 'url' => self::url('leads.index', ['view' => 'list', 'from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    private static function m_sales_waitlist_count(Context $c): array
    {
        $deps = self::departures($c)->pluck('tour_departures.id');
        $q = DB::table('waitlist_entries')->whereIn('status', ['waiting', 'offered'])->whereIn('tour_departure_id', $deps);

        return ['value' => (int) (clone $q)->sum('guests'), 'note' => (clone $q)->count().' entries', 'url' => self::url('waitlist.index')];
    }

    private static function holds(Context $c)
    {
        return DB::table('seat_holds')->where('status', 'active')->whereIn('tour_departure_id', self::departures($c)->pluck('tour_departures.id'));
    }

    private static function m_sales_active_holds(Context $c): array
    {
        $q = self::holds($c);

        return ['value' => (int) (clone $q)->sum('seats'), 'note' => (clone $q)->count().' holds', 'url' => self::url('seat-holds.index')];
    }

    private static function m_sales_expiring_holds(Context $c): array
    {
        $mins = max(5, (int) $c->option('minutes', 60));
        $n = self::holds($c)->where('expires_at', '<=', now()->addMinutes($mins))->count();

        return ['value' => $n, 'note' => "within {$mins} minutes", 'url' => self::url('seat-holds.index')];
    }

    private static function m_sales_reg_link_bookings(Context $c): array
    {
        return ['value' => self::inRange(self::bookings($c), $c)->whereNotNull('registration_link_id')->count(), 'url' => self::url('registration-links.index')];
    }

    private static function m_sales_partner_bookings(Context $c): array
    {
        return ['value' => self::inRange(self::bookings($c), $c)->whereNotNull('partner_id')->count(), 'url' => self::url('partners.index')];
    }

    private static function m_sales_visa_enquiries(Context $c): array
    {
        return ['value' => DB::table('visa_enquiries')->where('status', '!=', 'closed')->count(), 'url' => self::url('visa-enquiries.index')];
    }

    private static function m_sales_contact_requests(Context $c): array
    {
        return ['value' => Contact::where('is_read', false)->count(), 'url' => self::url('contacts.index')];
    }

    private static function m_sales_unread_messages(Context $c): array
    {
        return self::unavailable('Inbound customer messages are not received in the CRM yet (WhatsApp / inbox not connected).');
    }

    // ── B. Finance & Accounting ─────────────────────────────────────────────────────────────────

    private static function m_fin_total_sales_value(Context $c): array
    {
        $basis = $c->option('basis', 'booking_date');
        $q = self::bookings($c, 'revenue')->where('bookings.status', '!=', 'cancelled');
        if ($basis === 'departure_date') {
            $q->whereHas('departure', fn ($d) => $d->whereBetween('departs_at', [$c->fromWall(), $c->toWall()]));
        } else {
            self::inRange($q, $c);
        }

        return ['value' => self::money((clone $q)->sum(DB::raw('total_amount - discount_amount'))), 'note' => (clone $q)->count().' bookings', 'url' => self::url('bookings.index', $basis === 'departure_date' ? [] : self::bookedRange($c))];
    }

    private static function m_fin_payments_received(Context $c): array
    {
        $q = self::payments($c)->where('booking_payments.status', 'confirmed')->whereBetween('paid_on', [$c->fromDate(), $c->toDate()]);

        return ['value' => self::money((clone $q)->sum('amount')), 'note' => (clone $q)->count().' payments', 'url' => self::url('payments.index', ['tab' => 'ledger', 'from' => $c->fromDate(), 'to' => $c->toDate(), 'kind' => 'payment', 'status' => 'confirmed'])];
    }

    private static function activeBalances(Context $c): Builder
    {
        return self::bookings($c, 'payments')->where('bookings.status', '!=', 'cancelled')->where('outstanding_amount', '>', 0);
    }

    private static function m_fin_outstanding_balances(Context $c): array
    {
        $q = self::activeBalances($c);
        // When each unpaid amount falls due, from each booking's own schedule (the "Payment collection" bar).
        $today = TripTime::today();
        $in7 = now(TripTime::tz())->addDays(7)->toDateString();
        $in30 = now(TripTime::tz())->addDays(30)->toDateString();
        $b = ['overdue' => 0.0, 'today' => 0.0, 'week' => 0.0, 'month' => 0.0, 'later' => 0.0];
        foreach ((clone $q)->get(['bookings.id', 'amount_paid', 'outstanding_amount', 'payment_plan', 'balance_due_date']) as $booking) {
            $sch = self::schedule($booking, $today);
            $b['overdue'] += $sch['overdue'];
            $left = (float) $booking->outstanding_amount - $sch['overdue'];
            foreach ($sch['due'] as [$date, $amount]) {
                $key = $date === $today ? 'today' : ($date <= $in7 ? 'week' : ($date <= $in30 ? 'month' : 'later'));
                $b[$key] += $amount;
                $left -= $amount;
            }
            if ($left > 0.009) {
                $b['later'] += $left; // no date set: counted as later
            }
        }
        $labels = ['overdue' => 'Overdue', 'today' => 'Due today', 'week' => 'Next 7 days', 'month' => '8–30 days', 'later' => '30+ days'];
        $tabs = ['overdue' => 'overdue', 'today' => 'outstanding', 'week' => 'outstanding', 'month' => 'outstanding', 'later' => 'outstanding'];

        return [
            'value' => self::money((clone $q)->sum('outstanding_amount')), 'note' => (clone $q)->count().' bookings', 'customers' => (clone $q)->distinct()->count('customer_id'),
            'buckets' => array_map(fn ($k) => ['key' => $k, 'label' => $labels[$k], 'value' => round($b[$k], 2), 'url' => self::url('payments.index', ['tab' => $tabs[$k]])], array_keys($b)),
            'url' => self::url('payments.index', ['tab' => 'outstanding']),
        ];
    }

    /**
     * Each booking's own schedule (guide: due dates from the booking's payment schedule, not generic timestamps).
     * With an instalment plan: deposit, then each instalment; payments so far cover them in order. Without one:
     * the whole balance on balance_due_date.
     *
     * @return array{overdue: float, due: list<array{0: string, 1: float}>, since: ?string}
     */
    public static function schedule(Booking $b, string $today): array
    {
        $paid = (float) $b->amount_paid;
        $outstanding = (float) $b->outstanding_amount;
        $plan = is_array($b->payment_plan) ? $b->payment_plan : null;
        if (!$plan || empty($plan['items'])) {
            $date = $b->balance_due_date?->toDateString();
            if (!$date) {
                return ['overdue' => 0.0, 'due' => [], 'since' => null];
            }

            return $date < $today ? ['overdue' => $outstanding, 'due' => [], 'since' => $date] : ['overdue' => 0.0, 'due' => [[$date, $outstanding]], 'since' => null];
        }
        // A price change after the plan was accepted moves the last payments (InstalmentPlan::fit), so the steps add up to what is owed.
        $plan = \App\Support\InstalmentPlan::fit($plan, \App\Support\Money::add($b->amount_paid, $b->outstanding_amount));
        $steps = [[(string) ($plan['registered_on'] ?? $today), (float) ($plan['deposit'] ?? 0)]];
        foreach ($plan['items'] as $item) {
            $steps[] = [(string) $item['due_date'], (float) $item['amount']];
        }
        $covered = $paid;
        $overdue = 0.0;
        $due = [];
        $since = null;
        foreach ($steps as [$date, $amount]) {
            $left = max(0.0, $amount - $covered);
            $covered = max(0.0, $covered - $amount);
            if ($left <= 0) {
                continue;
            }
            if ($date < $today) {
                $overdue += $left;
                $since ??= $date;
            } else {
                $due[] = [$date, $left];
            }
        }
        // Past the final payment date everything still owed is overdue.
        if (!empty($plan['final_due_date']) && $plan['final_due_date'] < $today) {
            $overdue = $outstanding;
            $due = [];
            $since ??= $plan['final_due_date'];
        }
        $overdue = min($overdue, $outstanding);

        return ['overdue' => $overdue, 'due' => $due, 'since' => $overdue > 0 ? $since : null];
    }

    /** @return Collection<int, array{booking: Booking, overdue: float, due: array}> */
    private static function schedules(Context $c, ?bool $withPlan = null): Collection
    {
        $today = TripTime::today();

        return self::activeBalances($c)->when($withPlan !== null, fn ($q) => $withPlan ? $q->whereNotNull('payment_plan') : $q->whereNull('payment_plan'))
            ->get(['id', 'customer_id', 'amount_paid', 'outstanding_amount', 'payment_plan', 'balance_due_date'])
            ->map(fn (Booking $b) => ['booking' => $b] + self::schedule($b, $today));
    }

    private static function m_fin_overdue_payments(Context $c): array
    {
        $rows = self::schedules($c)->filter(fn ($s) => $s['overdue'] > 0);

        return ['value' => self::money($rows->sum('overdue')), 'note' => $rows->count().' bookings', 'customers' => $rows->pluck('booking.customer_id')->unique()->count(), 'url' => self::url('payments.index', ['tab' => 'outstanding', 'overdue' => 1])];
    }

    private static function dueWithin(Context $c, int $days, ?bool $withPlan = null): array
    {
        $today = TripTime::today();
        $end = now(TripTime::tz())->addDays($days)->toDateString();
        $amount = 0.0;
        $bookings = 0;
        $perDay = [];
        foreach (self::schedules($c, $withPlan) as $s) {
            $due = collect($s['due'])->filter(fn ($d) => $d[0] >= $today && $d[0] <= $end);
            $sum = $due->sum(fn ($d) => $d[1]);
            if ($sum > 0) {
                $amount += $sum;
                $bookings++;
            }
            foreach ($due as [$date, $part]) {
                $perDay[$date] = [($perDay[$date][0] ?? 0) + $part, ($perDay[$date][1] ?? 0) + 1];
            }
        }
        ksort($perDay);

        return [$amount, $bookings, $end, $perDay];
    }

    private static function m_fin_expected_payments(Context $c): array
    {
        $days = max(1, (int) $c->option('days', 30));
        [$amount, $n, $end, $perDay] = self::dueWithin($c, $days);

        return ['value' => self::money($amount), 'note' => "{$n} bookings · next {$days} days", 'url' => self::url('payments.index', ['tab' => 'outstanding', 'due_from' => TripTime::today(), 'due_to' => $end]),
            'events' => self::dueEvents($perDay), 'calendarTo' => $end];
    }

    private static function m_fin_deposits_received(Context $c): array
    {
        $q = self::inRange(self::bookings($c, 'payments'), $c)->where('bookings.status', '!=', 'cancelled')->where('deposit_amount', '>', 0);
        $value = (clone $q)->sum(DB::raw('least(deposit_amount, amount_paid)'));

        return ['value' => self::money($value), 'note' => (clone $q)->whereColumn('amount_paid', '>=', 'deposit_amount')->count().' deposits paid in full', 'url' => self::url('payments.index', ['tab' => 'ledger'])];
    }

    private static function m_fin_pending_deposits(Context $c): array
    {
        $q = self::bookings($c, 'payments')->where('bookings.status', '!=', 'cancelled')->where('deposit_amount', '>', 0)->whereColumn('amount_paid', '<', 'deposit_amount');

        return ['value' => self::money((clone $q)->sum(DB::raw('deposit_amount - amount_paid'))), 'note' => (clone $q)->count().' bookings', 'customers' => (clone $q)->distinct()->count('customer_id'), 'url' => self::url('payments.index', ['tab' => 'outstanding'])];
    }

    private static function m_fin_upcoming_instalments(Context $c): array
    {
        $days = max(1, (int) $c->option('days', 7));
        [$amount, $n, $end, $perDay] = self::dueWithin($c, $days, true);

        return ['value' => self::money($amount), 'note' => "{$n} bookings · next {$days} days", 'url' => self::url('payments.index', ['tab' => 'outstanding', 'due_from' => TripTime::today(), 'due_to' => $end]),
            'events' => self::dueEvents($perDay), 'calendarTo' => $end];
    }

    /** Calendar entries for money due: one per day, opening that day's balances. */
    private static function dueEvents(array $perDay): array
    {
        $out = [];
        foreach ($perDay as $date => [$sum, $n]) {
            $out[] = ['date' => $date, 'amount' => round($sum, 2), 'label' => $n.' '.($n === 1 ? 'payment' : 'payments').' due',
                'url' => self::url('payments.index', ['tab' => 'outstanding', 'due_from' => $date, 'due_to' => $date])];
        }

        return $out;
    }

    private static function m_fin_overdue_instalments(Context $c): array
    {
        $rows = self::schedules($c, true)->filter(fn ($s) => $s['overdue'] > 0);

        return ['value' => self::money($rows->sum('overdue')), 'note' => $rows->count().' bookings on a plan', 'url' => self::url('payments.index', ['tab' => 'outstanding', 'overdue' => 1])];
    }

    private static function m_fin_refunds_issued(Context $c): array
    {
        $q = self::payments($c, 'refund')->where('booking_payments.status', 'confirmed')->whereBetween('paid_on', [$c->fromDate(), $c->toDate()]);

        return ['value' => self::money((clone $q)->sum('amount')), 'note' => (clone $q)->count().' refunds', 'url' => self::url('payments.index', ['tab' => 'ledger', 'kind' => 'refund', 'from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    private static function m_fin_pending_refunds(Context $c): array
    {
        $q = self::payments($c, 'refund')->where('booking_payments.status', 'pending');

        return ['value' => self::money((clone $q)->sum('amount')), 'note' => (clone $q)->count().' refunds', 'url' => self::url('payments.index', ['tab' => 'ledger', 'kind' => 'refund', 'status' => 'pending'])];
    }

    protected static function expenses(Context $c)
    {
        $tours = self::tourIds($c);
        $q = DB::table('expenses')->where('status', 'approved')->whereBetween('spent_on', [$c->fromDate(), $c->toDate()]);
        if ($tours !== null) {
            $q->whereIn('tour_departure_id', TourDeparture::whereIn('tour_id', $tours)->pluck('id'));
        }

        return $q;
    }

    private static function m_fin_total_expenses(Context $c): array
    {
        $q = self::expenses($c);

        return ['value' => self::money((clone $q)->sum('amount')), 'note' => (clone $q)->count().' expenses', 'url' => self::url('expenses.index', ['from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    /** Finance totals for the departures leaving in the period (inside the filters). */
    private static function tripFinance(Context $c): array
    {
        $ids = self::departsIn(self::departures($c, 'profit'), $c)->where('tour_departures.status', '!=', 'cancelled')->pluck('tour_departures.id')->all();
        $rows = Finance::forDepartures($ids);

        return ['trips' => count($ids), 'rows' => $rows] + Finance::sum($rows);
    }

    private static function m_fin_gross_profit(Context $c): array
    {
        $f = self::tripFinance($c);

        return ['value' => self::money($f['projected']), 'note' => $f['trips'].' trips incl. upcoming · sales '.self::moneyText($f['booked']).' · costs '.self::moneyText(Money::add($f['expenses'], $f['commissions'])), 'url' => self::url('finance.index', ['from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    private static function m_fin_net_profit(Context $c): array
    {
        $url = self::url('finance.index', ['from' => $c->fromDate(), 'to' => $c->toDate()]);
        if (self::tourIds($c) !== null || (int) $c->option('location')) {
            // A trip category or departure point is chosen: the trips run inside it; company overhead is not split by trip.
            $ids = self::departsIn(self::departures($c, 'profit'), $c)->where('tour_departures.status', '!=', 'cancelled')
                ->where('tour_departures.departs_at', '<', TripTime::now())->pluck('tour_departures.id')->all();
            $left = Finance::sum(Finance::forDepartures($ids));

            return ['value' => self::money($left['cash_position']), 'note' => 'Only trips already run ('.count($ids).') · overhead not included', 'url' => $url];
        }
        $d = Finance::dashboard(['from' => $c->fromDate(), 'to' => $c->toDate()]);

        return ['value' => self::money($d['net_profit']), 'note' => 'Only trips already run ('.$d['trips_left'].') · less overhead '.self::moneyText($d['overhead']), 'url' => $url];
    }

    private static function m_fin_profit_margin(Context $c): array
    {
        $f = self::tripFinance($c);
        $booked = (float) $f['booked'];

        return ['value' => $booked > 0 ? round((float) $f['projected'] / $booked * 100, 1) : null, 'note' => self::moneyText($f['projected']).' of '.self::moneyText($f['booked']), 'url' => self::url('finance.index', ['from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    private static function m_fin_partner_commissions(Context $c): array
    {
        $tours = self::tourIds($c);
        $q = DB::table('partner_commissions')->where('status', '!=', 'reversed')->whereBetween('created_at', [$c->fromUtc(), $c->toUtc()])
            ->when($tours !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('tour_departure_id', TourDeparture::whereIn('tour_id', $tours)->pluck('id')) // volume bonuses
                ->orWhereIn('booking_id', DB::table('bookings')->whereIn('tour_id', $tours)->select('id'))));

        return ['value' => self::money((clone $q)->sum('amount')), 'note' => (clone $q)->count().' commissions', 'url' => self::url('partners.index')];
    }

    private static function m_fin_rev_per_pax(Context $c): array
    {
        $f = self::tripFinance($c);

        return ['value' => $f['passengers'] ? self::money((float) $f['booked'] / $f['passengers']) : null, 'note' => $f['passengers'].' passengers', 'url' => self::url('finance.index', ['from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    private static function m_fin_profit_per_trip(Context $c): array
    {
        $f = self::tripFinance($c);
        // Per trip, for the "Trip profitability" table: most profitable first.
        $deps = TourDeparture::with('tour')->whereKey(array_keys($f['rows']))->get()->keyBy('id');
        $rows = collect($f['rows'])->filter(fn ($r) => (float) $r['booked'] > 0)->map(function ($r, $id) use ($deps) {
            $d = $deps[$id] ?? null;
            $booked = (float) $r['booked'];
            $costs = (float) $r['expenses'] + (float) $r['commissions'];

            return [
                'label' => $d ? self::niceName($d->tour?->name) : 'Trip #'.$id, 'sub' => $d?->departs_at?->format('D, M j'),
                'sales' => self::money($booked), 'expenses' => self::money($costs), 'profit' => self::money((float) $r['projected']),
                'margin' => $booked > 0 ? round((float) $r['projected'] / $booked * 100, 1) : null,
                'url' => self::url('departures.finance', ['departure' => $id]),
            ];
        })->sortByDesc('profit')->take((int) $c->option('limit', 10))->values()->all();

        return [
            'value' => $f['trips'] ? self::money((float) $f['projected'] / $f['trips']) : null, 'note' => $f['trips'].' trips',
            'rows' => $rows, 'columns' => ['label' => 'Trip', 'sales' => 'Sales', 'expenses' => 'Expenses', 'profit' => 'Projected profit', 'margin' => 'Margin'],
            'columnUnits' => ['sales' => 'money', 'expenses' => 'money', 'profit' => 'money', 'margin' => 'percent'],
            'url' => self::url('finance.index', ['from' => $c->fromDate(), 'to' => $c->toDate()]),
        ];
    }

    private static function m_fin_method_breakdown(Context $c): array
    {
        $rows = self::payments($c)->where('booking_payments.status', 'confirmed')->whereBetween('paid_on', [$c->fromDate(), $c->toDate()])
            ->groupBy('method')->selectRaw('method, sum(amount) total, count(*) n')->orderByDesc('total')->get();
        $total = (float) $rows->sum('total');

        return ['value' => self::money($total), 'valueUnit' => 'money', 'rows' => $rows->map(fn ($r) => [
            'label' => BookingPayment::METHODS[$r->method] ?? ucfirst((string) $r->method), 'value' => self::money($r->total), 'unit' => 'money', 'sub' => $r->n.' payments',
            'url' => self::url('payments.index', ['tab' => 'ledger', 'method' => $r->method, 'from' => $c->fromDate(), 'to' => $c->toDate()]),
        ])->values()->all(), 'url' => self::url('payments.index', ['tab' => 'ledger'])];
    }

    private static function byMethod(Context $c, array $methods, ?string $why = null): array
    {
        if ($why && !self::payments($c)->whereIn('method', $methods)->exists()) {
            return ['value' => 0.0, 'note' => $why, 'url' => self::url('payments.index', ['tab' => 'ledger'])];
        }
        $q = self::payments($c)->where('booking_payments.status', 'confirmed')->whereIn('method', $methods)->whereBetween('paid_on', [$c->fromDate(), $c->toDate()]);

        return ['value' => self::money((clone $q)->sum('amount')), 'note' => (clone $q)->count().' payments', 'url' => self::url('payments.index', ['tab' => 'ledger', 'method' => $methods[0], 'from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    private static function m_fin_cash_received(Context $c): array { return self::byMethod($c, ['cash']); }
    private static function m_fin_etransfer_received(Context $c): array { return self::byMethod($c, ['etransfer']); }
    private static function m_fin_card_received(Context $c): array { return self::byMethod($c, ['card', 'credit_card', 'debit_card'], 'Card is not a payment method in the ledger yet'); }

    // ── C. Tours & Operations ───────────────────────────────────────────────────────────────────

    /** Upcoming departures with booked / held / free seats (the guide's "Upcoming departures" table). */
    private static function m_ops_upcoming_trips(Context $c): array
    {
        $limit = max(3, min(50, (int) $c->option('limit', 8)));
        $deps = self::upcoming($c, 'passenger_lists')->with(['tour.translations', 'tour.categories.translations', 'staff'])->orderBy('departs_at')->limit($limit)->get();
        $pax = BookingPassenger::query()->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')->whereIn('bookings.tour_departure_id', $deps->pluck('id'))
            ->where('bookings.status', '!=', 'cancelled')->groupBy('bookings.tour_departure_id')->selectRaw('bookings.tour_departure_id id, count(*) n')->pluck('n', 'id');
        $sort = $c->option('sort', 'date');
        $rows = $deps->map(function (TourDeparture $d) use ($pax) {
            $taken = (int) $d->reserved_seats;
            $cap = max(0, (int) $d->capacity);
            $leader = $d->staff->firstWhere('role', 'leader');

            return [
                'label' => self::tripLabel($d),
                'sub' => $d->tour?->categories->first()?->trip_type_label,
                'date' => TripTime::local($d->departs_at)?->format('D, M j · g:i A'),
                'booked' => $taken - (int) $d->held_seats,
                'held' => (int) $d->held_seats,
                'free' => max(0, $cap - $taken),
                'capacity' => $cap,
                'passengers' => (int) ($pax[$d->id] ?? 0),
                'occupancy' => $cap ? round($taken / $cap * 100) : 0,
                'leader' => $leader ? true : false,
                'value' => $cap ? round($taken / $cap * 100) : 0,
            ];
        });
        $rows = match ($sort) {
            'occupancy' => $rows->sortByDesc('occupancy'),
            'free' => $rows->sortBy('free'),
            default => $rows,
        };

        // Calendar: every departure in the window (not only the first N rows of the table).
        $events = self::upcoming($c, 'passenger_lists')->with('tour.translations')->orderBy('departs_at')->limit(120)->get()
            ->map(fn (TourDeparture $d) => ['date' => TripTime::local($d->departs_at)?->toDateString(), 'label' => self::tripLabel($d),
                'sub' => TripTime::local($d->departs_at)?->format('g:i A').' · '.max(0, (int) $d->capacity - (int) $d->reserved_seats).' seats free',
                'url' => self::url('tour-departures.passengers', ['departure' => $d->id])])->filter(fn ($e) => $e['date'])->values()->all();

        return ['value' => $deps->count(), 'columns' => ['label' => 'Trip', 'date' => 'Date', 'booked' => 'Booked', 'held' => 'Held', 'free' => 'Available', 'occupancy' => 'Occupancy'],
            'rows' => $rows->values()->all(), 'note' => 'Next '.(int) $c->option('days', 30).' days', 'url' => self::url('tours.index'),
            'events' => $events, 'calendarTo' => now(TripTime::tz())->addDays(max(1, (int) $c->option('days', 30)))->toDateString()];
    }

    private static function dayDepartures(Context $c, int $offset): Builder
    {
        $day = now(TripTime::tz())->addDays($offset);

        return self::departures($c)->whereNotIn('tour_departures.status', ['cancelled'])->whereBetween('departs_at', [$day->copy()->startOfDay()->format('Y-m-d H:i:s'), $day->copy()->endOfDay()->format('Y-m-d H:i:s')]);
    }

    private static function m_ops_today_departures(Context $c): array
    {
        return ['value' => self::dayDepartures($c, 0)->count(), 'url' => self::url('my-trips.index')];
    }

    private static function m_ops_tomorrow_departures(Context $c): array
    {
        return ['value' => self::dayDepartures($c, 1)->count(), 'url' => self::url('my-trips.index')];
    }

    private static function m_ops_trips_in_progress(Context $c): array
    {
        $now = TripTime::now();
        $n = self::departures($c)->where('tour_departures.status', '!=', 'cancelled')->where('departs_at', '<=', $now)
            ->where(fn ($q) => $q->where('returns_at', '>=', $now)->orWhere(fn ($w) => $w->whereNull('returns_at')->where('departs_at', '>=', now(TripTime::tz())->startOfDay()->format('Y-m-d H:i:s'))))->count();

        return ['value' => $n, 'url' => self::url('my-trips.index')];
    }

    private static function m_ops_completed_trips(Context $c): array
    {
        $n = self::departsIn(self::departures($c), $c)->where('tour_departures.status', '!=', 'cancelled')->where('departs_at', '<', TripTime::now())->count();

        return ['value' => $n, 'url' => self::url('tours.index')];
    }

    private static function m_ops_cancelled_trips(Context $c): array
    {
        return ['value' => self::departsIn(self::departures($c), $c)->where('tour_departures.status', 'cancelled')->count(), 'url' => self::url('tours.index')];
    }

    private static function m_ops_fully_booked(Context $c): array
    {
        $q = self::upcoming($c)->where('capacity', '>', 0)->whereColumn('reserved_seats', '>=', 'capacity');

        return ['value' => $q->count(), 'note' => 'next '.(int) $c->option('days', 30).' days', 'url' => self::url('waitlist.index')];
    }

    private static function m_ops_available_seats_trips(Context $c): array
    {
        return ['value' => self::upcoming($c)->whereColumn('reserved_seats', '<', 'capacity')->count(), 'note' => 'next '.(int) $c->option('days', 30).' days', 'url' => self::url('tours.index')];
    }

    private static function m_ops_low_occupancy(Context $c): array
    {
        $threshold = max(1, min(100, (int) $c->option('threshold', 60)));
        $n = self::upcoming($c)->where('capacity', '>', 0)->whereRaw('reserved_seats * 100 < capacity * ?', [$threshold])->count();

        return ['value' => $n, 'note' => "below {$threshold}% · next ".(int) $c->option('days', 30).' days', 'url' => self::url('tours.index')];
    }

    private static function m_ops_below_min_pax(Context $c): array
    {
        $min = (int) $c->option('min_passengers', 0);
        if ($min <= 0) {
            return self::unavailable('Set the minimum number of passengers in this widget\'s settings (Filters → Minimum passengers).');
        }
        $n = self::upcoming($c)->where('reserved_seats', '<', $min)->count();

        return ['value' => $n, 'note' => "fewer than {$min} passengers", 'url' => self::url('tours.index')];
    }

    private static function m_ops_total_available_seats(Context $c): array
    {
        return ['value' => (int) self::upcoming($c)->sum(DB::raw('greatest(capacity - reserved_seats, 0)')), 'note' => self::upcoming($c)->count().' departures', 'url' => self::url('tours.index')];
    }

    private static function m_ops_total_reserved_seats(Context $c): array
    {
        $q = self::upcoming($c);

        return ['value' => (int) (clone $q)->sum('reserved_seats'), 'note' => (int) (clone $q)->sum('held_seats').' of them held', 'url' => self::url('tours.index')];
    }

    private static function m_ops_avg_occupancy_rate(Context $c): array
    {
        $q = self::upcoming($c)->where('capacity', '>', 0);
        $cap = (int) (clone $q)->sum('capacity');
        $taken = (int) (clone $q)->sum('reserved_seats');

        return ['value' => $cap ? round($taken / $cap * 100, 1) : null, 'note' => "{$taken} of {$cap} seats", 'progress' => [$taken, $cap], 'url' => self::url('tours.index')];
    }

    private static function m_ops_unassigned_vehicles(Context $c): array
    {
        $days = (int) $c->option('days', 14);
        $n = self::upcoming($c, 'seating')->whereNotExists(fn ($s) => $s->from('departure_vehicles')->whereColumn('departure_vehicles.tour_departure_id', 'tour_departures.id'))->count();

        return ['value' => $n, 'note' => 'next '.(int) $c->option('days', 30).' days', 'url' => self::url('tours.index')];
    }

    private static function withoutStaff(Context $c, string $role): int
    {
        return self::upcoming($c, 'passenger_lists')->whereNotExists(fn ($s) => $s->from('departure_staff')->whereColumn('departure_staff.tour_departure_id', 'tour_departures.id')->where('role', $role))->count();
    }

    private static function m_ops_unassigned_drivers(Context $c): array
    {
        return ['value' => self::withoutStaff($c, 'driver'), 'note' => 'next '.(int) $c->option('days', 30).' days', 'url' => self::url('tours.index')];
    }

    private static function m_ops_unassigned_leaders(Context $c): array
    {
        return ['value' => self::withoutStaff($c, 'leader'), 'note' => 'next '.(int) $c->option('days', 30).' days', 'url' => self::url('tours.index')];
    }

    private static function m_ops_missing_passenger_info(Context $c): array
    {
        $deps = self::upcoming($c, 'passenger_lists')->pluck('tour_departures.id');
        $n = self::bookings($c, 'passenger_lists')->whereIn('tour_departure_id', $deps)->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereNull('emergency_contact_phone')->orWhere('emergency_contact_phone', '')
                ->orWhere(fn ($w) => $w->where(fn ($p) => $p->whereNull('phone')->orWhere('phone', ''))->whereDoesntHave('passengers', fn ($p) => $p->whereNotNull('phone')->where('phone', '!=', ''))))
            ->count();

        return ['value' => $n, 'note' => 'bookings · next '.(int) $c->option('days', 30).' days', 'url' => self::url('bookings.index')];
    }

    private static function m_ops_unassigned_seats(Context $c): array
    {
        $deps = self::upcoming($c, 'seating')->whereExists(fn ($s) => $s->from('departure_vehicles')->whereColumn('departure_vehicles.tour_departure_id', 'tour_departures.id'))->pluck('tour_departures.id');
        $n = BookingPassenger::query()->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')->whereIn('bookings.tour_departure_id', $deps)
            ->where('bookings.status', '!=', 'cancelled')->where(fn ($q) => $q->whereNull('booking_passengers.departure_vehicle_id')->orWhereNull('booking_passengers.seat_number'))->count();

        return ['value' => $n, 'note' => 'passengers on trips with a bus', 'url' => self::url('tours.index')];
    }

    private static function rooms(Context $c, bool $cruise): array
    {
        $deps = self::upcoming($c, 'passenger_lists')->whereHas('tour', fn ($t) => $cruise ? $t->where('is_cruise', true) : $t->where('is_cruise', false)->where('duration_days', '>', 1))->pluck('tour_departures.id');
        $rows = BookingPassenger::query()->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')->whereIn('bookings.tour_departure_id', $deps)
            ->where('bookings.status', '!=', 'cancelled')->whereNotNull('booking_passengers.room_number')
            ->selectRaw('count(distinct concat(booking_passengers.booking_id, ":", booking_passengers.room_number)) n')->value('n');

        return ['value' => (int) $rows, 'note' => count($deps).' '.($cruise ? 'cruises' : 'multi-day trips').' · next '.(int) $c->option('days', 30).' days', 'url' => self::url('tours.index')];
    }

    private static function m_ops_hotel_rooms_required(Context $c): array { return self::rooms($c, false); }
    private static function m_ops_cruise_cabins_required(Context $c): array { return self::rooms($c, true); }

    private static function m_ops_pickup_summary(Context $c): array
    {
        $deps = self::upcoming($c, 'passenger_lists')->pluck('tour_departures.id');
        $rows = BookingPassenger::query()->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')
            ->leftJoin('pickup_points', 'pickup_points.id', '=', DB::raw('coalesce(booking_passengers.pickup_point_id, bookings.pickup_point_id)'))
            ->whereIn('bookings.tour_departure_id', $deps)->where('bookings.status', '!=', 'cancelled')
            ->groupBy('pickup_points.id', 'pickup_points.address')->selectRaw('pickup_points.address label, count(*) n')->orderByDesc('n')->limit(12)->get();

        return ['value' => (int) $rows->sum('n'), 'valueUnit' => 'count', 'rows' => $rows->map(fn ($r) => ['label' => \Illuminate\Support\Str::limit($r->label ?: 'No pickup point', 60), 'value' => (int) $r->n, 'unit' => 'count'])->all(), 'note' => 'passengers · next '.(int) $c->option('days', 30).' days'];
    }

    private static function m_ops_pax_checkin_status(Context $c): array
    {
        $deps = self::dayDepartures($c, 0)->pluck('tour_departures.id');
        $q = BookingPassenger::query()->join('bookings', 'bookings.id', '=', 'booking_passengers.booking_id')->whereIn('bookings.tour_departure_id', $deps)->where('bookings.status', '!=', 'cancelled');
        $all = (clone $q)->count();
        $in = (clone $q)->whereIn('booking_passengers.attendance_status', ['checked_in', 'boarded'])->count();

        return ['value' => $all ? round($in / $all * 100) : null, 'note' => $all ? "{$in} of {$all} passengers" : 'No trips today', 'progress' => [$in, $all], 'url' => self::url('my-trips.index')];
    }

    private static function m_ops_pending_documents(Context $c): array
    {
        return self::unavailable('Passports and visas per passenger are not recorded in the CRM yet.');
    }

    // ── D. Marketing & Customers ────────────────────────────────────────────────────────────────

    private static function m_mkt_leads_by_source(Context $c): array
    {
        $rows = self::inRange(self::leads($c), $c)->groupBy('source')->selectRaw('source, count(*) n')->orderByDesc('n')->get();

        return ['value' => (int) $rows->sum('n'), 'valueUnit' => 'count', 'rows' => $rows->map(fn ($r) => ['label' => Lead::SOURCES[$r->source] ?? ($r->source ? ucfirst($r->source) : 'Unknown'), 'value' => (int) $r->n, 'unit' => 'count',
            'url' => self::url('leads.index', ['view' => 'list', 'source' => $r->source, 'from' => $c->fromDate(), 'to' => $c->toDate()])])->all(), 'url' => self::url('leads.index', ['view' => 'list'])];
    }

    private static function sourceLeads(Context $c, string $source, array $utm): array
    {
        $q = self::inRange(self::leads($c), $c)->where(function ($w) use ($source, $utm) {
            $w->where('source', $source);
            foreach ($utm as $u) {
                $w->orWhere('utm_source', 'like', "%{$u}%");
            }
        });

        return ['value' => $q->count(), 'url' => self::url('leads.index', ['view' => 'list', 'source' => $source, 'from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    private static function m_mkt_facebook_leads(Context $c): array { return self::sourceLeads($c, 'facebook', ['facebook', 'fb', 'meta']); }
    private static function m_mkt_instagram_leads(Context $c): array { return self::sourceLeads($c, 'instagram', ['instagram', 'ig']); }
    private static function m_mkt_website_leads(Context $c): array { return self::sourceLeads($c, 'website', []); }

    private static function m_mkt_partner_referrals(Context $c): array
    {
        return ['value' => self::inRange(self::leads($c), $c)->where(fn ($w) => $w->whereNotNull('partner_id')->orWhere('source', 'referral'))->count(), 'url' => self::url('leads.index', ['view' => 'list', 'source' => 'referral'])];
    }

    private static function m_mkt_campaign_performance(Context $c): array
    {
        $campaigns = DB::table('campaigns')->whereIn('status', ['sending', 'sent'])->whereBetween(DB::raw('coalesce(started_at, created_at)'), [$c->fromUtc(), $c->toUtc()])->orderByDesc('id')->limit(8)->get();
        $stats = DB::table('messages')->where('source', 'like', 'campaign:%')->whereIn('source', $campaigns->map(fn ($x) => 'campaign:'.$x->id))
            ->groupBy('source')->selectRaw("source, count(*) sent, sum(status in ('delivered','read')) delivered, sum(status = 'failed') failed, sum(delivered_at is not null) confirmed")->get()->keyBy('source');
        $rows = $campaigns->map(function ($x) use ($stats) {
            $s = $stats['campaign:'.$x->id] ?? null;

            return ['label' => $x->name, 'sub' => ucfirst($x->channel), 'sent' => (int) ($s->sent ?? 0), 'delivered' => ($s && (int) $s->confirmed > 0) ? (int) $s->delivered : 'Not reported', 'failed' => (int) ($s->failed ?? 0),
                'value' => (int) ($s->sent ?? 0), 'url' => \Route::has('campaigns.show') ? route('campaigns.show', $x->id) : null];
        });

        return ['value' => $campaigns->count(), 'columns' => ['label' => 'Campaign', 'sent' => 'Sent', 'delivered' => 'Delivered', 'failed' => 'Failed'], 'rows' => $rows->all(), 'url' => self::url('campaigns.index')];
    }

    protected static function adSpend(Context $c): float
    {
        $id = DB::table('expense_categories')->where('key', 'marketing')->value('id');

        return $id ? (float) DB::table('expenses')->where('status', 'approved')->where('expense_category_id', $id)->whereBetween('spent_on', [$c->fromDate(), $c->toDate()])->sum('amount') : 0.0;
    }

    private static function m_mkt_advertising_spend(Context $c): array
    {
        return ['value' => self::money(self::adSpend($c)), 'note' => 'Marketing / ads expenses', 'url' => self::url('expenses.index', ['from' => $c->fromDate(), 'to' => $c->toDate()])];
    }

    private static function m_mkt_cost_per_lead(Context $c): array
    {
        $spend = self::adSpend($c);
        $n = self::inRange(self::leads($c), $c)->count();

        return ['value' => ($n && $spend) ? self::money($spend / $n) : null, 'note' => $spend ? self::moneyText($spend)." ÷ {$n} leads" : 'No advertising expenses recorded', 'url' => self::url('expenses.index')];
    }

    private static function m_mkt_cost_per_booking(Context $c): array
    {
        $spend = self::adSpend($c);
        $n = self::inRange(self::bookings($c), $c)->where('status', '!=', 'cancelled')->count();

        return ['value' => ($n && $spend) ? self::money($spend / $n) : null, 'note' => $spend ? self::moneyText($spend)." ÷ {$n} bookings" : 'No advertising expenses recorded', 'url' => self::url('expenses.index')];
    }

    private static function m_mkt_roas(Context $c): array
    {
        $spend = self::adSpend($c);
        $revenue = (float) self::inRange(self::bookings($c, 'revenue'), $c)->where('bookings.status', '!=', 'cancelled')
            ->whereExists(fn ($s) => $s->from('leads')->where(fn ($l) => $l->whereColumn('leads.booking_id', 'bookings.id')->orWhereColumn('leads.request_booking_id', 'bookings.id'))
                ->whereNull('leads.deleted_at')->where(fn ($l) => $l->whereIn('leads.source', self::PAID_SOURCES)->orWhereNotNull('leads.utm_source')))
            ->sum(DB::raw('total_amount - discount_amount'));

        return ['value' => $spend > 0 ? round($revenue / $spend * 100) : null, 'note' => $spend > 0 ? self::moneyText($revenue).' sales ÷ '.self::moneyText($spend).' spend' : 'No advertising expenses recorded', 'url' => self::url('finance.index')];
    }

    private static function m_mkt_bestselling_tours(Context $c): array
    {
        $money = Access::can($c->user, 'revenue');
        $rows = self::inRange(self::bookings($c), $c)->where('bookings.status', '!=', 'cancelled')->groupBy('tour_id')
            ->selectRaw('tour_id, sum(total_amount - discount_amount) total, sum(participant_count) pax')->orderByDesc($money ? 'total' : 'pax')->limit((int) $c->option('limit', 6))->get();
        $names = Tour::withTrashed()->with('translations')->whereIn('id', $rows->pluck('tour_id'))->get()->keyBy('id');

        return ['value' => $rows->count(), 'valueUnit' => 'count', 'rows' => $rows->map(fn ($r) => [
            'label' => \Illuminate\Support\Str::limit(self::niceName($r->tour_id ? ($names[$r->tour_id]->name ?? 'Deleted tour') : 'No tour (enquiry)'), 50),
            'value' => $money ? self::money($r->total) : (int) $r->pax, 'unit' => $money ? 'money' : 'count', 'sub' => (int) $r->pax.' passengers',
        ])->all()];
    }

    private static function m_mkt_popular_destinations(Context $c): array
    {
        $rows = self::inRange(self::bookings($c), $c)->where('bookings.status', '!=', 'cancelled')->join('tours', 'tours.id', '=', 'bookings.tour_id')
            ->groupBy('tours.destination_id')->selectRaw('tours.destination_id id, sum(participant_count) pax')->orderByDesc('pax')->limit((int) $c->option('limit', 6))->get();
        $names = DB::table('destination_translations')->whereIn('destination_id', $rows->pluck('id'))->where('locale', app()->getLocale())->pluck('name', 'destination_id');

        return ['value' => (int) $rows->sum('pax'), 'valueUnit' => 'count', 'rows' => $rows->map(fn ($r) => ['label' => $names[$r->id] ?? 'No destination', 'value' => (int) $r->pax, 'unit' => 'count', 'sub' => 'passengers'])->all()];
    }

    private static function m_mkt_customer_growth(Context $c): array
    {
        return ['value' => self::inRange(Customer::query(), $c)->whereNull('merged_into_id')->count(), 'url' => self::url('customers.index')];
    }

    private static function m_mkt_repeat_pax_percentage(Context $c): array
    {
        $q = self::inRange(self::bookings($c, 'customers'), $c)->where('status', '!=', 'cancelled')->whereNotNull('customer_id');
        $all = (clone $q)->count();
        $from = $c->fromUtc();
        $repeat = (clone $q)->whereExists(fn ($s) => $s->from('bookings as earlier')->whereColumn('earlier.customer_id', 'bookings.customer_id')->where('earlier.created_at', '<', $from))->count();

        return ['value' => $all ? round($repeat / $all * 100, 1) : null, 'note' => "{$repeat} of {$all} bookings", 'progress' => [$repeat, $all]];
    }

    private static function m_mkt_landing_page_stats(Context $c): array
    {
        $rows = self::inRange(self::leads($c), $c)->whereNotNull('landing_page_id')->groupBy('landing_page_id')->selectRaw('landing_page_id, count(*) n, sum(booking_id is not null) booked')->orderByDesc('n')->get();
        $names = DB::table('landing_pages')->whereIn('id', $rows->pluck('landing_page_id'))->pluck('name', 'id');

        return ['value' => (int) $rows->sum('n'), 'valueUnit' => 'count', 'note' => 'Page visits are not tracked; enquiries and bookings only', 'rows' => $rows->map(fn ($r) => ['label' => $names[$r->landing_page_id] ?? 'Page #'.$r->landing_page_id, 'value' => (int) $r->n, 'unit' => 'count', 'sub' => (int) $r->booked.' booked'])->all(), 'url' => self::url('landing-pages.index')];
    }

    private static function m_mkt_reg_link_stats(Context $c): array
    {
        $q = DB::table('registration_links')->whereBetween('created_at', [$c->fromUtc(), $c->toUtc()]);
        $made = (clone $q)->count();
        $opened = (clone $q)->whereNotNull('opened_at')->count();
        $booked = (clone $q)->whereNotNull('booking_id')->count();

        return ['value' => $opened ? round($booked / $opened * 100) : null, 'note' => "{$made} sent · {$opened} opened · {$booked} booked", 'progress' => [$booked, max($opened, 1)], 'url' => self::url('registration-links.index')];
    }

    private static function m_mkt_customer_segments(Context $c): array
    {
        $rows = DB::table('segments')->orderBy('name')->limit(10)->get(['id', 'name', 'description']);

        return ['value' => DB::table('segments')->count(), 'rows' => $rows->map(fn ($r) => ['label' => $r->name, 'sub' => \Illuminate\Support\Str::limit((string) $r->description, 60), 'value' => null, 'url' => \Route::has('segments.show') ? route('segments.show', $r->id) : self::url('segments.index')])->all(), 'url' => self::url('segments.index')];
    }

    private static function m_mkt_dnc_requests(Context $c): array
    {
        return ['value' => DB::table('marketing_suppressions')->whereBetween('created_at', [$c->fromUtc(), $c->toUtc()])->count(), 'url' => self::url('suppressions.index')];
    }

    private static function m_mkt_privacy_requests(Context $c): array
    {
        return ['value' => DB::table('privacy_requests')->whereIn('status', ['new', 'verified'])->count(), 'url' => self::url('privacy-requests.index')];
    }

    // ── E. Website & Administration ─────────────────────────────────────────────────────────────

    private static function tours(Context $c): Builder
    {
        $ids = self::tourIds($c);

        return Tour::query()->when($ids !== null, fn ($q) => $q->whereIn('tours.id', $ids));
    }

    private static function m_web_published_tours(Context $c): array
    {
        return ['value' => self::tours($c)->where('status', 'published')->count(), 'url' => self::url('tours.index')];
    }

    private static function m_web_draft_tours(Context $c): array
    {
        return ['value' => self::tours($c)->where('status', 'draft')->count(), 'url' => self::url('tours.index')];
    }

    private static function m_web_expired_tours(Context $c): array
    {
        $now = TripTime::now();
        $n = self::tours($c)->where('status', 'published')->whereDoesntHave('departures', fn ($d) => $d->where('departs_at', '>=', $now)->whereNotIn('status', ['cancelled', 'hidden']))->count();

        return ['value' => $n, 'note' => 'published, no upcoming date', 'url' => self::url('tours.index')];
    }

    private static function m_web_scheduled_pubs(Context $c): array
    {
        return self::unavailable('Tours cannot be scheduled to publish later yet — they are published or draft.');
    }

    private static function m_web_enquiries(Context $c): array
    {
        $contacts = Contact::query()->whereBetween('created_at', [$c->fromUtc(), $c->toUtc()])->count();
        $leads = self::inRange(self::leads($c), $c)->where('source', 'website')->count();

        return ['value' => $contacts + $leads, 'note' => "{$leads} website leads · {$contacts} contact messages", 'url' => self::url('leads.index', ['view' => 'list', 'source' => 'website'])];
    }

    private static function m_web_visitors_count(Context $c): array
    {
        return self::unavailable('Integration not connected. Website visitor analytics (e.g. Google Analytics) is not connected to the CRM.');
    }

    private static function m_web_seo_issues(Context $c): array
    {
        $locale = app()->getLocale();
        $n = self::tours($c)->where('status', 'published')->where(fn ($q) => $q->whereNull('main_image')->orWhere('main_image', '')
            ->orWhereDoesntHave('translations', fn ($t) => $t->where('locale', $locale)->whereNotNull('meta_title')->where('meta_title', '!=', '')->whereNotNull('meta_description')->where('meta_description', '!=', '')))->count();

        return ['value' => $n, 'note' => 'published tours to fix', 'url' => self::url('tours.index')];
    }

    private static function m_web_missing_tour_info(Context $c): array
    {
        $hasItinerary = Schema::hasTable('tour_itinerary_days');
        $n = self::tours($c)->where('status', 'published')->where(function ($q) use ($hasItinerary) {
            $q->whereNull('main_image')->orWhere('main_image', '');
            if ($hasItinerary) {
                $q->orWhereNotExists(fn ($s) => $s->from('tour_itinerary_days')->whereColumn('tour_itinerary_days.tour_id', 'tours.id'));
            }
        })->count();

        return ['value' => $n, 'url' => self::url('tours.index')];
    }

    private static function m_web_failed_emails(Context $c): array
    {
        $n = DB::table('messages')->where('status', 'failed')->whereBetween('created_at', [$c->fromUtc(), $c->toUtc()])->count()
            + ActivityLog::where('action', 'email_failed')->whereBetween('created_at', [$c->fromUtc(), $c->toUtc()])->count();

        return ['value' => $n, 'url' => self::url('activity-log.index', ['action' => 'email_failed'])];
    }

    private static function m_web_pending_emails(Context $c): array
    {
        $queued = DB::table('messages')->where('status', 'queued')->count();
        $jobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;

        return ['value' => $queued + $jobs, 'note' => "{$queued} messages · {$jobs} queue jobs", 'url' => self::url('messages.index')];
    }

    private static function m_web_recently_updated(Context $c): array
    {
        $rows = self::tours($c)->with('translations')->where('updated_at', '>=', now()->subHours(48))->orderByDesc('updated_at')->limit(8)->get();

        return ['value' => $rows->count(), 'rows' => $rows->map(fn ($t) => ['label' => \Illuminate\Support\Str::limit(self::niceName($t->name), 50), 'sub' => $t->updated_at->diffForHumans(), 'value' => null, 'url' => \Route::has('tours.edit') ? route('tours.edit', $t->id) : null])->all(), 'url' => self::url('tours.index')];
    }

    private static function m_web_staff_activity(Context $c): array
    {
        if (!Access::userCan($c->user, 'list-activity-log')) {
            return self::unavailable('Needs the Activity history permission.');
        }
        $rows = ActivityLog::query()->where('actor_type', '!=', 'system')->latest('created_at')->limit((int) $c->option('limit', 8))->get();

        return ['value' => $rows->count(), 'rows' => $rows->map(fn ($r) => ['label' => self::activitySentence($r), 'icon' => self::activityIcon((string) $r->action, (string) $r->subject_type), 'when' => $r->created_at?->diffForHumans(null, true, true).' ago', 'value' => null])->all(), 'url' => self::url('activity-log.index')];
    }

    private static function m_web_pending_admin_tasks(Context $c): array
    {
        $perms = collect(\App\Support\Alerts::TYPES)->map(fn ($t) => $t[3])->unique()->filter(fn ($p) => Access::userCan($c->user, $p))->values();
        $n = DB::table('staff_alerts')->whereNull('completed_at')->whereIn('permission', $perms)->count();

        return ['value' => $n, 'url' => self::url('alerts.index')];
    }

    /** "Super Admin updated dashboard QA test", "Super Admin hid alert Lead not answered: …". */
    protected static function activitySentence($r): string
    {
        $verbs = ['dismissed_alert' => 'hid alert', 'dashboard_access_changed' => 'changed', 'dashboard_access_reset' => 'reset', 'status_changed' => 'changed the status of',
            'payment_recorded' => 'recorded a payment on', 'payment_confirmed' => 'confirmed a payment on', 'refund_recorded' => 'recorded a refund on'];
        $action = (string) $r->action;
        $verb = $verbs[$action] ?? str_replace('_', ' ', $action);
        $type = $r->subject_type ? strtolower(trim(preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename((string) $r->subject_type)))) : null;
        $changes = is_array($r->changes) ? $r->changes : (json_decode((string) $r->changes, true) ?: []);
        $label = $r->subject_label ?: (isset($changes['alert_rule']) ? $changes['alert_rule'].' alert rule' : (isset($changes['alert']) ? trim($changes['alert'].': '.($changes['item'] ?? '')) : null));
        $object = $label ? (($type && !str_contains(strtolower($label), $type) ? $type.' ' : '').$label) : ($type ? 'a '.$type : 'a setting');

        return trim(($r->actor_name ?: 'Someone').' '.$verb.' '.$object);
    }

    /** A small icon for an activity row (the owner's design shows one per event). */
    protected static function activityIcon(string $action, string $subject): string
    {
        $hay = strtolower($action.' '.class_basename($subject));
        foreach (['payment' => 'ri-money-dollar-circle-line', 'refund' => 'ri-money-dollar-circle-line', 'hold' => 'ri-timer-line', 'link' => 'ri-links-line',
            'customer' => 'ri-user-add-line', 'lead' => 'ri-user-star-line', 'assign' => 'ri-user-settings-line', 'staff' => 'ri-user-settings-line',
            'booking' => 'ri-calendar-check-line', 'email' => 'ri-mail-line', 'message' => 'ri-mail-line', 'tour' => 'ri-map-pin-line', 'departure' => 'ri-map-pin-line',
            'expense' => 'ri-bill-line', 'login' => 'ri-login-box-line', 'deleted' => 'ri-delete-bin-line'] as $needle => $icon) {
            if (str_contains($hay, $needle)) {
                return $icon;
            }
        }

        return 'ri-history-line';
    }
}
