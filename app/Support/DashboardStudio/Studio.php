<?php

namespace App\Support\DashboardStudio;

use App\Support\TripTime;

use App\Models\Dashboard;
use App\Models\DashboardSection;
use App\Models\DashboardWidget;
use App\Models\Setting;
use App\Models\TourCategory;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saved dashboards, their presets, who sees which, saving a configuration and evaluating widgets in one batch.
 */
class Studio
{
    /** The 13 general preferences (guide §5 step 2) and their defaults. The dashboard name is the dashboard's own name. */
    public const SETTINGS = [
        'date_range' => 'this_month',
        'category' => null,
        'location' => null,
        'currency' => 'CAD',
        'compare' => 'previous_month',
        'refresh_minutes' => null,
        'show_zero' => true,
        'hide_empty_sections' => false,
        'appearance' => 'light',
        'compact' => false,
        'hide_money' => false,
        'remember_filters' => true,
        'layout_locked' => false,
        'show_alerts' => true,
        'show_quick_actions' => true,
    ];

    public const REFRESH = [null => 'Off', 1 => 'Every minute', 5 => 'Every 5 minutes', 10 => 'Every 10 minutes', 30 => 'Every 30 minutes'];

    public const CURRENCIES = ['CAD' => 'Canadian dollar (CAD)', 'USD' => 'US dollar (USD)', 'EUR' => 'Euro (EUR)', 'GBP' => 'British pound (GBP)'];

    /** Seconds a computed widget is reused for the same person, filters and settings. */
    public const CACHE_SECONDS = 45;

    private const DATA_VERSION = 'dashboard.data.version';

    /** Bookings, payments, commissions or expenses changed: figures kept from before are no longer used. */
    public static function dataChanged(): void
    {
        // After the commit, so a dashboard opened meanwhile cannot keep the old figures under the new version.
        DB::afterCommit(fn () => Cache::forever(self::DATA_VERSION, (string) \Illuminate\Support\Str::uuid()));
    }

    /**
     * The nine purpose-built dashboards (guide §5 step 7). section title => [[widget key, width, options], …].
     */
    public static function presets(): array
    {
        return [
            'owner' => ['Owner dashboard', 'Revenue, margins, bookings and what needs attention', [
                'Financial overview' => [['fin_total_sales_value'], ['fin_payments_received'], ['fin_outstanding_balances', 'w-sm', ['show_customer_count' => true]], ['fin_net_profit']],
                'Business overview' => [['sales_new_bookings'], ['sales_total_passengers'], ['sales_new_leads'], ['ops_avg_occupancy_rate', 'w-sm', ['display' => 'progress_bar']]],
                'Upcoming departures' => [['ops_upcoming_trips', 'w-full']],
                'Trip profitability' => [['fin_profit_per_trip', 'w-full', ['display' => 'table', 'title' => 'Trip profitability']]],
                'Payment collection' => [['fin_outstanding_balances', 'w-full', ['display' => 'collection_bar', 'title' => 'Payment collection']]],
                'Sales & marketing' => [['sales_new_leads'], ['sales_conversion_rate'], ['sales_new_customers'], ['sales_returning_customers']],
                'Statistics & charts' => self::chartSpecs(['tpl_revenue_expenses', 'tpl_booking_growth', 'tpl_profitable_tours', 'tpl_leads_channel', 'tpl_fleet_occupancy', 'tpl_collection_forecast']),
                'Recent activity' => [['web_staff_activity', 'w-full']],
            ]],
            'operations' => ['Daily operations', 'Today\'s departures, crews, boarding and seat holds', [
                'Today' => [['ops_today_departures'], ['ops_tomorrow_departures'], ['ops_trips_in_progress'], ['ops_pax_checkin_status', 'w-sm', ['display' => 'progress_bar']]],
                'Next 7 days' => [['ops_upcoming_trips', 'w-full', ['filters' => ['days' => 7]]]],
                'To assign' => [['ops_unassigned_vehicles', 'w-sm', ['filters' => ['days' => 14]]], ['ops_unassigned_drivers', 'w-sm', ['filters' => ['days' => 14]]], ['ops_unassigned_leaders', 'w-sm', ['filters' => ['days' => 14]]], ['ops_unassigned_seats', 'w-sm', ['filters' => ['days' => 14]]]],
                'Seats' => [['sales_active_holds'], ['sales_expiring_holds'], ['sales_waitlist_count'], ['ops_missing_passenger_info', 'w-sm', ['filters' => ['days' => 14]]], ['ops_pickup_summary', 'w-lg', ['display' => 'bar_chart', 'filters' => ['days' => 7]]]],
            ]],
            'sales' => ['Sales dashboard', 'Leads, conversion, holds and registration links', [
                'Leads' => [['sales_new_leads'], ['sales_unanswered_leads'], ['sales_conversion_rate', 'w-sm', ['display' => 'progress_bar']], ['sales_contact_requests']],
                'Bookings' => [['sales_new_bookings'], ['sales_pending_bookings'], ['sales_confirmed_bookings'], ['sales_cancelled_bookings']],
                'Seats & links' => [['sales_expiring_holds'], ['sales_waitlist_count'], ['sales_reg_link_bookings'], ['mkt_reg_link_stats', 'w-sm', ['display' => 'progress_bar']]],
                'What sells' => [['mkt_bestselling_tours', 'w-lg', ['display' => 'bar_chart']], ['mkt_leads_by_source', 'w-lg', ['display' => 'donut_chart']]],
            ]],
            'finance' => ['Financial dashboard', 'Cash received, receivables, instalments and expenses', [
                'Money in' => [['fin_total_sales_value'], ['fin_payments_received'], ['fin_refunds_issued'], ['fin_outstanding_balances']],
                'Profit' => [['fin_total_expenses'], ['fin_gross_profit'], ['fin_net_profit'], ['fin_profit_margin', 'w-sm', ['display' => 'percentage_card']]],
                'Schedules' => [['fin_overdue_payments'], ['fin_overdue_instalments'], ['fin_upcoming_instalments'], ['fin_partner_commissions']],
                'Methods' => [['fin_method_breakdown', 'w-lg', ['display' => 'donut_chart']], ['fin_rev_per_pax'], ['fin_profit_per_trip']],
            ]],
            'marketing' => ['Marketing dashboard', 'Channels, cost per acquisition, ROAS and landing pages', [
                'Channels' => [['mkt_facebook_leads'], ['mkt_instagram_leads'], ['mkt_website_leads'], ['mkt_partner_referrals']],
                'Spend' => [['mkt_advertising_spend'], ['mkt_cost_per_lead'], ['mkt_cost_per_booking'], ['mkt_roas', 'w-sm', ['display' => 'percentage_card']]],
                'Results' => [['mkt_leads_by_source', 'w-md', ['display' => 'donut_chart']], ['mkt_landing_page_stats', 'w-md'], ['mkt_customer_growth'], ['mkt_campaign_performance', 'w-lg'], ['mkt_repeat_pax_percentage', 'w-sm', ['display' => 'progress_bar']]],
            ]],
            'collection' => ['Payment collection', 'Overdue balances, instalments and payment methods', [
                'To collect' => [['fin_overdue_payments', 'w-sm', ['show_customer_count' => true]], ['fin_overdue_instalments'], ['fin_upcoming_instalments'], ['fin_expected_payments', 'w-sm', ['filters' => ['days' => 30]]]],
                'Balances' => [['fin_outstanding_balances', 'w-sm', ['show_customer_count' => true]], ['fin_pending_deposits'], ['fin_payments_received'], ['fin_pending_refunds']],
                'Methods' => [['fin_method_breakdown', 'w-lg', ['display' => 'bar_chart']], ['fin_etransfer_received'], ['fin_cash_received']],
            ]],
            'tours' => ['Tour performance', 'Occupancy per departure and profitability', [
                'Occupancy' => [['ops_avg_occupancy_rate', 'w-sm', ['display' => 'progress_bar']], ['ops_low_occupancy'], ['ops_fully_booked'], ['ops_total_available_seats']],
                'Departures' => [['ops_upcoming_trips', 'w-full', ['filters' => ['sort' => 'occupancy']]]],
                'Profitability' => [['fin_profit_per_trip'], ['fin_rev_per_pax'], ['fin_profit_margin', 'w-sm', ['display' => 'percentage_card']], ['ops_completed_trips'], ['mkt_bestselling_tours', 'w-lg', ['display' => 'bar_chart']], ['mkt_popular_destinations', 'w-lg', ['display' => 'bar_chart']]],
            ]],
            'partners' => ['Partner dashboard', 'Partner bookings, commissions and referrals', [
                'Partners' => [['sales_partner_bookings'], ['mkt_partner_referrals'], ['fin_partner_commissions'], ['sales_reg_link_bookings'], ['mkt_reg_link_stats', 'w-sm', ['display' => 'progress_bar']]],
            ]],
            'custom' => ['Custom dashboard', 'A blank canvas', [
                'My widgets' => [],
            ]],
        ];
    }

    // ── Dashboards ──────────────────────────────────────────────────────────────────────────────

    /** Create the preset dashboards the first time the studio is used. */
    public static function ensureDefaults(): void
    {
        if (Dashboard::whereNull('owner_user_id')->exists()) {
            return;
        }
        Cache::lock('dashboard.defaults', 20)->block(10, function () {
            if (Dashboard::whereNull('owner_user_id')->exists()) {
                return;
            }
            DB::transaction(function () {
                foreach (array_keys(self::presets()) as $key) {
                    self::createFromPreset($key, null, $key === 'owner');
                }
            });
        });
    }

    public static function createFromPreset(string $key, ?User $owner, bool $default = false, ?string $name = null): Dashboard
    {
        [$label, $purpose, $sections] = self::presets()[$key];
        $dashboard = Dashboard::create(['name' => $name ?? $label, 'purpose' => $purpose, 'preset_key' => $key, 'is_default' => $default, 'owner_user_id' => $owner?->id, 'settings' => self::SETTINGS, 'created_by' => $owner?->id]);
        self::fillFromPreset($dashboard, $sections);

        return $dashboard;
    }

    /** Recommended charts (ChartStudio templates) as preset widget specs, half width each. */
    private static function chartSpecs(array $keys): array
    {
        return array_map(function ($k) {
            [$name, $cfg, , $range] = ChartStudio::TEMPLATES[$k];

            return ['custom_chart', 'w-lg', ['display' => 'chart', 'title' => $name, 'date_range' => $range, 'filters' => ['chart' => ChartStudio::clean($cfg)], 'colour' => $k === 'tpl_profitable_tours' ? '#10B981' : null]];
        }, $keys);
    }

    private static function fillFromPreset(Dashboard $dashboard, array $sections): void
    {
        $position = 0;
        $order = 0;
        foreach ($sections as $title => $widgets) {
            $section = $dashboard->sections()->create(['key' => str($title)->slug('_')->limit(55, '')->value(), 'title' => $title, 'sort_order' => $order++]);
            foreach ($widgets as $spec) {
                [$type, $width, $options] = $spec + [1 => null, 2 => []];
                $w = Catalog::get($type);
                $dashboard->widgets()->create([
                    'section_id' => $section->id, 'type_key' => $type, 'width' => $width ?? $w['width'],
                    'display' => $options['display'] ?? $w['displays'][0], 'filters' => $options['filters'] ?? null,
                    'show_customer_count' => $options['show_customer_count'] ?? false, 'position' => $position++,
                    'title' => $options['title'] ?? null, 'date_range' => $options['date_range'] ?? 'default', 'colour' => $options['colour'] ?? null,
                ]);
            }
        }
    }

    /** Rebuild a preset dashboard's sections and widgets from its preset (layout only). */
    public static function resetToPreset(Dashboard $dashboard): void
    {
        $key = $dashboard->preset_key && isset(self::presets()[$dashboard->preset_key]) ? $dashboard->preset_key : 'custom';
        DB::transaction(function () use ($dashboard, $key) {
            $dashboard->widgets()->delete();
            $dashboard->sections()->delete();
            $dashboard->quickActions()->delete();
            $dashboard->forceFill(['settings' => self::SETTINGS])->save();
            self::fillFromPreset($dashboard, self::presets()[$key][2]);
        });
    }

    /** Dashboards this person may open: their own, and company ones shared with everyone, one of their roles, or them. */
    public static function visible(User $user): Collection
    {
        self::ensureDefaults();
        $roles = Access::roleNames($user);
        $manage = Access::canManage($user);

        return Dashboard::query()->where(fn ($q) => $q->whereNull('owner_user_id')->orWhere('owner_user_id', $user->id))
            ->orderByRaw('owner_user_id is not null')->orderByDesc('is_default')->orderBy('id')->get()
            ->filter(function (Dashboard $d) use ($user, $roles, $manage) {
                if ($d->isPersonal() || $manage || Access::isOwner($user)) {
                    return true;
                }
                $sharedRoles = (array) $d->shared_roles;
                $sharedUsers = array_map('intval', (array) $d->shared_users);
                if (!$sharedRoles && !$sharedUsers) {
                    return true;
                }

                return in_array($user->id, $sharedUsers, true) || array_intersect($roles, $sharedRoles);
            })->values();
    }

    public static function canView(User $user, Dashboard $dashboard): bool
    {
        return self::visible($user)->contains('id', $dashboard->id);
    }

    public static function canEdit(User $user, Dashboard $dashboard): bool
    {
        return $dashboard->isPersonal() ? $dashboard->owner_user_id === $user->id : Access::canManage($user);
    }

    public static function active(User $user, ?int $requested = null): Dashboard
    {
        $visible = self::visible($user);
        $pref = DB::table('dashboard_user_prefs')->where('user_id', $user->id)->first();
        $id = $requested ?: $pref?->dashboard_id;

        return $visible->firstWhere('id', $id) ?? $visible->firstWhere('is_default', true) ?? $visible->first();
    }

    public static function rememberChoice(User $user, Dashboard $dashboard, ?array $filters = null): void
    {
        $row = ['dashboard_id' => $dashboard->id, 'updated_at' => now()];
        if ($filters !== null) {
            $row['filters'] = json_encode($filters);
        }
        DB::table('dashboard_user_prefs')->updateOrInsert(['user_id' => $user->id], $row + ['created_at' => now()]);
    }

    public static function savedFilters(User $user): ?array
    {
        $raw = DB::table('dashboard_user_prefs')->where('user_id', $user->id)->value('filters');

        return $raw ? json_decode($raw, true) : null;
    }

    // ── Serializing for the page ───────────────────────────────────────────────────────────────

    public static function settings(Dashboard $d): array
    {
        return array_merge(self::SETTINGS, array_intersect_key((array) $d->settings, self::SETTINGS));
    }

    /** The configuration the page and settings panel work on. Widgets the person may not see are left out entirely. */
    public static function serialize(Dashboard $d, User $user): array
    {
        $d->loadMissing(['sections', 'widgets']);
        $roles = Access::roleNames($user);
        $owner = Access::isOwner($user);

        return [
            'id' => $d->id,
            'name' => $d->name,
            'purpose' => $d->purpose,
            'preset_key' => $d->preset_key,
            'is_default' => $d->is_default,
            'personal' => $d->isPersonal(),
            'shared_roles' => array_values((array) $d->shared_roles),
            'shared_users' => array_values(array_map('intval', (array) $d->shared_users)),
            'editable' => self::canEdit($user, $d),
            'settings' => self::settings($d),
            'quick_actions' => QuickActions::forDashboard($d, $user),
            'sections' => $d->sections->map(fn (DashboardSection $s) => ['id' => $s->id, 'key' => $s->key, 'title' => $s->title, 'collapsed' => $s->is_collapsed, 'visible' => $s->is_visible])->values()->all(),
            'widgets' => $d->widgets->filter(function (DashboardWidget $w) use ($user, $roles, $owner) {
                $def = Catalog::get($w->type_key);
                if (!$def || !self::widgetAllowed($user, $def, (array) $w->filters)) {
                    return false;
                }
                $visibleTo = (array) $w->visible_roles;

                return $owner || !$visibleTo || array_intersect($roles, $visibleTo);
            })->map(fn (DashboardWidget $w) => self::widgetArray($w))->values()->all(),
        ];
    }

    /** A widget's figures are for this person (a chart needs every domain its metrics come from). */
    public static function widgetAllowed(User $user, array $def, array $filters): bool
    {
        return $def['key'] === 'custom_chart' ? ChartStudio::allowed($user, (array) ($filters['chart'] ?? [])) : Access::can($user, $def['domain']);
    }

    public static function widgetArray(DashboardWidget $w): array
    {
        return [
            'id' => $w->id, 'ref' => 'w'.$w->id, 'section_id' => $w->section_id, 'type_key' => $w->type_key, 'enabled' => $w->enabled,
            'title' => $w->title, 'display' => $w->display, 'date_basis' => $w->date_basis, 'date_range' => $w->date_range,
            'filters' => (object) ($w->filters ?? []), 'show_customer_count' => $w->show_customer_count, 'show_comparison' => $w->show_comparison,
            'comparison_period' => $w->comparison_period, 'colour' => $w->colour, 'width' => $w->width, 'click_url' => $w->click_url,
            'visible_roles' => array_values((array) $w->visible_roles), 'mobile_position' => $w->mobile_position, 'mobile_hidden' => $w->mobile_hidden, 'is_locked' => $w->is_locked,
        ];
    }

    /** Trip categories for filters: the tour form's trip types first, then the website's other tour categories. */
    public static function categories(): array
    {
        return TourCategory::query()->with('translations')->where('type', 'tour')->orderBy('sort_order')->get()
            ->map(fn (TourCategory $c) => ['id' => $c->id, 'name' => $c->trip_type_label ?: ($c->name ?: 'Category #'.$c->id)])
            ->sortBy(fn ($c) => array_search($c['name'], array_values(TourCategory::TRIP_TYPES), true) === false ? 99 : array_search($c['name'], array_values(TourCategory::TRIP_TYPES), true))
            ->values()->all();
    }

    /** Tours and destinations for a widget's own filters. */
    public static function tours(): array
    {
        return \App\Models\Tour::withTranslation()->get()->sortBy(fn ($t) => mb_strtolower((string) $t->name))
            ->map(fn ($t) => ['id' => $t->id, 'name' => \Illuminate\Support\Str::limit((string) $t->name, 70)])->values()->all();
    }

    public static function destinations(): array
    {
        return \App\Models\Destination::withTranslation()->get()->sortBy(fn ($d) => mb_strtolower((string) $d->name))
            ->map(fn ($d) => ['id' => $d->id, 'name' => (string) $d->name])->filter(fn ($d) => $d['name'] !== '')->values()->all();
    }

    public static function locations(): array
    {
        return DB::table('pickup_points')->whereNull('deleted_at')->where('is_active', true)->orderBy('sort_order')->get(['id', 'address'])
            ->map(fn ($p) => ['id' => $p->id, 'name' => \Illuminate\Support\Str::limit((string) $p->address, 60)])->all();
    }

    // ── Exchange rates (no hard-coded rates: CBAR daily or entered by staff, dated) ─────────────

    /** @return array<string, array{rate: float, date: string, source: string, by: ?string, stale: bool}> 1 CAD = rate */
    public static function rates(): array
    {
        return \App\Support\ExchangeRates::latest();
    }

    public static function saveRates(array $input, User $by): void
    {
        \App\Support\ExchangeRates::saveManual($input, $by->id);
    }

    // ── Saving a configuration ──────────────────────────────────────────────────────────────────

    /**
     * Save the whole configuration in one transaction. Only dashboard rows change: widgets left out are removed from
     * the layout (their bookings, payments and customers are untouched). Widgets this person cannot see are kept.
     */
    // ── Versions ─────────────────────────────────────────────────────────────────────────────
    public const VERSIONS_KEPT = 30;

    /** The whole saved layout of a dashboard, in the shape save() accepts. */
    public static function snapshot(Dashboard $d): array
    {
        $d->load(['sections', 'widgets']);
        $wKeys = ['id', 'section_id', 'type_key', 'enabled', 'title', 'display', 'date_basis', 'date_range', 'filters', 'show_customer_count', 'show_comparison', 'comparison_period', 'colour', 'width', 'click_url', 'visible_roles', 'mobile_position', 'mobile_hidden', 'is_locked'];

        return [
            'name' => $d->name, 'purpose' => $d->purpose, 'settings' => (array) $d->settings,
            'shared_roles' => (array) $d->shared_roles, 'shared_users' => (array) $d->shared_users,
            'sections' => $d->sections->sortBy('sort_order')->map(fn ($s) => ['id' => $s->id, 'title' => $s->title, 'collapsed' => (bool) $s->is_collapsed, 'visible' => (bool) $s->is_visible])->values()->all(),
            'widgets' => $d->widgets->sortBy('position')->map(fn ($w) => $w->only($wKeys))->values()->all(),
        ];
    }

    /** Keeps the layout as it is now, before a change replaces it. Only the last VERSIONS_KEPT stay. */
    public static function remember(Dashboard $d, ?User $by, string $summary): void
    {
        $snap = self::snapshot($d);
        $last = DB::table('dashboard_versions')->where('dashboard_id', $d->id)->latest('id')->value('snapshot');
        if ($last && json_decode($last, true) == json_decode(json_encode($snap), true)) {
            return; // nothing changed since the last kept version
        }
        DB::table('dashboard_versions')->insert(['dashboard_id' => $d->id, 'snapshot' => json_encode($snap), 'summary' => mb_substr($summary, 0, 190), 'created_by' => $by?->id, 'created_at' => now()]);
        $keep = DB::table('dashboard_versions')->where('dashboard_id', $d->id)->latest('id')->limit(self::VERSIONS_KEPT)->pluck('id');
        DB::table('dashboard_versions')->where('dashboard_id', $d->id)->whereNotIn('id', $keep)->delete();
    }

    /** @return list<array{id:int, at:string, atText:string, by:?string, summary:?string, widgets:int, sections:int}> */
    public static function versions(Dashboard $d): array
    {
        return DB::table('dashboard_versions')->leftJoin('users', 'users.id', '=', 'dashboard_versions.created_by')
            ->where('dashboard_id', $d->id)->latest('dashboard_versions.id')->limit(self::VERSIONS_KEPT)
            ->get(['dashboard_versions.id', 'dashboard_versions.created_at', 'dashboard_versions.summary', 'dashboard_versions.snapshot', 'users.name'])
            ->map(function ($v) {
                $snap = json_decode($v->snapshot, true) ?: [];
                $at = \Illuminate\Support\Carbon::parse($v->created_at);

                return ['id' => (int) $v->id, 'at' => $at->toIso8601String(), 'atText' => $at->copy()->timezone(TripTime::tz())->format('M j, g:i A'), 'ago' => $at->diffForHumans(),
                    'by' => $v->name, 'summary' => $v->summary, 'name' => $snap['name'] ?? null, 'widgets' => count($snap['widgets'] ?? []), 'sections' => count($snap['sections'] ?? [])];
            })->all();
    }

    public static function save(Dashboard $d, array $data, User $by): Dashboard
    {
        $settings = self::cleanSettings((array) ($data['settings'] ?? []));
        $sections = array_values((array) ($data['sections'] ?? []));
        $widgets = array_values((array) ($data['widgets'] ?? []));
        if (count($sections) > 40 || count($widgets) > 200) {
            throw ValidationException::withMessages(['dashboard' => 'Too many sections or widgets on one dashboard.']);
        }

        return DB::transaction(function () use ($d, $data, $by, $settings, $sections, $widgets) {
            $update = ['name' => mb_substr(trim((string) ($data['name'] ?? $d->name)) ?: $d->name, 0, 120), 'purpose' => $data['purpose'] ?? $d->purpose, 'settings' => $settings, 'updated_by' => $by->id];
            if (!$d->isPersonal() && Access::canManage($by)) {
                $update['shared_roles'] = array_values(array_filter((array) ($data['shared_roles'] ?? $d->shared_roles), 'is_string'));
                $update['shared_users'] = array_values(array_map('intval', (array) ($data['shared_users'] ?? $d->shared_users)));
            }
            $d->forceFill($update)->save();
            if (isset($data['quick_actions']) && is_array($data['quick_actions'])) {
                QuickActions::save($d, $data['quick_actions']);
            }

            // Sections: keep / update by id, create new (client ids like "new-3" map to real ids).
            $sectionIds = [];
            $keep = [];
            foreach ($sections as $i => $s) {
                $existing = is_numeric($s['id'] ?? null) ? $d->sections()->whereKey((int) $s['id'])->first() : null;
                $attrs = ['title' => mb_substr(trim((string) ($s['title'] ?? 'Section')) ?: 'Section', 0, 120), 'sort_order' => $i, 'is_collapsed' => (bool) ($s['collapsed'] ?? false), 'is_visible' => (bool) ($s['visible'] ?? true)];
                if ($existing) {
                    $existing->update($attrs);
                    $section = $existing;
                } else {
                    $section = $d->sections()->create($attrs + ['key' => str($attrs['title'])->slug('_')->limit(50, '')->value().'_'.substr(md5(uniqid('', true)), 0, 4)]);
                }
                $sectionIds[(string) ($s['id'] ?? 'new-'.$i)] = $section->id;
                $keep[] = $section->id;
            }
            $d->sections()->whereNotIn('id', $keep ?: [0])->delete();

            // Widgets: the same, by id; anything not sent and visible to this person is removed from the layout.
            $visibleIds = collect(self::serialize($d->fresh(), $by)['widgets'])->pluck('id')->all();
            $keptWidgets = [];
            foreach ($widgets as $i => $w) {
                $def = Catalog::get((string) ($w['type_key'] ?? ''));
                if (!$def || !self::widgetAllowed($by, $def, (array) ($w['filters'] ?? []))) {
                    continue;
                }
                $attrs = self::cleanWidget($w, $def) + ['position' => $i, 'section_id' => $sectionIds[(string) ($w['section_id'] ?? '')] ?? null];
                $existing = is_numeric($w['id'] ?? null) ? $d->widgets()->whereKey((int) $w['id'])->first() : null;
                $existing ? $existing->update($attrs) : $existing = $d->widgets()->create($attrs + ['type_key' => $def['key']]);
                $keptWidgets[] = $existing->id;
            }
            $d->widgets()->whereIn('id', array_diff($visibleIds, $keptWidgets))->delete();
            // Orphans (section deleted) fall back to the first section so nothing silently disappears.
            if ($first = $d->sections()->value('id')) {
                $d->widgets()->whereNull('section_id')->update(['section_id' => $first]);
            }

            return $d->fresh(['sections', 'widgets']);
        });
    }

    public static function cleanSettings(array $s): array
    {
        $out = self::SETTINGS;
        $out['date_range'] = array_key_exists((string) ($s['date_range'] ?? ''), Context::RANGES) && ($s['date_range'] ?? '') !== 'custom' ? $s['date_range'] : self::SETTINGS['date_range'];
        $out['category'] = !empty($s['category']) ? (int) $s['category'] : null;
        $out['location'] = !empty($s['location']) ? (int) $s['location'] : null;
        $out['currency'] = array_key_exists((string) ($s['currency'] ?? ''), self::CURRENCIES) ? $s['currency'] : 'CAD';
        $out['compare'] = array_key_exists((string) ($s['compare'] ?? ''), Context::COMPARE) ? $s['compare'] : self::SETTINGS['compare'];
        $refresh = (int) ($s['refresh_minutes'] ?? 0);
        $out['refresh_minutes'] = $refresh >= 1 && $refresh <= 240 ? $refresh : null;
        foreach (['show_zero', 'hide_empty_sections', 'compact', 'hide_money', 'remember_filters', 'layout_locked', 'show_alerts', 'show_quick_actions'] as $flag) {
            $out[$flag] = filter_var($s[$flag] ?? self::SETTINGS[$flag], FILTER_VALIDATE_BOOLEAN);
        }
        $out['appearance'] = in_array($s['appearance'] ?? '', ['light', 'dark', 'system'], true) ? $s['appearance'] : 'light';

        return $out;
    }

    private static function cleanWidget(array $w, array $def): array
    {
        $filters = [];
        foreach ((array) ($w['filters'] ?? []) as $k => $v) {
            if (in_array($k, ['categories', 'tours', 'destinations'], true)) {
                $filters[$k] = array_values(array_filter(array_map('intval', (array) $v)));
            } elseif ($k === 'payment_status') {
                $filters[$k] = array_values(array_intersect((array) $v, array_keys(\App\Models\Booking::PAYMENT_STATUSES)));
            } elseif ($k === 'currency' && is_string($v) && array_key_exists($v, self::CURRENCIES)) {
                $filters[$k] = $v;
            } elseif (in_array($k, ['days', 'threshold', 'min_passengers', 'minutes', 'limit'], true) && $v !== '' && $v !== null) {
                $filters[$k] = max(0, min(1000, (int) $v));
            } elseif (in_array($k, ['sort', 'basis'], true) && is_string($v)) {
                $filters[$k] = mb_substr($v, 0, 30);
            } elseif ($k === 'chart' && $def['key'] === 'custom_chart') {
                $filters[$k] = ChartStudio::clean($v);
            }
        }
        $url = trim((string) ($w['click_url'] ?? ''));
        // Deep links stay inside this site.
        if ($url !== '' && !str_starts_with($url, '/') && !str_starts_with($url, url('/'))) {
            $url = '';
        }

        return [
            'enabled' => (bool) ($w['enabled'] ?? true),
            'title' => ($t = trim((string) ($w['title'] ?? ''))) !== '' ? mb_substr($t, 0, 120) : null,
            'display' => in_array($w['display'] ?? '', $def['displays'], true) ? $w['display'] : $def['displays'][0],
            'date_basis' => in_array($w['date_basis'] ?? null, ['booking_date', 'departure_date'], true) ? $w['date_basis'] : null,
            'date_range' => ($w['date_range'] ?? 'default') === 'default' || !array_key_exists((string) $w['date_range'], Context::RANGES) || $w['date_range'] === 'custom' ? 'default' : $w['date_range'],
            'filters' => $filters ?: null,
            'show_customer_count' => (bool) ($w['show_customer_count'] ?? false),
            'show_comparison' => (bool) ($w['show_comparison'] ?? true),
            'comparison_period' => in_array($w['comparison_period'] ?? '', ['previous_period', 'previous_year'], true) ? $w['comparison_period'] : 'previous_period',
            'colour' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($w['colour'] ?? '')) ? $w['colour'] : null,
            'width' => array_key_exists((string) ($w['width'] ?? ''), Catalog::WIDTHS) ? $w['width'] : $def['width'],
            'click_url' => $url ?: null,
            'visible_roles' => array_values(array_filter((array) ($w['visible_roles'] ?? []), 'is_string')) ?: null,
            'mobile_position' => isset($w['mobile_position']) && is_numeric($w['mobile_position']) ? (int) $w['mobile_position'] : null,
            'mobile_hidden' => (bool) ($w['mobile_hidden'] ?? false),
            'is_locked' => (bool) ($w['is_locked'] ?? false),
        ];
    }

    // ── Evaluating widgets (one batch request per dashboard load) ───────────────────────────────

    /**
     * @param  list<array> $specs  [{ref, type_key, date_range, date_basis, filters, show_comparison, comparison_period}]
     * @param  array $global       {date_range, from, to, category, location, currency, compare, mask}
     * @return array<string, array> by ref
     */
    public static function query(User $user, array $specs, array $global, bool $fresh = false): array
    {
        $rates = self::rates();
        $currency = (string) ($global['currency'] ?? 'CAD');
        $rate = $currency === 'CAD' ? 1.0 : (float) ($rates[$currency]['rate'] ?? 0);
        if ($rate <= 0) {
            $currency = 'CAD';
            $rate = 1.0;
        }
        $mask = !empty($global['mask']);
        $compare = array_key_exists((string) ($global['compare'] ?? ''), Context::COMPARE) ? $global['compare'] : 'previous_month';
        $out = [];
        $dataVersion = Cache::get(self::DATA_VERSION, '0');
        foreach (array_slice($specs, 0, 120) as $spec) {
            $ref = mb_substr((string) ($spec['ref'] ?? ''), 0, 40);
            $def = Catalog::get((string) ($spec['type_key'] ?? ''));
            if ($ref === '' || !$def) {
                continue;
            }
            // Server-side RBAC: a hidden domain is never computed.
            if (!self::widgetAllowed($user, $def, (array) ($spec['filters'] ?? []))) {
                $out[$ref] = ['restricted' => true];
                continue;
            }
            $range = ($spec['date_range'] ?? 'default') !== 'default' && array_key_exists((string) $spec['date_range'], Context::RANGES) ? $spec['date_range'] : (string) ($global['date_range'] ?? 'this_month');
            $filters = array_merge(['category' => $global['category'] ?? null, 'location' => $global['location'] ?? null], self::cleanWidget($spec, $def)['filters'] ?? []);
            if (!empty($spec['date_basis'])) {
                $filters['basis'] = $spec['date_basis'];
            }
            $cmp = !($spec['show_comparison'] ?? true) ? 'off' : (($spec['comparison_period'] ?? '') === 'previous_year' ? 'previous_year' : $compare);
            $line = ($spec['display'] ?? '') === 'line_chart' && in_array('line_chart', $def['displays'], true);
            $key = 'dash:'.$user->id.':'.md5(json_encode([$line, $dataVersion, $def['key'], $range, $global['from'] ?? null, $global['to'] ?? null, $filters, $cmp, Access::level($user, $def['domain']), Access::previewing()]));
            $compute = function () use ($user, $def, $range, $global, $filters, $cmp, $line) {
                $c = (new Context($user, $range, $global['from'] ?? null, $global['to'] ?? null, $filters))->withComparison($cmp);
                try {
                    $r = Metrics::compute($def['key'], $c);
                    if ($line && !isset($r['unavailable'])) {
                        $r['chart'] = Metrics::trend($def['key'], $c);
                    }
                    if (isset($r['note']) && is_string($r['note'])) {
                        // "1 payments" → "1 payment".
                        $r['note'] = preg_replace('/(?<![\d.,])1 (payment|booking|lead|customer|trip|expense|seat|passenger|departure|hold|message|refund|enquiry|visit)s\b/', '1 $1', $r['note']);
                    }

                    return ['period' => $r['period'] ?? ($def['kind'] === 'range' ? Metrics::periodLabel($c) : null)] + $r;
                } catch (\Throwable $e) {
                    report($e);

                    return ['unavailable' => 'This figure could not be calculated.'];
                }
            };
            // A figure that failed is never cached: the next load tries again.
            $result = $fresh ? null : Cache::get($key);
            if ($result === null) {
                $result = $compute();
                if (!isset($result['unavailable']) || $result['unavailable'] !== 'This figure could not be calculated.') {
                    Cache::put($key, $result, self::CACHE_SECONDS);
                }
            }
            $result = self::limitDetail($user, $def, $result);
            // A widget may show its own currency (Widget settings → Currency); without a rate it stays in the dashboard's.
            $own = (string) ($filters['currency'] ?? '');
            $ownRate = $own === 'CAD' ? 1.0 : (float) ($rates[$own]['rate'] ?? 0);
            $out[$ref] = $own !== '' && $ownRate > 0 ? self::convert($result, $ownRate, $own, $mask) : self::convert($result, $rate, $currency, $mask);
        }

        return $out;
    }

    /** "Limited" access: totals only — row lists that name customers or tours are withheld. */
    private static function limitDetail(User $user, array $def, array $result): array
    {
        if (Access::level($user, $def['domain']) === 'limited' && isset($result['rows']) && in_array($def['unit'], ['list', 'feed'], true)) {
            $result['rows'] = [];
            $result['note'] = 'Details are limited for your role';
        }

        return $result;
    }

    private static function convert(array $r, float $rate, string $currency, bool $mask): array
    {
        $isMoney = fn ($unit) => $unit === 'money';
        $r['currency'] = $currency;
        if ($isMoney($r['unit'] ?? null) || $isMoney($r['valueUnit'] ?? null)) {
            foreach (['value', 'previous'] as $k) {
                if (isset($r[$k]) && is_numeric($r[$k])) {
                    $r[$k] = $mask ? null : round((float) $r[$k] * $rate, 2);
                }
            }
            if ($mask) {
                $r['masked'] = true;
            }
        }
        if (isset($r['chart']['series'])) {
            foreach ($r['chart']['series'] as $i => $series) {
                if ($series['unit'] === 'money') {
                    $r['chart']['series'][$i]['data'] = array_map(fn ($v) => $mask || $v === null ? null : round((float) $v * $rate, 2), $series['data']);
                }
            }
            if ($mask && ($r['chart']['unit'] ?? null) === 'money') {
                $r['masked'] = true;
                $r['chart']['masked'] = true;
            }
        }
        // Notes quote amounts in CAD; drop them when the figures are shown masked or in another currency.
        if (isset($r['note']) && str_contains((string) $r['note'], '$') && ($mask || $currency !== 'CAD')) {
            unset($r['note']);
        }
        // Extra money columns of a table (e.g. trip profitability) and the collection buckets.
        foreach ((array) ($r['columnUnits'] ?? []) as $col => $unit) {
            if ($unit !== 'money') {
                continue;
            }
            foreach ($r['rows'] ?? [] as $i => $row) {
                if (is_numeric($row[$col] ?? null)) {
                    $r['rows'][$i][$col] = $mask ? null : round((float) $row[$col] * $rate, 2);
                }
            }
        }
        foreach ($r['events'] ?? [] as $i => $e) {
            if (isset($e['amount'])) {
                $r['events'][$i]['amount'] = $mask ? null : round((float) $e['amount'] * $rate, 2);
            }
        }
        foreach ($r['buckets'] ?? [] as $i => $b) {
            $r['buckets'][$i]['value'] = $mask ? null : round((float) $b['value'] * $rate, 2);
        }
        foreach ($r['rows'] ?? [] as $i => $row) {
            if (($row['unit'] ?? null) === 'money' && is_numeric($row['value'] ?? null)) {
                $r['rows'][$i]['value'] = $mask ? null : round((float) $row['value'] * $rate, 2);
                if ($mask) {
                    $r['rows'][$i]['masked'] = true;
                }
            }
        }

        return $r;
    }
}
