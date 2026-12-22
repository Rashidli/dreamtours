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

    /** DreamTour role name (lower case) => the guide role whose defaults it starts from. Superadmin always sees everything. */
    public const ROLE_MAP = ['admin' => 'Manager', 'regional manager' => 'Manager', 'regianal manager' => 'Manager', 'sales manager' => 'Sales', 'accountant' => 'Accountant', 'tour leader' => 'Tour Leader', 'content manager' => 'Sales', 'editor' => 'Sales'];

    /** Levels that make sense per domain (the screen offers only these; saving refuses others). */
    public const DOMAIN_LEVELS = [
        'bookings' => ['allow', 'limited', 'assigned', 'none'],
        'customers' => ['allow', 'limited', 'assigned', 'none'],
        'revenue' => ['allow', 'optional', 'none'],
        'profit' => ['allow', 'optional', 'none'],
        'expenses' => ['allow', 'optional', 'none'],
        'payments' => ['allow', 'limited', 'none'],
        'passenger_lists' => ['allow', 'limited', 'assigned', 'none'],
        'seating' => ['allow', 'assigned', 'none'],
        'marketing' => ['allow', 'optional', 'none'],
        'website' => ['allow', 'none'],
        'dashboard_config' => ['allow', 'optional', 'personal'],
    ];

    /** Owner preview ("see the dashboard as this role"): the role being previewed, for this request only. */
    private static ?string $preview = null;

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
        return self::$preview === null && $user->hasRole('superadmin');
    }

    /** The real owner, even during a preview (who may start or leave one). */
    public static function isRealOwner(User $user): bool
    {
        return $user->hasRole('superadmin');
    }

    /** Owner only: for the rest of this request, act as a person who has just this role. Read-only by design. */
    public static function preview(User $user, ?string $role): bool
    {
        self::endPreview();
        if (!$role || !self::isRealOwner($user) || !in_array($role, self::roles(), true)) {
            return false;
        }
        self::$preview = $role;
        self::$memo = [];

        return true;
    }

    /** Every request starts outside a preview (also in long-running workers and tests). */
    public static function endPreview(): void
    {
        if (self::$preview !== null) {
            self::$preview = null;
            self::$memo = [];
        }
    }

    public static function previewing(): ?string
    {
        return self::$preview;
    }

    /** The person's role names (the previewed role during a preview). */
    public static function roleNames(User $user): array
    {
        return self::$preview !== null ? [self::$preview] : $user->getRoleNames()->all();
    }

    /** A permission check that follows the preview. */
    public static function userCan(User $user, string $permission): bool
    {
        if (self::$preview === null) {
            return $user->can($permission);
        }

        return in_array($permission, self::rolePermissions(self::$preview), true);
    }

    /** @return string[] */
    private static function rolePermissions(string $role): array
    {
        static $cache = [];

        return $cache[$role] ??= DB::table('role_has_permissions')->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')->where('roles.name', $role)->pluck('permissions.name')->all();
    }

    /** Roles shown in Roles & Visibility (superadmin always sees everything, so it has no row). */
    public static function roles(): array
    {
        return DB::table('roles')->where('name', '!=', 'superadmin')->orderBy('name')->pluck('name')->all();
    }

    /** The guide defaults for one of our roles; a role the guide does not know is left to its permissions. */
    public static function defaultsFor(string $role): array
    {
        $guide = self::ROLE_MAP[strtolower($role)] ?? null;

        return $guide ? self::DEFAULTS[$guide] : array_merge(array_fill_keys(array_keys(self::DOMAINS), 'allow'), ['dashboard_config' => 'optional']);
    }

    /** Does the role hold a permission behind the domain? Without one the matrix cannot open it. */
    public static function roleHasPermission(string $role, string $domain): bool
    {
        if ($domain === 'dashboard_config') {
            return true;
        }

        return (bool) array_intersect(self::PERMISSIONS[$domain], self::rolePermissions($role));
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
        return self::$preview === null && in_array(self::level($user, 'dashboard_config'), ['allow', 'optional'], true) && $user->can('manage-dashboards');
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
        $roles = self::roleNames($user);
        $assignedStaff = self::userCan($user, 'list-assigned-departures') || (self::$preview === null ? $user->tripAssignments()->exists() : $roles === ['Tour Leader']);
        foreach (self::DOMAINS as $domain => $label) {
            if ($domain === 'dashboard_config') {
                $permitted = true;
            } else {
                $permitted = false;
                foreach (self::PERMISSIONS[$domain] as $p) {
                    $permitted = $permitted || self::userCan($user, $p);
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
            // The matrix narrows: the most generous of the person's roles (a stored row, else the guide default).
            $best = null;
            foreach ($roles as $role) {
                $level = $matrix[$role][$domain] ?? self::defaultsFor($role)[$domain];
                $best = ($best === null || self::RANK[$level] > self::RANK[$best]) ? $level : $best;
            }
            $level = $best ?? 'allow';
            if ($domain === 'dashboard_config') {
                $level = self::userCan($user, 'manage-dashboards') && $level !== 'none' ? $level : 'personal';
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

    /** The matrix in force, as shown in Roles & Visibility: stored rows, else the guide default. */
    public static function editableMatrix(): array
    {
        $stored = self::matrix();
        $out = [];
        foreach (self::roles() as $role) {
            $defaults = self::defaultsFor($role);
            foreach (self::DOMAINS as $domain => $label) {
                $out[$role][$domain] = $stored[$role][$domain] ?? $defaults[$domain];
            }
        }

        return $out;
    }

    /**
     * Owner only: store the matrix. Unknown roles, domains or levels are refused; a role's row is written only where
     * it differs from what is stored, and every change is recorded in the activity history.
     *
     * @param  array<string, array<string, string>>  $matrix
     * @return array<int, string> the changes, as "Role · Domain: Old → New"
     */
    public static function saveMatrix(array $matrix, User $by): array
    {
        $current = self::editableMatrix();
        $changes = [];
        $now = now();
        foreach ($matrix as $role => $domains) {
            if (!isset($current[$role]) || !is_array($domains)) {
                continue;
            }
            foreach ($domains as $domain => $level) {
                if (!isset(self::DOMAIN_LEVELS[$domain]) || !in_array($level, self::DOMAIN_LEVELS[$domain], true) || $current[$role][$domain] === $level) {
                    continue;
                }
                DB::table('dashboard_role_access')->updateOrInsert(['role_name' => $role, 'domain' => $domain], ['access' => $level, 'updated_by' => $by->id, 'updated_at' => $now, 'created_at' => $now]);
                $changes[] = $role.' · '.self::DOMAINS[$domain].': '.self::LEVELS[$current[$role][$domain]][0].' → '.self::LEVELS[$level][0];
            }
        }
        if ($changes) {
            \App\Support\Activity::record('dashboard_access_changed', null, ['changes' => $changes], null, 'Dashboard roles & visibility');
            self::forget();
            Cache::forget('dashboard.alerts.version');
        }

        return $changes;
    }

    /** Owner only: put one role (or all) back to the guide defaults. */
    public static function resetMatrix(?string $role, User $by): void
    {
        $q = DB::table('dashboard_role_access');
        if ($role) {
            $q->where('role_name', $role);
        }
        $q->delete();
        \App\Support\Activity::record('dashboard_access_reset', null, ['role' => $role ?? 'all roles'], null, 'Dashboard roles & visibility');
        self::forget();
        Cache::forget('dashboard.alerts.version');
    }
}
