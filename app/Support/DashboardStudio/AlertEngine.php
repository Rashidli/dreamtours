<?php

namespace App\Support\DashboardStudio;

use App\Mail\DashboardAlertsDigest;
use App\Models\Booking;
use App\Models\DashboardAlertEvent;
use App\Models\DashboardAlertRule;
use App\Models\Lead;
use App\Models\SeatHold;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\Finance;
use App\Support\TripTime;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Alerts & Reminders (guide step 5). Each rule looks at one kind of record (its subject) and keeps the records
 * that meet all (AND) or any (OR) of its conditions. A match opens one event per record; when the record no longer
 * matches, the event resolves by itself on the next check. Checks run from the scheduler (dashboard:alerts) and,
 * while there is no cron, at most every CHECK_MINUTES when staff open the dashboard.
 *
 * Evaluation is company-wide (global scopes off); who sees an event is decided when it is read (visibleFor).
 */
class AlertEngine
{
    public const CHECK_MINUTES = 5;

    public const PRIORITIES = ['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];
    public const REPEAT = ['once' => 'Once, when it starts', 'daily' => 'Daily while open', 'weekly' => 'Weekly while open'];

    public const OPERATORS = [
        'lt' => 'is less than', 'lte' => 'is at most', 'gt' => 'is more than', 'gte' => 'is at least', 'eq' => 'is', 'neq' => 'is not',
    ];

    /**
     * subject => [label, dashboard access domain, fields]. Field: [label, type (number|bool|choice), unit].
     * Only departures within LOOKAHEAD days and records still open are looked at.
     */
    public const SUBJECTS = [
        'departure' => ['Upcoming departures', 'bookings', [
            'days_until_departure' => ['Days until departure', 'number', 'days'],
            'occupancy_percentage' => ['Occupancy', 'number', '%'],
            'seats_left' => ['Seats left', 'number', 'seats'],
            'seats_taken' => ['Seats taken', 'number', 'seats'],
            'capacity' => ['Capacity', 'number', 'seats'],
            'has_leader' => ['Tour leader assigned', 'bool', ''],
            'has_driver' => ['Driver assigned', 'bool', ''],
            'has_vehicle' => ['Vehicle assigned', 'bool', ''],
            'missing_passenger_details' => ['Bookings missing passenger details', 'number', 'bookings'],
            'net_margin_percentage' => ['Margin (sales minus costs)', 'number', '%'],
            'trip_category' => ['Trip category', 'choice', ''],
        ]],
        'balance' => ['Bookings with a balance', 'payments', [
            'days_overdue' => ['Days past the due date', 'number', 'days'],
            'amount_overdue' => ['Amount overdue', 'number', 'CAD'],
            'days_until_due' => ['Days until the next payment', 'number', 'days'],
            'amount_due_next' => ['Next payment amount', 'number', 'CAD'],
            'amount_outstanding' => ['Balance outstanding', 'number', 'CAD'],
            'on_instalment_plan' => ['On an instalment plan', 'bool', ''],
            'trip_category' => ['Trip category', 'choice', ''],
        ]],
        'lead' => ['Leads not yet contacted', 'marketing', [
            'hours_waiting' => ['Hours waiting', 'number', 'hours'],
            'source' => ['Source', 'choice', ''],
            'trip_category' => ['Trip category', 'choice', ''],
        ]],
        'hold' => ['Active seat holds', 'bookings', [
            'minutes_left' => ['Minutes until release', 'number', 'min'],
            'seats' => ['Seats held', 'number', 'seats'],
            'trip_category' => ['Trip category', 'choice', ''],
        ]],
        'email' => ['Emails not delivered', 'website', [
            'hours_since' => ['Hours since it failed', 'number', 'hours'],
        ]],
    ];

    public const LOOKAHEAD = 60;

    /**
     * The guide's 17 rules: key => [name, subject, priority, logic, clauses, enabled, why unavailable, module, domain override].
     * Rules marked unavailable need data the CRM does not record yet; they stay off and cannot be switched on.
     */
    public const DEFAULTS = [
        'alert_payment_overdue' => ['Payment overdue', 'balance', 'high', [['days_overdue', 'gte', 1], ['on_instalment_plan', 'eq', false]]],
        'alert_upcoming_payment' => ['Payment due soon', 'balance', 'medium', [['days_until_due', 'lte', 3], ['days_until_due', 'gte', 0]]],
        'alert_instalment_overdue' => ['Instalment overdue', 'balance', 'high', [['days_overdue', 'gte', 1], ['on_instalment_plan', 'eq', true]]],
        'alert_expiring_seat_hold' => ['Seat hold expiring', 'hold', 'high', [['minutes_left', 'lte', 30]]],
        'alert_unanswered_lead' => ['Lead not answered', 'lead', 'high', [['hours_waiting', 'gt', 2]]],
        'alert_unread_message' => ['Unread customer message', null, 'medium', [], false, 'Inbound customer messages (WhatsApp / inbox) are not received in the CRM yet.'],
        'alert_low_occupancy' => ['Low occupancy', 'departure', 'medium', [['days_until_departure', 'lte', 10], ['occupancy_percentage', 'lt', 60]]],
        'alert_almost_sold_out' => ['Almost sold out', 'departure', 'low', [['seats_left', 'lt', 5], ['seats_left', 'gt', 0]]],
        'alert_below_min_passengers' => ['Below minimum passengers', 'departure', 'high', [['days_until_departure', 'lte', 7], ['seats_taken', 'lt', 10]], false, null, 'Tours have no minimum in the CRM: set "Seats taken is less than" to your minimum, then switch it on.'],
        'alert_missing_tour_leader' => ['No tour leader', 'departure', 'high', [['days_until_departure', 'lte', 5], ['has_leader', 'eq', false]]],
        'alert_missing_vehicle' => ['No vehicle', 'departure', 'high', [['days_until_departure', 'lte', 5], ['has_vehicle', 'eq', false]]],
        'alert_missing_driver' => ['No driver', 'departure', 'high', [['days_until_departure', 'lte', 3], ['has_driver', 'eq', false]]],
        'alert_missing_pax_details' => ['Passenger details missing', 'departure', 'medium', [['days_until_departure', 'lte', 3], ['missing_passenger_details', 'gt', 0]]],
        'alert_missing_travel_docs' => ['Travel documents pending', null, 'medium', [], false, 'Passports and visas per passenger are not recorded in the CRM yet.'],
        'alert_low_profit_margin' => ['Low profit margin', 'departure', 'medium', [['net_margin_percentage', 'lt', 15]]],
        'alert_high_expenses' => ['Costs over budget', null, 'high', [], false, 'Departures have no cost budget in the CRM yet, so costs cannot be compared with one.'],
        'alert_failed_email' => ['Email not delivered', 'email', 'critical', [['hours_since', 'lte', 48]]],
    ];

    /** Fields that need more than "bookings" access to be seen. */
    private const FIELD_DOMAIN = ['net_margin_percentage' => 'profit'];

    // ── Rules ────────────────────────────────────────────────────────────────────────────────

    /** Creates the 17 default rules once (and any added to DEFAULTS later). Never overwrites edits. */
    public static function ensureRules(): void
    {
        if (Cache::get('dashboard.alert-rules.seeded') === count(self::DEFAULTS)) {
            return;
        }
        $have = DashboardAlertRule::whereNotNull('key')->pluck('key')->all();
        foreach (self::DEFAULTS as $key => $d) {
            if (in_array($key, $have, true)) {
                continue;
            }
            DashboardAlertRule::create([
                'key' => $key, 'name' => $d[0], 'module' => self::moduleFor($d[1]), 'priority' => $d[2], 'enabled' => $d[4] ?? true,
                'show_on_dashboard' => true, 'show_sidebar_badge' => true, 'email_notification' => false, 'recipients' => ['roles' => ['superadmin'], 'users' => []],
                'repeat_frequency' => 'daily', 'stop_when_resolved' => true,
                'conditions' => ['subject' => $d[1], 'logic' => 'AND', 'clauses' => array_map(fn ($c) => ['field' => $c[0], 'operator' => $c[1], 'value' => $c[2]], $d[3])],
            ]);
        }
        Cache::forever('dashboard.alert-rules.seeded', count(self::DEFAULTS));
    }

    public static function moduleFor(?string $subject): string
    {
        return ['departure' => 'ops', 'balance' => 'finance', 'lead' => 'sales', 'hold' => 'sales', 'email' => 'web'][$subject] ?? 'ops';
    }

    public static function unavailable(DashboardAlertRule $rule): ?string
    {
        return $rule->key ? (self::DEFAULTS[$rule->key][5] ?? null) : null;
    }

    public static function hint(DashboardAlertRule $rule): ?string
    {
        return $rule->key ? (self::DEFAULTS[$rule->key][6] ?? null) : null;
    }

    /** The access domain a person needs to see this rule's events. */
    public static function domain(DashboardAlertRule $rule): string
    {
        $c = (array) $rule->conditions;
        foreach ((array) ($c['clauses'] ?? []) as $clause) {
            if (isset(self::FIELD_DOMAIN[$clause['field'] ?? ''])) {
                return self::FIELD_DOMAIN[$clause['field']];
            }
        }

        return self::SUBJECTS[$c['subject'] ?? '']['1'] ?? 'dashboard_config';
    }

    /** Validates and normalises a rule from the editor. Throws on nonsense. */
    public static function cleanRule(array $in, ?DashboardAlertRule $rule = null): array
    {
        $subject = $rule?->key ? ($rule->conditions['subject'] ?? null) : ($in['conditions']['subject'] ?? null); // a default rule keeps its subject
        if (!isset(self::SUBJECTS[$subject])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['conditions' => 'Choose what the rule looks at.']);
        }
        $fields = self::SUBJECTS[$subject][2];
        $clauses = [];
        foreach (array_slice((array) ($in['conditions']['clauses'] ?? []), 0, 8) as $c) {
            $field = (string) ($c['field'] ?? '');
            $op = (string) ($c['operator'] ?? '');
            if (!isset($fields[$field]) || !isset(self::OPERATORS[$op])) {
                continue;
            }
            $type = $fields[$field][1];
            if ($type !== 'number' && !in_array($op, ['eq', 'neq'], true)) {
                $op = 'eq';
            }
            $value = $c['value'] ?? null;
            $value = match ($type) {
                'number' => is_numeric($value) ? round((float) $value, 2) : null,
                'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                default => is_scalar($value) ? mb_substr((string) $value, 0, 40) : null,
            };
            if ($value === null || $value === '') {
                continue;
            }
            $clauses[] = ['field' => $field, 'operator' => $op, 'value' => $value];
        }
        if (!$clauses) {
            throw \Illuminate\Validation\ValidationException::withMessages(['conditions' => 'Add at least one complete condition.']);
        }
        $roles = array_values(array_filter((array) ($in['recipients']['roles'] ?? []), 'is_string'));
        $users = array_values(array_map('intval', (array) ($in['recipients']['users'] ?? [])));
        $colour = (string) ($in['colour'] ?? '');

        return [
            'name' => mb_substr(trim((string) ($in['name'] ?? '')) ?: 'Alert', 0, 120),
            'module' => self::moduleFor($subject),
            'category_id' => !empty($in['category_id']) ? (int) $in['category_id'] : null,
            'priority' => array_key_exists($in['priority'] ?? '', self::PRIORITIES) ? $in['priority'] : 'medium',
            'colour' => preg_match('/^#[0-9a-fA-F]{6}$/', $colour) ? $colour : null,
            'enabled' => (bool) ($in['enabled'] ?? true),
            'show_on_dashboard' => (bool) ($in['show_on_dashboard'] ?? true),
            'show_sidebar_badge' => (bool) ($in['show_sidebar_badge'] ?? true),
            'email_notification' => (bool) ($in['email_notification'] ?? false),
            'recipients' => ['roles' => $roles, 'users' => $users],
            'repeat_frequency' => array_key_exists($in['repeat_frequency'] ?? '', self::REPEAT) ? $in['repeat_frequency'] : 'daily',
            'stop_when_resolved' => true,
            'conditions' => ['subject' => $subject, 'logic' => ($in['conditions']['logic'] ?? 'AND') === 'OR' ? 'OR' : 'AND', 'clauses' => $clauses],
        ];
    }

    // ── Evaluation ───────────────────────────────────────────────────────────────────────────

    public static function evaluateIfDue(): void
    {
        if (Cache::add('dashboard.alerts.check', 1, now()->addMinutes(self::CHECK_MINUTES))) {
            try {
                self::evaluate();
            } catch (\Throwable $e) {
                report($e); // a broken rule must never break the dashboard
            }
        }
    }

    /** @return array{opened: int, resolved: int, active: int} */
    public static function evaluate(bool $notify = true): array
    {
        self::ensureRules();
        $opened = $resolved = 0;
        $candidates = [];
        $now = now();
        $newEvents = [];
        foreach (DashboardAlertRule::all() as $rule) {
            $subject = $rule->conditions['subject'] ?? null;
            $matched = [];
            if ($rule->enabled && !self::unavailable($rule) && isset(self::SUBJECTS[$subject])) {
                $candidates[$subject] ??= self::candidates($subject);
                foreach ($candidates[$subject] as $cand) {
                    if (self::matches($rule, $cand)) {
                        $matched[$rule->id.':'.$cand['key']] = $cand;
                    }
                }
            }
            // Open (or refresh) one event per matching record.
            $open = DashboardAlertEvent::where('rule_id', $rule->id)->whereNotNull('open_key')->get()->keyBy('open_key');
            foreach ($matched as $openKey => $cand) {
                $attrs = ['label' => mb_substr($cand['label'], 0, 255), 'message' => mb_substr(self::message($rule, $cand), 0, 255), 'url' => $cand['url'], 'current_value' => self::headline($rule, $cand), 'last_seen_at' => $now];
                if ($event = $open->get($openKey)) {
                    $event->update($attrs);
                } else {
                    $event = DashboardAlertEvent::create($attrs + ['rule_id' => $rule->id, 'open_key' => $openKey, 'subject_type' => $cand['type'], 'subject_id' => $cand['id'], 'status' => 'active', 'first_triggered_at' => $now]);
                    $opened++;
                    $newEvents[] = $event;
                }
            }
            // Resolve what no longer matches (also every event of a rule that was switched off).
            foreach ($open as $openKey => $event) {
                if (!isset($matched[$openKey])) {
                    $event->update(['status' => 'resolved', 'resolved_at' => $now, 'open_key' => null]);
                    $resolved++;
                }
            }
        }
        if ($notify) {
            self::notify($newEvents);
        }
        Cache::forget('dashboard.alerts.version');

        return ['opened' => $opened, 'resolved' => $resolved, 'active' => DashboardAlertEvent::where('status', 'active')->count()];
    }

    private static function matches(DashboardAlertRule $rule, array $cand): bool
    {
        if ($rule->category_id && !in_array((int) $rule->category_id, $cand['categories'], true)) {
            return false;
        }
        $clauses = (array) ($rule->conditions['clauses'] ?? []);
        if (!$clauses) {
            return false;
        }
        $results = array_map(fn ($c) => self::test($cand, $c), $clauses);

        return ($rule->conditions['logic'] ?? 'AND') === 'OR' ? in_array(true, $results, true) : !in_array(false, $results, true);
    }

    private static function test(array $cand, array $c): bool
    {
        $field = $c['field'] ?? '';
        if ($field === 'trip_category') {
            $in = in_array((int) $c['value'], $cand['categories'], true);

            return ($c['operator'] ?? 'eq') === 'neq' ? !$in : $in;
        }
        if (!array_key_exists($field, $cand['fields'])) {
            return false;
        }
        $v = $cand['fields'][$field];
        if ($v === null) {
            return false; // unknown (e.g. no sales yet for a margin) never triggers
        }
        $t = $c['value'];
        if (is_bool($v)) {
            $t = filter_var($t, FILTER_VALIDATE_BOOLEAN);

            return ($c['operator'] ?? 'eq') === 'neq' ? $v !== $t : $v === $t;
        }

        return match ($c['operator'] ?? '') {
            'lt' => $v < (float) $t, 'lte' => $v <= (float) $t, 'gt' => $v > (float) $t, 'gte' => $v >= (float) $t,
            'eq' => is_numeric($v) ? (float) $v == (float) $t : (string) $v === (string) $t,
            'neq' => is_numeric($v) ? (float) $v != (float) $t : (string) $v !== (string) $t,
            default => false,
        };
    }

    /** The first numeric condition's current value, shown on the card ("4 days", "52%"). */
    private static function headline(DashboardAlertRule $rule, array $cand): ?float
    {
        foreach ((array) ($rule->conditions['clauses'] ?? []) as $c) {
            $v = $cand['fields'][$c['field']] ?? null;
            if (is_int($v) || is_float($v)) {
                return round((float) $v, 2);
            }
        }

        return null;
    }

    /** "Days until departure: 4 · Tour leader assigned: No" — the values behind the alert, in plain words. */
    private static function message(DashboardAlertRule $rule, array $cand): string
    {
        $subject = $rule->conditions['subject'];
        $fields = self::SUBJECTS[$subject][2];
        $parts = [];
        foreach ((array) ($rule->conditions['clauses'] ?? []) as $c) {
            $f = $c['field'];
            if (in_array($f, ['trip_category', 'on_instalment_plan'], true) || !array_key_exists($f, $cand['fields']) || isset($parts[$f])) {
                continue;
            }
            $parts[$f] = $fields[$f][0].': '.self::formatValue($cand['fields'][$f], $fields[$f]);
        }

        return trim(($cand['detail'] ? $cand['detail'].' — ' : '').implode(' · ', $parts));
    }

    private static function formatValue(mixed $v, array $field): string
    {
        if (is_bool($v)) {
            return $v ? 'Yes' : 'No';
        }
        if ($v === null) {
            return '—';
        }
        if ($field[2] === 'CAD') {
            return money($v);
        }
        if ($field[2] === 'hours' && (float) $v >= 48) {
            return floor((float) $v / 24).' days';
        }
        if ($field[2] === '%') {
            return rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%';
        }

        $n = is_float($v) ? rtrim(rtrim(number_format($v, 1), '0'), '.') : (string) $v;
        $unit = $field[2] && (float) $v === 1.0 ? rtrim($field[2], 's') : $field[2];

        return $n.($unit ? ' '.$unit : '');
    }

    // ── Candidates per subject ───────────────────────────────────────────────────────────────

    /** @return list<array{key: string, type: string, id: int, label: string, detail: ?string, url: ?string, categories: list<int>, fields: array}> */
    public static function candidates(string $subject): array
    {
        return match ($subject) {
            'departure' => self::departures(),
            'balance' => self::balances(),
            'lead' => self::leads(),
            'hold' => self::holds(),
            'email' => self::emails(),
            default => [],
        };
    }

    /** @param list<int> $tourIds */
    private static function categoriesFor(array $tourIds): Collection
    {
        return DB::table('tour_category')->whereIn('tour_id', array_unique($tourIds) ?: [0])->get(['tour_id', 'tour_category_id'])
            ->groupBy('tour_id')->map(fn ($rows) => $rows->pluck('tour_category_id')->map(fn ($v) => (int) $v)->values()->all());
    }

    private static function tripName(?TourDeparture $d): string
    {
        $name = trim((string) ($d?->tour?->name ?? 'Tour'));
        $name = ($name !== '' && $name === mb_strtoupper($name)) ? mb_convert_case(mb_strtolower($name), MB_CASE_TITLE) : $name;

        return $name.($d?->departs_at ? ' · '.$d->departs_at->format('D, M j') : '');
    }

    private static function departures(): array
    {
        $deps = TourDeparture::withoutGlobalScopes()->with(['tour' => fn ($q) => $q->withoutGlobalScopes()->with('translations')])
            ->where('departs_at', '>=', TripTime::now())->where('departs_at', '<=', now(TripTime::tz())->addDays(self::LOOKAHEAD)->endOfDay()->format('Y-m-d H:i:s'))
            ->whereNotIn('status', ['cancelled', 'hidden'])->get();
        if ($deps->isEmpty()) {
            return [];
        }
        $ids = $deps->pluck('id')->all();
        $staff = DB::table('departure_staff')->whereIn('tour_departure_id', $ids)->get(['tour_departure_id', 'role'])->groupBy('tour_departure_id')->map(fn ($r) => $r->pluck('role')->all());
        $vehicles = DB::table('departure_vehicles')->whereIn('tour_departure_id', $ids)->pluck('tour_departure_id')->flip();
        $missing = Booking::withoutGlobalScopes()->whereIn('tour_departure_id', $ids)->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereNull('emergency_contact_phone')->orWhere('emergency_contact_phone', '')
                ->orWhere(fn ($w) => $w->where(fn ($p) => $p->whereNull('phone')->orWhere('phone', ''))->whereDoesntHave('passengers', fn ($p) => $p->whereNotNull('phone')->where('phone', '!=', ''))))
            ->groupBy('tour_departure_id')->selectRaw('tour_departure_id, count(*) n')->pluck('n', 'tour_departure_id');
        $finance = Finance::forDepartures($ids);
        $cats = self::categoriesFor($deps->pluck('tour_id')->all());
        $today = Carbon::parse(TripTime::today());

        return $deps->map(function (TourDeparture $d) use ($staff, $vehicles, $missing, $finance, $cats, $today) {
            $cap = (int) $d->capacity;
            $taken = (int) $d->reserved_seats;
            $f = $finance[$d->id] ?? null;
            $booked = (float) ($f['booked'] ?? 0);

            return [
                'key' => 'departure:'.$d->id, 'type' => 'departure', 'id' => $d->id, 'label' => self::tripName($d), 'detail' => null,
                'url' => route('tour-departures.passengers', $d->id), 'categories' => $cats[$d->tour_id] ?? [],
                'fields' => [
                    'days_until_departure' => (int) $today->diffInDays(Carbon::parse($d->departs_at->format('Y-m-d')), false),
                    'occupancy_percentage' => $cap > 0 ? round($taken / $cap * 100, 1) : null,
                    'seats_left' => max(0, $cap - $taken),
                    'seats_taken' => $taken,
                    'capacity' => $cap,
                    'has_leader' => in_array('leader', $staff[$d->id] ?? [], true),
                    'has_driver' => in_array('driver', $staff[$d->id] ?? [], true),
                    'has_vehicle' => isset($vehicles[$d->id]),
                    'missing_passenger_details' => (int) ($missing[$d->id] ?? 0),
                    'net_margin_percentage' => $booked > 0 ? round((float) $f['projected'] / $booked * 100, 1) : null,
                ],
            ];
        })->values()->all();
    }

    private static function balances(): array
    {
        $today = TripTime::today();
        $todayC = Carbon::parse($today);
        $rows = Booking::withoutGlobalScopes()->with(['departure' => fn ($q) => $q->withoutGlobalScopes()->with(['tour' => fn ($t) => $t->withoutGlobalScopes()->with('translations')])])
            ->where('status', '!=', 'cancelled')->where('outstanding_amount', '>', 0)->get();
        $cats = self::categoriesFor($rows->pluck('tour_id')->filter()->all());

        return $rows->map(function (Booking $b) use ($today, $todayC, $cats) {
            $s = Metrics::schedule($b, $today);
            $next = collect($s['due'])->sortBy(0)->first();

            return [
                'key' => 'booking:'.$b->id, 'type' => 'booking', 'id' => $b->id, 'label' => $b->reference.' · '.trim($b->first_name.' '.$b->last_name),
                'detail' => $b->departure ? self::tripName($b->departure) : null, 'url' => route('bookings.show', $b->id), 'categories' => $cats[$b->tour_id] ?? [],
                'fields' => [
                    'days_overdue' => $s['since'] ? (int) Carbon::parse($s['since'])->diffInDays($todayC) : null,
                    'amount_overdue' => round((float) $s['overdue'], 2),
                    'days_until_due' => $next ? (int) $todayC->diffInDays(Carbon::parse($next[0])) : null,
                    'amount_due_next' => $next ? round((float) $next[1], 2) : null,
                    'amount_outstanding' => round((float) $b->outstanding_amount, 2),
                    'on_instalment_plan' => is_array($b->payment_plan) && !empty($b->payment_plan['items']),
                ],
            ];
        })->values()->all();
    }

    private static function leads(): array
    {
        $open = DB::table('lead_stages')->where('kind', 'open')->pluck('id');
        $rows = Lead::withoutGlobalScopes()->whereIn('lead_stage_id', $open)->whereNull('last_contacted_at')
            ->where(fn ($q) => $q->whereNull('contact_attempts')->orWhere('contact_attempts', 0))->where('created_at', '>=', now()->subDays(30))->get();
        $cats = self::categoriesFor($rows->pluck('tour_id')->filter()->all());

        return $rows->map(fn (Lead $l) => [
            'key' => 'lead:'.$l->id, 'type' => 'lead', 'id' => $l->id, 'label' => trim($l->first_name.' '.$l->last_name) ?: ($l->reference ?? 'Lead'),
            'detail' => $l->reference, 'url' => route('leads.show', $l->id), 'categories' => $cats[$l->tour_id] ?? [],
            'fields' => ['hours_waiting' => round($l->created_at->diffInMinutes(now()) / 60, 1), 'source' => (string) $l->source],
        ])->values()->all();
    }

    private static function holds(): array
    {
        $rows = SeatHold::withoutGlobalScopes()->with(['departure' => fn ($q) => $q->withoutGlobalScopes()->with(['tour' => fn ($t) => $t->withoutGlobalScopes()->with('translations')])])
            ->where('status', 'active')->whereNotNull('expires_at')->get();
        $cats = self::categoriesFor($rows->map(fn ($h) => $h->departure?->tour_id)->filter()->all());

        return $rows->map(fn (SeatHold $h) => [
            'key' => 'hold:'.$h->id, 'type' => 'hold', 'id' => $h->id, 'label' => $h->reference.' · '.$h->name, 'detail' => $h->departure ? self::tripName($h->departure) : null,
            'url' => route('seat-holds.index'), 'categories' => $cats[$h->departure?->tour_id] ?? [],
            'fields' => ['minutes_left' => (int) round(now()->diffInMinutes($h->expires_at, false)), 'seats' => (int) $h->seats],
        ])->values()->all();
    }

    private static function emails(): array
    {
        $since = now()->subDays(7);
        $messages = DB::table('messages')->where('status', 'failed')->where('updated_at', '>=', $since)->get(['id', 'recipient', 'subject', 'updated_at'])
            ->map(fn ($m) => [
                'key' => 'message:'.$m->id, 'type' => 'message', 'id' => (int) $m->id, 'label' => 'To '.$m->recipient, 'detail' => $m->subject ? mb_substr($m->subject, 0, 80) : null,
                'url' => route('messages.index', ['status' => 'failed']), 'categories' => [],
                'fields' => ['hours_since' => round(Carbon::parse($m->updated_at)->diffInMinutes(now()) / 60, 1)],
            ]);
        $logged = DB::table('activity_logs')->where('action', 'email_failed')->where('created_at', '>=', $since)->get(['id', 'changes', 'created_at'])
            ->map(function ($a) {
                $c = json_decode((string) $a->changes, true) ?: [];

                return [
                    'key' => 'activity:'.$a->id, 'type' => 'activity', 'id' => (int) $a->id, 'label' => 'To '.($c['to'] ?? 'a customer'), 'detail' => $c['email'] ?? null,
                    'url' => route('activity-log.index', ['action' => 'email_failed']), 'categories' => [],
                    'fields' => ['hours_since' => round(Carbon::parse($a->created_at)->diffInMinutes(now()) / 60, 1)],
                ];
            });

        return $messages->concat($logged)->values()->all();
    }

    // ── Reading ──────────────────────────────────────────────────────────────────────────────

    /**
     * Active events this person may see, grouped by rule, most urgent first. A person sees a rule's events when
     * their role may see that kind of figure; partner / region staff only see records inside their scope.
     */
    public static function visibleFor(User $user, bool $dashboardOnly = true): array
    {
        self::ensureRules();
        $rules = DashboardAlertRule::where('enabled', true)->when($dashboardOnly, fn ($q) => $q->where('show_on_dashboard', true))->get()
            ->filter(fn ($r) => Access::can($user, self::domain($r)))->keyBy('id');
        if ($rules->isEmpty()) {
            return [];
        }
        $events = DashboardAlertEvent::whereIn('rule_id', $rules->keys())->where('status', 'active')->orderByDesc('first_triggered_at')->limit(500)->get();
        $events = self::inScope($user, $events);
        // "Assigned only": trip staff see alerts about their own departures, nothing company-wide.
        $assigned = null;
        $events = $events->filter(function ($e) use ($user, $rules, &$assigned) {
            if (Access::level($user, self::domain($rules[$e->rule_id])) !== 'assigned') {
                return true;
            }
            $assigned ??= self::assignedScope($user);

            return isset($assigned[$e->subject_type][$e->subject_id]);
        })->values();
        $rank = array_flip(array_keys(self::PRIORITIES));

        return $events->groupBy('rule_id')->map(function ($list, $ruleId) use ($rules) {
            $r = $rules[$ruleId];

            return [
                'rule_id' => $r->id, 'key' => $r->key, 'name' => $r->name, 'priority' => $r->priority, 'priorityLabel' => self::PRIORITIES[$r->priority] ?? $r->priority,
                'colour' => $r->colour, 'module' => $r->module, 'count' => $list->count(), 'sidebar' => $r->show_sidebar_badge,
                'subject' => $r->conditions['subject'] ?? null,
                'summary' => self::describe($r),
                'action' => self::action($r),
                'items' => $list->take(25)->map(fn (DashboardAlertEvent $e) => ['id' => $e->id, 'label' => $e->label, 'message' => $e->message, 'url' => $e->url, 'since' => $e->first_triggered_at?->toIso8601String(), 'sinceText' => $e->first_triggered_at?->diffForHumans()])->values()->all(),
            ];
        })->sortBy(fn ($g) => [$rank[$g['priority']] ?? 9, -$g['count']])->values()->all();
    }

    /** Departures, bookings and holds of the trips this person is staffed on. */
    private static function assignedScope(User $user): array
    {
        $deps = DB::table('departure_staff')->where('user_id', $user->id)->pluck('tour_departure_id')->map(fn ($v) => (int) $v)->all();
        if (Access::previewing() || !$deps) {
            return ['departure' => [], 'booking' => [], 'hold' => []];
        }

        return [
            'departure' => array_flip($deps),
            'booking' => array_flip(Booking::whereIn('tour_departure_id', $deps)->pluck('id')->all()),
            'hold' => array_flip(DB::table('seat_holds')->whereIn('tour_departure_id', $deps)->pluck('id')->all()),
        ];
    }

    /** Keeps only events whose record the person can open (global partner / region scopes apply here). */
    private static function inScope(User $user, Collection $events): Collection
    {
        $models = ['departure' => TourDeparture::class, 'booking' => Booking::class, 'lead' => Lead::class];
        $allowed = [];
        foreach ($models as $type => $class) {
            $ids = $events->where('subject_type', $type)->pluck('subject_id')->unique()->all();
            if ($ids) {
                $allowed[$type] = array_flip($class::query()->whereKey($ids)->pluck('id')->all());
            }
        }
        $holds = $events->where('subject_type', 'hold')->pluck('subject_id')->unique()->all();
        if ($holds) {
            $deps = DB::table('seat_holds')->whereIn('id', $holds)->pluck('tour_departure_id', 'id');
            $ok = array_flip(TourDeparture::query()->whereKey($deps->values()->all())->pluck('id')->all());
            $allowed['hold'] = $deps->filter(fn ($d) => isset($ok[$d]))->keys()->flip()->all();
        }

        return $events->filter(fn ($e) => !isset($models[$e->subject_type]) && $e->subject_type !== 'hold' ? true : isset($allowed[$e->subject_type][$e->subject_id]))->values();
    }

    /** Total for the "Dashboard" menu badge: events of rules with a sidebar badge. Cached briefly per person. */
    /** The rule's conditions in words, e.g. "Days past the due date is at least 1 day". */
    public static function describe(DashboardAlertRule $rule): string
    {
        $c = (array) $rule->conditions;
        $fields = self::SUBJECTS[$c['subject'] ?? '']['2'] ?? [];
        $parts = [];
        foreach ((array) ($c['clauses'] ?? []) as $cl) {
            $f = $fields[$cl['field'] ?? ''] ?? null;
            if (!$f) {
                continue;
            }
            $value = $cl['value'] ?? '';
            if ($f[1] === 'bool') {
                $parts[] = $f[0].': '.(filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'yes' : 'no');
                continue;
            }
            if ($f[1] === 'choice') {
                $value = $cl['field'] === 'trip_category' ? (\App\Models\TourCategory::find($value)?->name ?? $value) : $value;
            }
            $unit = $f[2] === 'CAD' ? '' : ($f[2] === '%' ? '%' : ($f[2] ? ' '.(is_numeric($value) && (float) $value == 1 ? rtrim($f[2], 's') : $f[2]) : ''));
            $value = $f[2] === 'CAD' && is_numeric($value) ? '$'.number_format((float) $value, 0) : $value;
            $parts[] = $f[0].' '.(self::OPERATORS[$cl['operator'] ?? ''] ?? '').' '.$value.$unit;
        }

        return implode(strtoupper((string) ($c['logic'] ?? 'AND')) === 'OR' ? ' or ' : ' and ', $parts);
    }

    /** Where "View …" on the dashboard leads: the list behind the rule's subject. */
    public static function action(DashboardAlertRule $rule): ?array
    {
        $c = (array) $rule->conditions;
        $clause = function (string $field) use ($c) {
            foreach ((array) ($c['clauses'] ?? []) as $cl) {
                if (($cl['field'] ?? '') === $field) {
                    return $cl;
                }
            }

            return null;
        };
        $today = now(TripTime::tz());
        $days = fn (string $field, int $fallback) => max(0, (int) ($clause($field)['value'] ?? $fallback));
        [$label, $route, $params] = match ($c['subject'] ?? '') {
            // The trips the rule looks at: leaving from today up to its day limit.
            'departure' => ['View trips', 'tours.index', ['when' => 'upcoming', 'date_from' => $today->toDateString(), 'date_to' => $today->copy()->addDays($days('days_until_departure', 30))->toDateString()]],
            'balance' => $clause('days_overdue')
                ? ['View overdue payments', 'payments.index', ['tab' => 'outstanding', 'overdue' => 1]]
                : ['View payments due', 'payments.index', ['tab' => 'outstanding', 'due_from' => $today->toDateString(), 'due_to' => $today->copy()->addDays($days('days_until_due', 7))->toDateString()]],
            'lead' => ['Open leads', 'leads.index', []],
            'hold' => ['Review holds', 'seat-holds.index', []],
            'email' => ['Open messages', 'messages.index', []],
            default => [null, null, []],
        };

        return $route && \Illuminate\Support\Facades\Route::has($route) ? ['label' => $label, 'url' => route($route, $params)] : null;
    }

    public static function badgeCount(User $user): int
    {
        if (Access::previewing()) {
            return (int) collect(self::visibleFor($user, false))->where('sidebar', true)->sum('count');
        }
        $version = Cache::rememberForever('dashboard.alerts.version', fn () => (string) microtime(true));

        return (int) Cache::remember('dashboard.alerts.badge.'.$user->id.'.'.md5($version), 120, fn () => collect(self::visibleFor($user, false))->where('sidebar', true)->sum('count'));
    }

    /** Hides one event until its condition clears (then it resolves as usual and can trigger again later). */
    public static function dismiss(DashboardAlertEvent $event, User $by): void
    {
        $event->update(['status' => 'dismissed', 'dismissed_by' => $by->id]);
        Cache::forget('dashboard.alerts.version');
    }

    // ── Email notifications ──────────────────────────────────────────────────────────────────

    /**
     * One digest per person per check: new events of rules with email notification, plus still-open ones when the
     * rule repeats daily / weekly. Only active staff with access to the figure receive it.
     *
     * @param list<DashboardAlertEvent> $new
     */
    private static function notify(array $new): void
    {
        $rules = DashboardAlertRule::where('enabled', true)->where('email_notification', true)->get()->keyBy('id');
        if ($rules->isEmpty()) {
            return;
        }
        $due = collect($new)->filter(fn ($e) => $rules->has($e->rule_id));
        foreach ($rules as $rule) {
            $every = ['daily' => 1, 'weekly' => 7][$rule->repeat_frequency] ?? null;
            if ($every) {
                $due = $due->concat(DashboardAlertEvent::where('rule_id', $rule->id)->where('status', 'active')
                    ->where(fn ($q) => $q->whereNull('last_notified_at')->orWhere('last_notified_at', '<=', now()->subDays($every)->addMinutes(10)))->get());
            }
        }
        $due = $due->unique('id');
        if ($due->isEmpty()) {
            return;
        }
        $byRule = $due->groupBy('rule_id');
        $perUser = [];
        foreach ($byRule as $ruleId => $events) {
            $rule = $rules[$ruleId];
            foreach (self::recipients($rule) as $user) {
                $visible = self::inScope($user, $events);
                if ($visible->isNotEmpty()) {
                    $perUser[$user->id]['user'] = $user;
                    $perUser[$user->id]['groups'][] = ['rule' => $rule, 'events' => $visible];
                }
            }
        }
        foreach ($perUser as $row) {
            Mail::to($row['user']->email)->queue(new DashboardAlertsDigest($row['user'], $row['groups']));
        }
        DashboardAlertEvent::whereIn('id', $due->pluck('id'))->update(['last_notified_at' => now()]);
    }

    /** @return Collection<int, User> */
    public static function recipients(DashboardAlertRule $rule): Collection
    {
        $roles = \Spatie\Permission\Models\Role::whereIn('name', (array) ($rule->recipients['roles'] ?? []))->pluck('name')->all(); // a renamed role is skipped
        $ids = (array) ($rule->recipients['users'] ?? []);
        $users = User::query()->where(fn ($q) => $q->when($roles, fn ($w) => $w->role($roles))->when($ids, fn ($w) => $w->orWhereIn('id', $ids))->when(!$roles && !$ids, fn ($w) => $w->whereRaw('1 = 0')))
            ->get();

        return $users->filter(fn (User $u) => filled($u->email) && ($u->is_active ?? true) && Access::can($u, self::domain($rule)))->values();
    }
}
