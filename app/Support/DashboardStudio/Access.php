<?php

namespace App\Support\DashboardStudio;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may see which kind of figure (guide §7 "Role-Based Access Control"). Enforced on the server: a widget whose
 * domain is hidden for the person is never computed and its value never leaves the server.
 *
 * Two layers, both must allow:
 *  1. the existing permission behind the records (view-financial-info for money, list-bookings for bookings…);
 *  2. the Roles & Visibility matrix (dashboard_role_access), which can only narrow it further.
 */
class Access
{
    public const DOMAINS = [
        'bookings' => 'Bookings',
        'customers' => 'Customers',
        'revenue' => 'Revenue',
        'profit' => 'Profit',
        'expenses' => 'Expenses',
        'payments' => 'Payments',
        'passenger_lists' => 'Passenger lists',
        'seating' => 'Seating plans',
        'marketing' => 'Marketing',
        'website' => 'Website & admin',
        'dashboard_config' => 'Dashboard configuration',
    ];

    public const LEVELS = [
        'allow' => ['Allow', 'Full visibility of the figures and the records behind them'],
        'optional' => ['Optional', 'On, at the owner\'s discretion — switch to Hidden to turn it off'],
        'limited' => ['Limited', 'Totals only — lists with names, emails and phone numbers are withheld'],
        'assigned' => ['Assigned only', 'Only the trips the person is assigned to (as leader or driver)'],
        'personal' => ['Personal only', 'May build personal dashboards, not change the company ones'],
        'none' => ['Hidden', 'No widgets, charts or figures of this kind'],
    ];

    /** The guide's default matrix, for its five roles. Our role names map onto them (ROLE_MAP). */
    public const DEFAULTS = [
        'Owner' => ['bookings' => 'allow', 'customers' => 'allow', 'revenue' => 'allow', 'profit' => 'allow', 'expenses' => 'allow', 'payments' => 'allow', 'passenger_lists' => 'allow', 'seating' => 'allow', 'marketing' => 'allow', 'website' => 'allow', 'dashboard_config' => 'allow'],
        'Manager' => ['bookings' => 'allow', 'customers' => 'allow', 'revenue' => 'optional', 'profit' => 'optional', 'expenses' => 'optional', 'payments' => 'allow', 'passenger_lists' => 'allow', 'seating' => 'allow', 'marketing' => 'optional', 'website' => 'allow', 'dashboard_config' => 'optional'],
        'Sales' => ['bookings' => 'allow', 'customers' => 'allow', 'revenue' => 'optional', 'profit' => 'none', 'expenses' => 'none', 'payments' => 'limited', 'passenger_lists' => 'allow', 'seating' => 'allow', 'marketing' => 'optional', 'website' => 'allow', 'dashboard_config' => 'personal'],
        'Accountant' => ['bookings' => 'allow', 'customers' => 'limited', 'revenue' => 'allow', 'profit' => 'allow', 'expenses' => 'allow', 'payments' => 'allow', 'passenger_lists' => 'none', 'seating' => 'none', 'marketing' => 'none', 'website' => 'none', 'dashboard_config' => 'personal'],
        'Tour Leader' => ['bookings' => 'assigned', 'customers' => 'assigned', 'revenue' => 'none', 'profit' => 'none', 'expenses' => 'none', 'payments' => 'none', 'passenger_lists' => 'assigned', 'seating' => 'assigned', 'marketing' => 'none', 'website' => 'none', 'dashboard_config' => 'personal'],
    ];

    /** DreamTour role name => the guide role whose defaults it starts from. Superadmin always sees everything. */
    public const ROLE_MAP = ['admin' => 'Manager', 'Regional Manager' => 'Manager', 'Sales Manager' => 'Sales', 'Accountant' => 'Accountant', 'Tour Leader' => 'Tour Leader', 'Content Manager' => 'Sales', 'editor' => 'Sales'];

    /** The permission(s) behind each domain: any one of them is enough. */
    private const PERMISSIONS = [
        'bookings' => ['list-bookings'],
        'customers' => ['list-customers'],
        'revenue' => ['view-financial-info'],
        'profit' => ['view-finance-dashboard'],
        'expenses' => ['view-finance-dashboard', 'list-expenses'],
        'payments' => ['view-financial-info'],
        'passenger_lists' => ['list-bookings'],
        'seating' => ['manage-seating', 'list-bookings'],
        'marketing' => ['list-leads', 'list-campaigns'],
        'website' => ['list-tours', 'list-pages', 'list-activity-log'],
        'dashboard_config' => [],
    ];

    private const RANK = ['none' => 0, 'personal' => 1, 'assigned' => 2, 'limited' => 3, 'optional' => 4, 'allow' => 5];

    /** @var array<int, array<string, string>> per user id, for the request */
    private static array $memo = [];

    public static function isOwner(User $user): bool
    {
        return $user->hasRole('superadmin');
    }

    /** The access level (a LEVELS key) this person has to a domain. */
    public static function level(User $user, string $domain): string
    {
        return (self::$memo[$user->id] ??= self::compute($user))[$domain] ?? 'none';
    }

    public static function can(User $user, string $domain): bool
    {
        return self::level($user, $domain) !== 'none';
    }

    public static function canManage(User $user): bool
    {
        return in_array(self::level($user, 'dashboard_config'), ['allow', 'optional'], true) && $user->can('manage-dashboards');
    }

    public static function forget(): void
    {
        self::$memo = [];
        Cache::forget('dashboard.role_access');
    }

    /** @return array<string, string> */
    private static function compute(User $user): array
    {
        $out = [];
        if (self::isOwner($user)) {
            return array_fill_keys(array_keys(self::DOMAINS), 'allow');
        }
        $matrix = self::matrix();
        $roles = $user->getRoleNames()->all();
        $assignedStaff = $user->can('list-assigned-departures') || $user->tripAssignments()->exists();
        foreach (self::DOMAINS as $domain => $label) {
            if ($domain === 'dashboard_config') {
                $permitted = true;
            } else {
                $permitted = false;
                foreach (self::PERMISSIONS[$domain] as $p) {
                    $permitted = $permitted || $user->can($p);
                }
            }
            // Trip staff without company-wide access see their own trips (guide: "Assigned only").
            if (!$permitted && $assignedStaff && in_array($domain, ['bookings', 'passenger_lists', 'seating', 'customers'], true)) {
                $out[$domain] = 'assigned';
                continue;
            }
            if (!$permitted) {
                $out[$domain] = 'none';
                continue;
            }
            // The matrix narrows: the most generous of the person's roles that have a row; a role with no row leaves it to the permission.
            $best = null;
            foreach ($roles as $role) {
                $level = $matrix[$role][$domain] ?? null;
                if ($level === null) {
                    $best = 'allow';
                    break;
                }
                $best = ($best === null || self::RANK[$level] > self::RANK[$best]) ? $level : $best;
            }
            $level = $best ?? 'allow';
            if ($domain === 'dashboard_config') {
                $level = $user->can('manage-dashboards') ? ($level === 'personal' ? 'personal' : $level) : 'personal';
                $level = $level === 'none' ? 'personal' : $level;
            }
            $out[$domain] = $level;
        }

        return $out;
    }

    /** @return array<string, array<string, string>> role name => domain => level */
    public static function matrix(): array
    {
        return Cache::remember('dashboard.role_access', 300, function () {
            if (!Schema::hasTable('dashboard_role_access')) {
                return [];
            }
            $out = [];
            foreach (DB::table('dashboard_role_access')->get() as $row) {
                $out[$row->role_name][$row->domain] = $row->access;
            }

            return $out;
        });
    }

    /** The matrix as shown in Roles & Visibility: stored rows, else the guide default for the mapped role. */
    public static function editableMatrix(): array
    {
        $stored = self::matrix();
        $roles = DB::table('roles')->whereNotIn('name', ['superadmin', 'Referral Partner', 'test'])->orderBy('name')->pluck('name');
        $out = [];
        foreach ($roles as $role) {
            $defaults = self::DEFAULTS[self::ROLE_MAP[$role] ?? 'Manager'];
            foreach (self::DOMAINS as $domain => $label) {
                $out[$role][$domain] = $stored[$role][$domain] ?? $defaults[$domain];
            }
        }

        return $out;
    }

    /** Store the defaults for roles that have no rows yet, so the matrix in force matches what the screen shows. */
    public static function seedDefaults(): void
    {
        if (DB::table('dashboard_role_access')->exists()) {
            return;
        }
        $now = now();
        foreach (self::editableMatrix() as $role => $domains) {
            foreach ($domains as $domain => $level) {
                DB::table('dashboard_role_access')->insertOrIgnore(['role_name' => $role, 'domain' => $domain, 'access' => $level, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        self::forget();
    }
}
