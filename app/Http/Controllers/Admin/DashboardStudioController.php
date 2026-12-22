<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dashboard;
use App\Models\DashboardAlertEvent;
use App\Models\DashboardAlertRule;
use App\Models\User;
use App\Support\Activity;
use App\Support\DashboardStudio\Access;
use App\Support\DashboardStudio\AlertEngine;
use App\Support\DashboardStudio\Catalog;
use App\Support\DashboardStudio\Context;
use App\Support\DashboardStudio\Studio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The customizable dashboard and its Settings Studio. The page renders the live dashboard; the side panel edits a
 * copy of the configuration in the browser and every change re-renders the dashboard at once; Save stores it.
 * Figures come from one batch request (query), checked against the person's access on the server.
 */
class DashboardStudioController extends Controller
{
    public function __construct()
    {
        Access::endPreview();
    }

    public function show(Request $request)
    {
        $user = $request->user();
        if (Access::preview($user, $request->query('as_role'))) {
            // The owner sees the dashboard as that role would (read-only); nothing below redirects them.
            $dashboard = Studio::active($user, $request->integer('dashboard') ?: null);

            return view('admin.dashboard-studio.show', ['boot' => $this->boot($user, $dashboard, null)]);
        }
        // Referral partners only have their own page (CRM §17).
        if ($user->can('view-partner-portal') && !$user->can('list-bookings')) {
            return redirect()->route('partner-portal.index');
        }
        // Trip staff (a tour leader, a driver) land on their own trips, not on company-wide figures.
        if (!$user->can('list-bookings') && !$user->can('list-tours') && ($user->can('list-assigned-departures') || $user->tripAssignments()->exists())) {
            return redirect()->route('my-trips.index');
        }
        AlertEngine::evaluateIfDue(); // no cron yet: alerts are re-checked at most every few minutes as staff open the dashboard
        $dashboard = Studio::active($user, $request->integer('dashboard') ?: null);
        if ($request->filled('dashboard')) {
            Studio::rememberChoice($user, $dashboard);
        }

        return view('admin.dashboard-studio.show', ['boot' => $this->boot($user, $dashboard, $request->query('tab'))]);
    }

    /** Everything the page script needs, in one object. */
    private function boot(User $user, Dashboard $dashboard, ?string $tab = null): array
    {
        $manage = Access::canManage($user);
        $rates = Studio::rates();

        return [
            'dashboard' => Studio::serialize($dashboard, $user),
            'dashboards' => Studio::visible($user)->map(fn (Dashboard $d) => ['id' => $d->id, 'name' => $d->name, 'purpose' => $d->purpose, 'personal' => $d->isPersonal(), 'is_default' => $d->is_default, 'editable' => Studio::canEdit($user, $d), 'preset_key' => $d->preset_key])->values(),
            'catalog' => Catalog::forUser($user),
            'modules' => Catalog::MODULES,
            'displays' => Catalog::DISPLAYS,
            'widths' => collect(Catalog::WIDTHS)->map(fn ($w, $k) => ['key' => $k, 'label' => $w[0], 'span' => $w[1]])->values(),
            'ranges' => Context::RANGES,
            'compare' => Context::COMPARE,
            'refresh' => collect(Studio::REFRESH)->map(fn ($label, $min) => ['value' => $min ?: null, 'label' => $label])->values(),
            'currencies' => collect(Studio::CURRENCIES)->map(fn ($label, $code) => ['code' => $code, 'label' => $label, 'rate' => $code === 'CAD' ? 1 : ($rates[$code]['rate'] ?? null), 'date' => $rates[$code]['date'] ?? null, 'source' => $rates[$code]['source'] ?? null, 'by' => $rates[$code]['by'] ?? null, 'stale' => $rates[$code]['stale'] ?? false])->values(),
            'categories' => Studio::categories(),
            'locations' => Studio::locations(),
            'tours' => Studio::tours(),
            'destinations' => Studio::destinations(),
            'paymentStatuses' => collect(\App\Models\Booking::PAYMENT_STATUSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'roles' => DB::table('roles')->whereNotIn('name', ['superadmin', 'test'])->orderBy('name')->pluck('name'),
            'staff' => $manage ? $this->staff() : [],
            'preview' => Access::previewing(),
            'previewRoles' => Access::isRealOwner($user) ? Access::roles() : [],
            'access' => Access::isOwner($user) ? $this->accessMeta() : null,
            'savedFilters' => Studio::savedFilters($user),
            'can' => ['manage' => $manage, 'money' => Access::can($user, 'revenue') || Access::can($user, 'payments'), 'owner' => Access::isOwner($user)],
            'urls' => [
                'query' => route('dashboard-studio.query'),
                'save' => route('dashboard-studio.update', $dashboard),
                'base' => url('admin/dashboards'),
                'home' => route('home'),
                'prefs' => route('dashboard-studio.prefs'),
                'rates' => route('dashboard-studio.rates'),
                'alerts' => route('dashboard-studio.alerts'),
                'alertRules' => url('admin/dashboards/alert-rules'),
                'alertEvents' => url('admin/dashboards/alerts'),
                'access' => route('dashboard-studio.access.update'),
                'accessReset' => route('dashboard-studio.access.reset'),
            ],
            'alerts' => AlertEngine::visibleFor($user),
            'alertRules' => $this->rules($user),
            'chartDef' => Catalog::CHART,
            'chartMeta' => [
                'types' => \App\Support\DashboardStudio\ChartStudio::TYPES,
                'groups' => \App\Support\DashboardStudio\ChartStudio::GROUPS,
                'sources' => collect(\App\Support\DashboardStudio\ChartStudio::SOURCES)->map(fn ($src, $k) => ['key' => $k, 'label' => $src[0], 'note' => $src[1], 'groups' => $src[3],
                    'metrics' => collect($src[2])->map(fn ($m, $mk) => ['key' => $mk, 'label' => $m[0], 'unit' => $m[1], 'allowed' => Access::can($user, $m[2])])->values()])->values(),
                'templates' => collect(\App\Support\DashboardStudio\ChartStudio::TEMPLATES)->map(fn ($t, $k) => ['key' => $k, 'name' => $t[0], 'chart' => \App\Support\DashboardStudio\ChartStudio::clean($t[1]), 'width' => $t[2], 'date_range' => $t[3],
                    'type' => \App\Support\DashboardStudio\ChartStudio::TYPES[$t[1]['type']], 'allowed' => \App\Support\DashboardStudio\ChartStudio::allowed($user, $t[1])])->values(),
            ],
            'alertMeta' => [
                'subjects' => collect(AlertEngine::SUBJECTS)->map(fn ($s, $k) => ['key' => $k, 'label' => $s[0], 'fields' => collect($s[2])->map(fn ($f, $fk) => ['key' => $fk, 'label' => $f[0], 'type' => $f[1], 'unit' => $f[2]])->values()])->values(),
                'operators' => AlertEngine::OPERATORS, 'priorities' => AlertEngine::PRIORITIES, 'repeat' => AlertEngine::REPEAT, 'sources' => \App\Models\Lead::SOURCES,
                'checkMinutes' => AlertEngine::CHECK_MINUTES,
            ],
            'tab' => in_array($tab, ['general', 'widgets', 'charts', 'layout', 'alerts', 'actions', 'roles', 'saved'], true) ? $tab : null,
            'user' => ['id' => $user->id, 'name' => $user->name, 'first' => str($user->name)->before(' ')->value()],
            'today' => now(\App\Support\TripTime::tz())->format('l, F j, Y'),
        ];
    }

    /** One batch: every widget on screen, evaluated with the person's access. */
    public function query(Request $request): JsonResponse
    {
        Access::preview($request->user(), $request->input('as_role'));
        $data = $request->validate([
            'widgets' => ['required', 'array', 'max:120'],
            'widgets.*.ref' => ['required', 'string', 'max:40'],
            'widgets.*.type_key' => ['required', 'string', 'max:80'],
            'global' => ['nullable', 'array'],
            'global.date_range' => ['nullable', 'string', 'max:30'],
            'global.from' => ['nullable', 'date'],
            'global.to' => ['nullable', 'date', 'after_or_equal:global.from'],
            'global.category' => ['nullable', 'integer'],
            'global.location' => ['nullable', 'integer'],
            'global.currency' => ['nullable', 'string', 'size:3'],
            'global.compare' => ['nullable', 'string', 'max:30'],
            'global.mask' => ['nullable', 'boolean'],
            'fresh' => ['nullable', 'boolean'],
        ], [
            'global.to.after_or_equal' => 'The end date is before the start date.',
            'global.from.date' => 'The start date is not a valid date.',
            'global.to.date' => 'The end date is not a valid date.',
        ]);
        $global = (array) $request->input('global', []); // validate() keeps only the listed sub-keys
        $global = [
            'date_range' => array_key_exists((string) ($global['date_range'] ?? ''), Context::RANGES) ? $global['date_range'] : 'this_month',
            'from' => $global['from'] ?? null, 'to' => $global['to'] ?? null,
            'category' => isset($global['category']) ? (int) $global['category'] : null,
            'location' => isset($global['location']) ? (int) $global['location'] : null,
            'currency' => (string) ($global['currency'] ?? 'CAD'),
            'compare' => (string) ($global['compare'] ?? 'previous_month'),
            'mask' => filter_var($global['mask'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];

        return response()->json(['results' => Studio::query($request->user(), $request->input('widgets'), $global, (bool) ($data['fresh'] ?? false)), 'at' => now()->toIso8601String()]);
    }

    /** The configuration of another dashboard, to switch without reloading the page. */
    public function data(Request $request, Dashboard $dashboard): JsonResponse
    {
        abort_unless(Studio::canView($request->user(), $dashboard), 404);
        Studio::rememberChoice($request->user(), $dashboard);

        return response()->json(['dashboard' => Studio::serialize($dashboard, $request->user()), 'save' => route('dashboard-studio.update', $dashboard)]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'clone_from' => ['nullable', 'integer'],
            'preset' => ['nullable', 'string', 'max:40'],
            'company' => ['nullable', 'boolean'],
        ]);
        $company = !empty($data['company']) && Access::canManage($user);
        $owner = $company ? null : $user;
        $source = !empty($data['clone_from']) ? Dashboard::find($data['clone_from']) : null;
        abort_if($source && !Studio::canView($user, $source), 404);

        $dashboard = DB::transaction(function () use ($source, $data, $owner, $user) {
            if ($source) {
                $copy = Dashboard::create(['name' => $data['name'], 'purpose' => $data['purpose'] ?? $source->purpose, 'preset_key' => $source->preset_key, 'owner_user_id' => $owner?->id, 'settings' => $source->settings, 'created_by' => $user->id]);
                $map = [];
                foreach ($source->sections as $s) {
                    $map[$s->id] = $copy->sections()->create($s->only(['key', 'title', 'sort_order', 'is_collapsed', 'is_visible']))->id;
                }
                foreach ($source->quickActions as $qa) {
                    $copy->quickActions()->create($qa->only(['action_key', 'label', 'enabled', 'colour', 'sort_order']));
                }
                // Only the widgets this person can see are copied (a copy never reveals more).
                $visible = collect(Studio::serialize($source, $user)['widgets'])->pluck('id')->all();
                foreach ($source->widgets()->whereIn('id', $visible)->get() as $w) {
                    $copy->widgets()->create(collect($w->getAttributes())->except(['id', 'dashboard_id', 'created_at', 'updated_at'])->merge(['section_id' => $map[$w->section_id] ?? null, 'filters' => $w->filters, 'visible_roles' => $w->visible_roles])->all());
                }

                return $copy;
            }

            return Studio::createFromPreset(isset(Studio::presets()[$data['preset'] ?? '']) ? $data['preset'] : 'custom', $owner, false, $data['name']);
        });
        Activity::record('created', $dashboard, ['name' => $dashboard->name, 'scope' => $dashboard->isPersonal() ? 'personal' : 'company']);
        Studio::rememberChoice($user, $dashboard);

        return response()->json(['id' => $dashboard->id, 'dashboard' => Studio::serialize($dashboard, $user), 'save' => route('dashboard-studio.update', $dashboard)], 201);
    }

    public function update(Request $request, Dashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_unless(Studio::canView($user, $dashboard), 404);
        abort_unless(Studio::canEdit($user, $dashboard), 403, $dashboard->isPersonal() ? 'This is someone else\'s dashboard.' : 'Only managers with "Manage dashboards" can change company dashboards. Clone it to make your own.');
        $request->validate(['name' => ['required', 'string', 'max:120'], 'settings' => ['nullable', 'array'], 'sections' => ['nullable', 'array'], 'widgets' => ['nullable', 'array']]);
        $before = ['widgets' => $dashboard->widgets()->count(), 'sections' => $dashboard->sections()->count()];
        Studio::remember($dashboard, $user, 'Before a save');
        $saved = Studio::save($dashboard, $request->all(), $user);
        if ($request->boolean('make_default') && !$saved->isPersonal() && Access::canManage($user)) {
            DB::transaction(function () use ($saved) {
                Dashboard::whereNull('owner_user_id')->where('id', '!=', $saved->id)->update(['is_default' => false]);
                $saved->forceFill(['is_default' => true])->save();
            });
        }
        Activity::record('updated', $saved, ['widgets' => [$before['widgets'], $saved->widgets->count()], 'sections' => [$before['sections'], $saved->sections->count()]]);

        return response()->json(['dashboard' => Studio::serialize($saved->fresh(), $user), 'message' => 'Dashboard saved']);
    }

    public function destroy(Request $request, Dashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_unless(Studio::canView($user, $dashboard), 404);
        abort_unless(Studio::canEdit($user, $dashboard), 403);
        abort_if($dashboard->is_default, 422, 'The default dashboard cannot be deleted. Make another dashboard the default first.');
        abort_if(!$dashboard->isPersonal() && Dashboard::whereNull('owner_user_id')->count() <= 1, 422, 'The last company dashboard cannot be deleted.');
        Activity::record('deleted', $dashboard, ['name' => $dashboard->name]);
        $dashboard->delete(); // its sections and widgets go with it; CRM records are untouched

        return response()->json(['ok' => true, 'next' => Studio::active($user)->id]);
    }

    public function reset(Request $request, Dashboard $dashboard): JsonResponse
    {
        abort_unless(Studio::canEdit($request->user(), $dashboard), 403);
        Studio::remember($dashboard, $request->user(), 'Before a reset to defaults');
        Studio::resetToPreset($dashboard);
        Activity::record('updated', $dashboard, ['reset' => 'to preset']);

        return response()->json(['dashboard' => Studio::serialize($dashboard->fresh(), $request->user())]);
    }

    /** Earlier versions of a dashboard (kept before each save and reset). */
    public function versions(Request $request, Dashboard $dashboard): JsonResponse
    {
        abort_unless(Studio::canEdit($request->user(), $dashboard), 403);

        return response()->json(['versions' => Studio::versions($dashboard)]);
    }

    /** Puts an earlier version back; the layout it replaces is kept as a version too, so a restore can be undone. */
    public function restoreVersion(Request $request, Dashboard $dashboard, int $version): JsonResponse
    {
        $user = $request->user();
        abort_unless(Studio::canEdit($user, $dashboard), 403);
        $row = DB::table('dashboard_versions')->where('dashboard_id', $dashboard->id)->where('id', $version)->first();
        abort_unless($row, 404);
        $snap = json_decode($row->snapshot, true) ?: [];
        Studio::remember($dashboard, $user, 'Before restoring the version of '.\Illuminate\Support\Carbon::parse($row->created_at)->timezone(\App\Support\TripTime::tz())->format('M j, g:i A'));
        $saved = Studio::save($dashboard, $snap, $user);
        Activity::record('updated', $saved, ['restored_version' => $version]);

        return response()->json(['dashboard' => Studio::serialize($saved->fresh(), $user), 'versions' => Studio::versions($saved), 'message' => 'Earlier version restored']);
    }

    /** Remember the chosen dashboard and (when the dashboard asks for it) the last filters. */
    public function prefs(Request $request): JsonResponse
    {
        $data = $request->validate(['dashboard_id' => ['required', 'integer'], 'filters' => ['nullable', 'array']]);
        $dashboard = Dashboard::findOrFail($data['dashboard_id']);
        abort_unless(Studio::canView($request->user(), $dashboard), 404);
        $filters = isset($data['filters']) ? array_intersect_key($data['filters'], array_flip(['date_range', 'from', 'to', 'category', 'location', 'currency'])) : null;
        Studio::rememberChoice($request->user(), $dashboard, $filters);

        return response()->json(['ok' => true]);
    }

    public function rates(Request $request): JsonResponse
    {
        abort_unless(Access::canManage($request->user()), 403);
        $request->validate(['rates' => ['array'], 'rates.*' => ['nullable', 'numeric', 'min:0', 'max:1000']]);
        Studio::saveRates((array) $request->input('rates'), $request->user());

        return response()->json(['rates' => Studio::rates()]);
    }

    // ── Alerts & Reminders ───────────────────────────────────────────────────────────────────

    /** Rules for the Alerts tab: everyone sees the rules whose figures they may see; managers edit them. */
    private function rules(User $user): array
    {
        AlertEngine::ensureRules();
        $counts = DashboardAlertEvent::where('status', 'active')->groupBy('rule_id')->selectRaw('rule_id, count(*) n')->pluck('n', 'rule_id');

        return DashboardAlertRule::orderByRaw('`key` is null')->orderBy('id')->get()
            ->filter(fn ($r) => Access::canManage($user) || Access::can($user, AlertEngine::domain($r)))
            ->map(fn (DashboardAlertRule $r) => $this->ruleArray($r, (int) ($counts[$r->id] ?? 0)))->values()->all();
    }

    private function ruleArray(DashboardAlertRule $r, ?int $active = null): array
    {
        return [
            'id' => $r->id, 'key' => $r->key, 'name' => $r->name, 'module' => $r->module, 'category_id' => $r->category_id, 'priority' => $r->priority, 'colour' => $r->colour,
            'enabled' => $r->enabled, 'show_on_dashboard' => $r->show_on_dashboard, 'show_sidebar_badge' => $r->show_sidebar_badge, 'email_notification' => $r->email_notification,
            'recipients' => ['roles' => array_values((array) ($r->recipients['roles'] ?? [])), 'users' => array_values((array) ($r->recipients['users'] ?? []))],
            'repeat_frequency' => $r->repeat_frequency, 'conditions' => $r->conditions ?: ['subject' => null, 'logic' => 'AND', 'clauses' => []],
            'unavailable' => AlertEngine::unavailable($r), 'hint' => AlertEngine::hint($r),
            'active' => $active ?? $r->events()->where('status', 'active')->count(),
        ];
    }

    /** Active alerts for the attention strip; ?check=1 (managers) runs the rules now. */
    public function alerts(Request $request): JsonResponse
    {
        $user = $request->user();
        Access::preview($user, $request->query('as_role'));
        if ($request->boolean('check') && Access::canManage($user)) {
            AlertEngine::evaluate();
        } else {
            AlertEngine::evaluateIfDue();
        }

        return response()->json(['alerts' => AlertEngine::visibleFor($user), 'rules' => $this->rules($user), 'badge' => AlertEngine::badgeCount($user)]);
    }

    public function dismissAlert(Request $request, DashboardAlertEvent $event): JsonResponse
    {
        $user = $request->user();
        $visible = collect(AlertEngine::visibleFor($user, false))->flatMap(fn ($g) => collect($g['items'])->pluck('id'));
        abort_unless($event->status === 'active' && $visible->contains($event->id), 404);
        AlertEngine::dismiss($event, $user);
        Activity::record('dismissed_alert', null, ['alert' => $event->rule?->name, 'item' => $event->label], null, trim(($event->rule?->name ?? 'Alert').': '.$event->label));

        return response()->json(['ok' => true, 'alerts' => AlertEngine::visibleFor($user)]);
    }

    public function storeRule(Request $request): JsonResponse
    {
        abort_unless(Access::canManage($request->user()), 403);
        $rule = DashboardAlertRule::create(AlertEngine::cleanRule($request->all()) + ['updated_by' => $request->user()->id]);
        Activity::record('created', null, ['alert_rule' => $rule->name], null, $rule->name.' alert rule');

        return $this->afterRuleChange($request, $rule, 201);
    }

    public function updateRule(Request $request, DashboardAlertRule $rule): JsonResponse
    {
        abort_unless(Access::canManage($request->user()), 403);
        $data = AlertEngine::cleanRule($request->all(), $rule);
        if (AlertEngine::unavailable($rule)) {
            $data['enabled'] = false; // needs data the CRM does not record yet
        }
        $before = $rule->only(['enabled', 'priority', 'email_notification']);
        $rule->update($data + ['updated_by' => $request->user()->id]);
        Activity::record('updated', null, ['alert_rule' => $rule->name, 'before' => $before, 'after' => $rule->only(['enabled', 'priority', 'email_notification'])], null, $rule->name.' alert rule');

        return $this->afterRuleChange($request, $rule);
    }

    public function destroyRule(Request $request, DashboardAlertRule $rule): JsonResponse
    {
        abort_unless(Access::canManage($request->user()), 403);
        abort_if((bool) $rule->key, 422, 'The 17 standard rules cannot be deleted; switch them off instead.');
        Activity::record('deleted', null, ['alert_rule' => $rule->name], null, $rule->name.' alert rule');
        $rule->delete(); // its alert history goes with it; CRM records are untouched

        return response()->json(['ok' => true, 'alerts' => AlertEngine::visibleFor($request->user()), 'rules' => $this->rules($request->user())]);
    }

    /** A changed rule is checked straight away (without emails) so the dashboard shows its effect. */
    private function afterRuleChange(Request $request, DashboardAlertRule $rule, int $status = 200): JsonResponse
    {
        AlertEngine::evaluate(false);
        Cache::put('dashboard.alerts.check', 1, now()->addMinutes(AlertEngine::CHECK_MINUTES));

        return response()->json(['rule' => $this->ruleArray($rule->fresh()), 'alerts' => AlertEngine::visibleFor($request->user()), 'rules' => $this->rules($request->user())], $status);
    }

    // ── Roles & Visibility (owner only) ─────────────────────────────────────────────────────────

    /** Staff a company dashboard can be shared with (people with a role other than referral partner). */
    private function staff(): array
    {
        return User::query()->whereHas('roles', fn ($q) => $q->whereNotIn('name', ['Referral Partner']))
            ->orderBy('name')->limit(500)->get(['id', 'name', 'email'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'roles' => $u->getRoleNames()->implode(', ')])->all();
    }

    private function accessMeta(): array
    {
        $roles = Access::roles();
        $counts = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', User::class)->groupBy('roles.name')->selectRaw('roles.name, count(*) c')->pluck('c', 'name');

        return [
            'domains' => collect(Access::DOMAINS)->map(fn ($label, $k) => ['key' => $k, 'label' => $label, 'levels' => Access::DOMAIN_LEVELS[$k]])->values(),
            'levels' => collect(Access::LEVELS)->map(fn ($l, $k) => ['key' => $k, 'label' => $l[0], 'about' => $l[1]])->values(),
            'matrix' => Access::editableMatrix(),
            'stored' => array_map(fn ($d) => array_keys($d), Access::matrix()),
            'roles' => collect($roles)->map(fn ($r) => [
                'name' => $r, 'users' => (int) ($counts[$r] ?? 0),
                'defaults' => Access::defaultsFor($r),
                'guide' => Access::ROLE_MAP[strtolower($r)] ?? null,
                'permitted' => collect(Access::DOMAINS)->mapWithKeys(fn ($l, $d) => [$d => Access::roleHasPermission($r, $d)]),
            ])->values(),
        ];
    }

    public function updateAccess(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(Access::isOwner($user), 403, 'Only the owner can change Roles & Visibility.');
        $data = $request->validate(['matrix' => ['required', 'array']]);
        $changes = Access::saveMatrix($data['matrix'], $user);

        return response()->json(['access' => $this->accessMeta(), 'changes' => $changes, 'message' => $changes ? count($changes).' change'.(count($changes) === 1 ? '' : 's').' saved' : 'Nothing changed']);
    }

    public function resetAccess(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(Access::isOwner($user), 403, 'Only the owner can change Roles & Visibility.');
        $data = $request->validate(['role' => ['nullable', 'string', 'max:60']]);
        abort_if(isset($data['role']) && !in_array($data['role'], Access::roles(), true), 422, 'Unknown role.');
        Access::resetMatrix($data['role'] ?? null, $user);

        return response()->json(['access' => $this->accessMeta(), 'message' => 'Back to the recommended settings']);
    }
}
