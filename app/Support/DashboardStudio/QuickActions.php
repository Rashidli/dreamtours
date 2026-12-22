<?php

namespace App\Support\DashboardStudio;

use App\Models\Dashboard;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Quick actions (guide step 6): shortcut buttons above the dashboard. Each dashboard keeps its own order, labels,
 * colours and which are on; a button shows only to people allowed to do that action.
 */
class QuickActions
{
    /** key => [label, icon, route, route params, permission, on by default, hint] */
    public const CATALOG = [
        'new_booking' => ['Add booking', 'ri-add-circle-line', 'bookings.create', [], 'create-bookings', true, null],
        'new_tour' => ['Add tour', 'ri-map-pin-add-line', 'tours.create', [], 'create-tours', true, null],
        'record_payment' => ['Record payment', 'ri-money-dollar-circle-line', 'payments.index', ['tab' => 'outstanding'], 'record-payments', true, 'Opens balances to pay; record it on the booking'],
        'add_expense' => ['Add expense', 'ri-bill-line', 'expenses.create', [], 'create-expenses', true, null],
        'add_customer' => ['Add customer', 'ri-user-add-line', 'customers.create', [], 'create-customers', true, null],
        'add_lead' => ['Add lead', 'ri-user-star-line', 'leads.create', [], 'create-leads', true, null],
        'seat_hold' => ['Seat hold', 'ri-timer-line', 'seat-holds.index', [], 'create-bookings', true, 'Opens Seat holds'],
        'registration_link' => ['Registration link', 'ri-links-line', 'registration-links.index', [], 'manage-registration-links', true, 'Opens Registration links'],
        'add_partner' => ['Add partner', 'ri-team-line', 'partners.index', [], 'edit-partners', false, 'Opens Partners'],
        'create_campaign' => ['Create campaign', 'ri-advertisement-line', 'campaigns.create', [], 'edit-campaigns', false, null],
        'assign_leader' => ['Assign tour leader', 'ri-user-settings-line', 'tours.index', [], 'assign-departure-staff', false, 'Opens Tours: pick the date, then Staff'],
        'assign_vehicle' => ['Assign vehicle', 'ri-bus-line', 'tours.index', [], 'manage-seating', false, 'Opens Tours: pick the date, then Vehicles'],
        'seating_plan' => ['Seating plan', 'ri-layout-grid-line', 'tours.index', [], 'manage-seating', false, 'Opens Tours: pick the date, then Seating'],
        'group_email' => ['Send group email', 'ri-mail-send-line', 'messages.compose', [], 'send-messages', false, null],
        'export_passengers' => ['Passenger list', 'ri-file-list-3-line', 'tours.index', [], 'list-bookings', false, 'Opens Tours: pick the date, then Passengers'],
        'financial_report' => ['Financial report', 'ri-line-chart-line', 'finance.index', [], 'view-finance-dashboard', false, null],
        'visa_enquiry' => ['Visa enquiry', 'ri-passport-line', 'visa-enquiries.index', [], 'list-visa-enquiries', false, 'Opens Visa enquiries'],
        'add_waitlist' => ['Add to waitlist', 'ri-list-ordered', 'waitlist.index', [], 'list-bookings', false, 'Opens Waitlist'],
    ];

    /** The dashboard's 18 actions in its order, each marked whether this person may use it. */
    public static function forDashboard(Dashboard $d, User $user): array
    {
        $stored = $d->relationLoaded('quickActions') ? $d->quickActions : $d->quickActions()->get();
        $stored = $stored->keyBy('action_key');
        $list = [];
        $i = 0;
        foreach (self::CATALOG as $key => [$label, $icon, $route, $params, $perm, $on, $hint]) {
            $row = $stored->get($key);
            $list[] = [
                'key' => $key, 'default_label' => $label, 'label' => $row?->label ?: $label, 'icon' => $icon, 'hint' => $hint,
                'enabled' => $row ? (bool) $row->enabled : $on, 'colour' => $row?->colour, 'sort' => $row ? (int) $row->sort_order : 100 + $i++,
                'url' => Route::has($route) ? route($route, $params) : null, 'allowed' => $user->can($perm) && Route::has($route),
            ];
        }
        usort($list, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return $list;
    }

    /** Stores the order, labels, colours and on/off of the actions sent (unknown keys are ignored). */
    public static function save(Dashboard $d, array $actions): void
    {
        foreach (array_values($actions) as $i => $a) {
            $key = (string) ($a['key'] ?? '');
            if (!isset(self::CATALOG[$key])) {
                continue;
            }
            $colour = (string) ($a['colour'] ?? '');
            $d->quickActions()->updateOrCreate(['action_key' => $key], [
                'label' => mb_substr(trim((string) ($a['label'] ?? '')) ?: self::CATALOG[$key][0], 0, 60),
                'enabled' => (bool) ($a['enabled'] ?? false),
                'colour' => preg_match('/^#[0-9a-fA-F]{6}$/', $colour) ? $colour : null,
                'sort_order' => $i,
            ]);
        }
    }
}
