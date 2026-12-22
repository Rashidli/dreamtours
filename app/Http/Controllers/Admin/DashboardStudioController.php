<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dashboard;
use App\Models\User;
use App\Support\Activity;
use App\Support\DashboardStudio\Access;
use App\Support\DashboardStudio\Catalog;
use App\Support\DashboardStudio\Context;
use App\Support\DashboardStudio\Studio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The customizable dashboard and its Settings Studio. The page renders the live dashboard; the side panel edits a
 * copy of the configuration in the browser and every change re-renders the dashboard at once; Save stores it.
 * Figures come from one batch request (query), checked against the person's access on the server.
 */
class DashboardStudioController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        // Referral partners only have their own page (CRM §17).
        if ($user->can('view-partner-portal') && !$user->can('list-bookings')) {
            return redirect()->route('partner-portal.index');
        }
        // Trip staff (a tour leader, a driver) land on their own trips, not on company-wide figures.
        if (!$user->can('list-bookings') && !$user->can('list-tours') && ($user->can('list-assigned-departures') || $user->tripAssignments()->exists())) {
            return redirect()->route('my-trips.index');
        }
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
            'currencies' => collect(Studio::CURRENCIES)->map(fn ($label, $code) => ['code' => $code, 'label' => $label, 'rate' => $code === 'CAD' ? 1 : ($rates[$code]['rate'] ?? null), 'date' => $rates[$code]['date'] ?? null])->values(),
            'categories' => Studio::categories(),
            'locations' => Studio::locations(),
            'roles' => DB::table('roles')->whereNotIn('name', ['superadmin', 'test'])->orderBy('name')->pluck('name'),
            'savedFilters' => Studio::savedFilters($user),
            'can' => ['manage' => $manage, 'money' => Access::can($user, 'revenue') || Access::can($user, 'payments'), 'owner' => Access::isOwner($user)],
            'urls' => [
                'query' => route('dashboard-studio.query'),
                'save' => route('dashboard-studio.update', $dashboard),
                'base' => url('admin/dashboards'),
                'home' => route('home'),
                'prefs' => route('dashboard-studio.prefs'),
                'rates' => route('dashboard-studio.rates'),
            ],
            'tab' => in_array($tab, ['general', 'widgets', 'layout', 'saved'], true) ? $tab : null,
            'user' => ['id' => $user->id, 'name' => $user->name, 'first' => str($user->name)->before(' ')->value()],
            'today' => now(\App\Support\TripTime::tz())->format('l, F j, Y'),
        ];
    }

    /** One batch: every widget on screen, evaluated with the person's access. */
    public function query(Request $request): JsonResponse
    {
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
        Studio::resetToPreset($dashboard);
        Activity::record('updated', $dashboard, ['reset' => 'to preset']);

        return response()->json(['dashboard' => Studio::serialize($dashboard->fresh(), $request->user())]);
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
}
