<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use App\Models\Dashboard;
use App\Models\DashboardAlertRule;
use App\Support\DashboardStudio\AlertEngine;
use App\Support\DashboardStudio\Catalog;
use App\Support\DashboardStudio\Context;
use App\Support\DashboardStudio\Studio;
use Illuminate\Support\Facades\DB;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Customizable dashboard, phase 5: the guide's launch checklist (Step 8) items that the other suites do not cover. */
class DashboardQaTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $sales;
    private Tour $niagara;
    private Tour $ottawa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        Cache::flush();
        $this->owner = User::factory()->create(['name' => 'Owner Person']);
        $this->owner->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $role = Role::firstOrCreate(['name' => 'Sales Manager', 'guard_name' => 'web']);
        $role->syncPermissions(Permission::whereIn('name', ['list-bookings', 'list-leads', 'list-customers'])->get());
        $this->sales = User::factory()->create(['name' => 'Sam Sales']);
        $this->sales->assignRole($role);

        $this->travelTo(now('America/Toronto')->setTime(10, 0)->utc());
        $this->niagara = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-'.uniqid()]]);
        $this->ottawa = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Ottawa', 'slug' => 'ottawa-'.uniqid()]]);
    }

    private function booking(Tour $tour, string $total, int $inDays = 20): Booking
    {
        $d = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now('America/Toronto')->addDays($inDays)->format('Y-m-d').' 09:00:00', 'price' => $total, 'currency' => 'CAD', 'capacity' => 20, 'reserved_seats' => 0, 'status' => 'available']);

        return Booking::create(['tour_id' => $tour->id, 'tour_departure_id' => $d->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'Test', 'email' => uniqid().'@example.com', 'phone' => '416-555-0101', 'participant_count' => 1, 'seat_count' => 1, 'currency' => 'CAD', 'total_amount' => $total, 'deposit_amount' => '0.00']);
    }

    private function pay(Booking $b, string $amount, ?string $on = null): void
    {
        BookingMoney::record($b, ['amount' => $amount, 'method' => 'etransfer', 'paid_on' => $on ?? now('America/Toronto')->toDateString()], $this->owner, true);
    }

    private function figures(User $user, array $widgets, array $global = []): array
    {
        return $this->actingAs($user)->postJson(route('dashboard-studio.query'), ['widgets' => $widgets, 'global' => $global + ['date_range' => 'all_time']])->assertOk()->json('results');
    }

    /** QA 1: sales = received + outstanding, and instalments split without rounding drift. */
    public function test_sales_reconcile_with_payments_and_outstanding_balances(): void
    {
        $a = $this->booking($this->niagara, '300.00');
        $b = $this->booking($this->ottawa, '1000.00', 60);
        $c = $this->booking($this->ottawa, '149.99', 3);
        $this->pay($a, '100.00');
        $this->pay($b, '333.33');
        $this->pay($b, '0.01');
        $this->pay($c, '149.99');
        // An instalment plan that does not divide evenly: 666.66 left in three parts.
        $b->forceFill(['payment_plan' => ['registered_on' => now('America/Toronto')->subDays(10)->toDateString(), 'deposit' => '333.34', 'items' => [
            ['due_date' => now('America/Toronto')->subDays(2)->toDateString(), 'amount' => '222.22'],
            ['due_date' => now('America/Toronto')->addDays(5)->toDateString(), 'amount' => '222.22'],
            ['due_date' => now('America/Toronto')->addDays(40)->toDateString(), 'amount' => '222.22'],
        ]]])->save();

        $r = $this->figures($this->owner, [
            ['ref' => 'sales', 'type_key' => 'fin_total_sales_value'],
            ['ref' => 'received', 'type_key' => 'fin_payments_received'],
            ['ref' => 'outstanding', 'type_key' => 'fin_outstanding_balances', 'display' => 'collection_bar'],
        ]);

        $this->assertEqualsWithDelta(1449.99, $r['sales']['value'], 0.001);
        $this->assertEqualsWithDelta(583.33, $r['received']['value'], 0.001);
        $this->assertEqualsWithDelta(866.66, $r['outstanding']['value'], 0.001);
        $this->assertEqualsWithDelta($r['sales']['value'], $r['received']['value'] + $r['outstanding']['value'], 0.001, 'no amount is lost or counted twice');
        $this->assertEqualsWithDelta($r['outstanding']['value'], array_sum(array_column($r['outstanding']['buckets'], 'value')), 0.001, 'the collection bar adds up to the outstanding total');
        $this->assertEqualsWithDelta(222.22, array_column($r['outstanding']['buckets'], 'value', 'key')['overdue'], 0.001, 'only the missed instalment is overdue');
        $this->assertEqualsWithDelta(222.22, array_column($r['outstanding']['buckets'], 'value', 'key')['week'], 0.001);
    }

    /** QA 2: three copies of one widget, each with its own scope, give their own totals and links. */
    public function test_copies_of_one_widget_keep_their_own_scope(): void
    {
        $this->pay($this->booking($this->niagara, '400.00'), '150.00');
        $this->pay($this->booking($this->ottawa, '400.00'), '90.00', now('America/Toronto')->subDays(40)->toDateString());

        $r = $this->figures($this->owner, [
            ['ref' => 'today', 'type_key' => 'fin_payments_received', 'date_range' => 'today'],
            ['ref' => 'ottawa', 'type_key' => 'fin_payments_received', 'filters' => ['category' => null, 'tour' => $this->ottawa->id]],
            ['ref' => 'all', 'type_key' => 'fin_payments_received'],
        ]);

        $this->assertEqualsWithDelta(150.0, $r['today']['value'], 0.001);
        $this->assertEqualsWithDelta(240.0, $r['all']['value'], 0.001);
        $this->assertNotSame($r['today']['url'], $r['all']['url'], 'each copy links to its own period in the payments ledger');
        $this->assertStringContainsString('from='.now('America/Toronto')->toDateString(), urldecode($r['today']['url']));
    }

    /** QA 4: a sales person never receives a money figure, from any widget or chart, nor the finance pages. */
    public function test_no_money_reaches_a_sales_person_from_any_widget(): void
    {
        $this->pay($this->booking($this->niagara, '500.00'), '200.00');
        $widgets = array_map(fn ($w) => ['ref' => $w['key'], 'type_key' => $w['key']], Catalog::all());
        $r = $this->figures($this->sales, $widgets);

        $this->assertCount(count(Catalog::all()), $r);
        foreach (Catalog::all() as $w) {
            if (in_array($w['domain'], ['revenue', 'profit', 'expenses', 'payments'], true)) {
                $this->assertSame(['restricted' => true], $r[$w['key']], $w['key'].' must not be sent to sales');
            }
        }
        $json = json_encode($r);
        $this->assertStringNotContainsString('500', $json, 'the sale amount appears nowhere');
        $this->assertStringNotContainsString('300', $json, 'the balance appears nowhere');

        $this->actingAs($this->sales)->get(route('payments.index'))->assertForbidden();
        $this->actingAs($this->sales)->putJson(route('dashboard-studio.access.update'), ['matrix' => []])->assertForbidden();
    }

    /** QA 7: one request for all figures of a dashboard; a second load comes from the short cache. */
    public function test_all_figures_arrive_in_one_batch_and_are_cached(): void
    {
        $b = $this->booking($this->niagara, '250.00');
        $widgets = array_map(fn ($w) => ['ref' => $w['key'], 'type_key' => $w['key']], array_slice(Catalog::all(), 0, 40));

        $first = $this->figures($this->owner, $widgets);
        $this->assertCount(40, $first);
        DB::table('bookings')->where('id', $b->id)->update(['total_amount' => '1249.00']); // behind the app's back: only Refresh can see it
        $again = $this->figures($this->owner, $widgets);
        $this->assertSame($first['fin_total_sales_value'] ?? null, $again['fin_total_sales_value'] ?? null, 'served from the cache');

        $fresh = $this->actingAs($this->owner)->postJson(route('dashboard-studio.query'), ['widgets' => $widgets, 'global' => ['date_range' => 'all_time'], 'fresh' => true])->json('results');
        $this->assertEqualsWithDelta(1249.0, $fresh['fin_total_sales_value']['value'], 0.001, 'Refresh skips the cache');
    }

    /** QA round 1, bug 1: trip staff see alerts of their own trips only; lead alerts need lead access. */
    public function test_trip_staff_see_only_alerts_of_their_own_trips(): void
    {
        $mine = $this->booking($this->niagara, '100.00', 4)->departure;
        $this->booking($this->ottawa, '100.00', 4);
        AlertEngine::evaluate(false);
        $this->assertSame(2, collect(AlertEngine::visibleFor($this->owner))->firstWhere('key', 'alert_missing_tour_leader')['count']);

        $role = Role::firstOrCreate(['name' => 'Tour Leader', 'guard_name' => 'web']);
        $role->syncPermissions(Permission::whereIn('name', ['list-assigned-departures'])->get());
        $driver = User::factory()->create();
        $driver->assignRole($role);
        DB::table('departure_staff')->insert(['tour_departure_id' => $mine->id, 'user_id' => $driver->id, 'role' => 'driver', 'created_at' => now(), 'updated_at' => now()]);
        $groups = collect(AlertEngine::visibleFor($driver->fresh()));
        $this->assertSame(1, $groups->firstWhere('key', 'alert_missing_tour_leader')['count'], 'only the trip this person works on');

        $this->assertSame('marketing', AlertEngine::domain(DashboardAlertRule::where('key', 'alert_unanswered_lead')->first()));
        // The owner previewing the role sees what an unassigned tour leader would: no trip alerts.
        $this->actingAs($this->owner)->get(route('home', ['as_role' => 'Tour Leader']))->assertOk();
        $this->assertNull(collect($this->actingAs($this->owner)->getJson(route('dashboard-studio.alerts', ['as_role' => 'Tour Leader']))->json('alerts'))->firstWhere('key', 'alert_missing_tour_leader'));
    }

    /** QA round 1, bug 2: hidden amounts are hidden in tables and notes too. */
    public function test_hidden_amounts_cover_tables_and_notes(): void
    {
        $this->pay($this->booking($this->niagara, '480.00', -3), '480.00');
        $r = $this->figures($this->owner, [['ref' => 't', 'type_key' => 'fin_profit_per_trip', 'display' => 'table'], ['ref' => 'n', 'type_key' => 'fin_net_profit']], ['mask' => true]);
        $this->assertNotEmpty($r['t']['rows']);
        foreach ($r['t']['rows'] as $row) {
            $this->assertNull($row['sales']);
            $this->assertNull($row['profit']);
        }
        $this->assertStringNotContainsString('$', (string) ($r['n']['note'] ?? ''));
        $this->assertStringNotContainsString('480', json_encode($r));
    }

    /** QA round 1, bugs 3 and 4: net profit follows the trip filters; a year compares with the year before. */
    public function test_net_profit_follows_filters_and_a_year_compares_with_last_year(): void
    {
        $this->pay($this->booking($this->niagara, '300.00', -3), '300.00');
        $all = $this->figures($this->owner, [['ref' => 'n', 'type_key' => 'fin_net_profit']], ['date_range' => 'this_year']);
        $none = $this->figures($this->owner, [['ref' => 'n', 'type_key' => 'fin_net_profit']], ['date_range' => 'this_year', 'location' => 999999]);
        $this->assertSame(0.0, (float) $none['n']['value']);
        $this->assertStringContainsString('Only trips already run (0)', $none['n']['note']);
        $this->assertNotSame($all['n']['note'], $none['n']['note']);

        $c = (new Context($this->owner, 'this_year'))->withComparison('previous_month');
        $this->assertSame(now('America/Toronto')->subYear()->startOfYear()->toDateString(), $c->previous->fromDate());
        $this->assertSame(now('America/Toronto')->subYear()->endOfYear()->toDateString(), $c->previous->toDate());
        $q = (new Context($this->owner, 'last_month'));
        $this->assertSame(now('America/Toronto')->subMonthNoOverflow()->startOfMonth()->toDateString(), $q->fromDate());
    }

    /** QA round 1, bug 5: every save keeps the earlier layout, which can be restored. */
    public function test_an_earlier_version_can_be_restored(): void
    {
        Studio::ensureDefaults();
        $d = Studio::createFromPreset('sales', $this->owner, false, 'Versioned');
        $before = Studio::serialize($d, $this->owner);
        $this->actingAs($this->owner)->putJson(route('dashboard-studio.update', $d), ['name' => 'Versioned v2', 'sections' => $before['sections'], 'widgets' => []])->assertOk();
        $this->assertSame(0, $d->widgets()->count());

        $versions = $this->actingAs($this->owner)->getJson(route('dashboard-studio.versions', $d))->assertOk()->json('versions');
        $this->assertCount(1, $versions);
        $this->assertSame(count($before['widgets']), $versions[0]['widgets']);
        $this->actingAs($this->sales)->getJson(route('dashboard-studio.versions', $d))->assertForbidden();

        $this->actingAs($this->owner)->postJson(route('dashboard-studio.versions.restore', [$d, $versions[0]['id']]))->assertOk();
        $this->assertSame(count($before['widgets']), $d->widgets()->count());
        $this->assertSame('Versioned', $d->fresh()->name);
        $this->assertCount(2, Studio::versions($d), 'the replaced layout is kept too');
    }
}
