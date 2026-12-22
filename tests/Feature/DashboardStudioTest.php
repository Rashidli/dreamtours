<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Dashboard;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\DashboardStudio\Catalog;
use App\Support\DashboardStudio\Studio;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Customizable dashboard (Dashboard Settings Studio), phase 1: catalog, figures, access, saving, saved dashboards. */
class DashboardStudioTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $sales;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->owner = User::factory()->create(['name' => 'Owner Person']);
        $this->owner->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));

        // A sales person: bookings and leads, no money.
        $role = Role::firstOrCreate(['name' => 'Sales Manager', 'guard_name' => 'web']);
        $role->syncPermissions(Permission::whereIn('name', ['list-bookings', 'list-leads', 'list-customers'])->get());
        $this->sales = User::factory()->create(['name' => 'Sam Sales']);
        $this->sales->assignRole($role);

        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-'.uniqid()]]);
        $d = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now()->addDays(5)->setTime(12, 0), 'price' => 150, 'currency' => 'CAD', 'capacity' => 10, 'reserved_seats' => 0, 'status' => 'available']);
        $this->booking = Booking::create(['tour_id' => $tour->id, 'tour_departure_id' => $d->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'Ana', 'last_name' => 'Test', 'email' => 'ana@example.com', 'phone' => '416-555-0101', 'participant_count' => 2, 'seat_count' => 2, 'currency' => 'CAD', 'total_amount' => '300.00', 'deposit_amount' => '0.00']);
    }

    private function figures(User $user, array $widgets, array $global = []): array
    {
        return $this->actingAs($user)->postJson(route('dashboard-studio.query'), ['widgets' => $widgets, 'global' => $global + ['date_range' => 'this_month']])->assertOk()->json('results');
    }

    public function test_home_opens_the_studio_with_the_presets_and_96_widgets(): void
    {
        $page = $this->actingAs($this->owner)->get(route('home'))->assertOk()->assertSee('Dashboard Settings Studio');
        $boot = $page->viewData('boot');
        $this->assertCount(96, Catalog::all());
        $this->assertCount(96, $boot['catalog']);
        $this->assertSame('Owner dashboard', $boot['dashboard']['name']);
        $this->assertSame(9, Dashboard::whereNull('owner_user_id')->count());
        $this->assertSame(1, Dashboard::where('is_default', true)->count());
        $this->actingAs($this->owner)->get(route('home.classic'))->assertOk();
    }

    public function test_every_widget_computes_without_an_error(): void
    {
        $specs = collect(Catalog::all())->keys()->map(fn ($k) => ['ref' => $k, 'type_key' => $k])->all();
        foreach (['this_month', 'all_time'] as $range) {
            $results = $this->figures($this->owner, $specs, ['date_range' => $range]);
            $this->assertCount(96, $results);
            foreach ($results as $key => $r) {
                $this->assertNotSame('This figure could not be calculated.', $r['unavailable'] ?? null, "$key failed for $range");
            }
        }
        $r = $this->figures($this->owner, [['ref' => 'a', 'type_key' => 'sales_total_bookings'], ['ref' => 'b', 'type_key' => 'fin_total_sales_value'], ['ref' => 'c', 'type_key' => 'sales_total_passengers']]);
        $this->assertSame(1, $r['a']['value']);
        $this->assertEquals(300, $r['b']['value']);
        $this->assertSame(2, $r['c']['value']);
    }

    public function test_money_is_never_sent_to_a_role_without_financial_access(): void
    {
        $r = $this->figures($this->sales, [['ref' => 'money', 'type_key' => 'fin_total_sales_value'], ['ref' => 'profit', 'type_key' => 'fin_net_profit'], ['ref' => 'count', 'type_key' => 'sales_total_bookings']]);
        $this->assertSame(['restricted' => true], $r['money']);
        $this->assertSame(['restricted' => true], $r['profit']);
        $this->assertSame(1, $r['count']['value']);

        // The catalog and the saved dashboard leave those widgets out too.
        $boot = $this->actingAs($this->sales)->get(route('home'))->assertOk()->viewData('boot');
        $this->assertNotContains('fin_total_sales_value', array_column($boot['catalog'], 'key'));
        $this->assertNotContains('fin_total_sales_value', array_column($boot['dashboard']['widgets'], 'type_key'));
    }

    public function test_privacy_mode_masks_amounts(): void
    {
        $r = $this->figures($this->owner, [['ref' => 'm', 'type_key' => 'fin_total_sales_value']], ['mask' => true]);
        $this->assertNull($r['m']['value']);
        $this->assertTrue($r['m']['masked']);
    }

    public function test_the_category_filter_and_currency_reach_the_figures(): void
    {
        $r = $this->figures($this->owner, [['ref' => 'b', 'type_key' => 'sales_total_bookings']], ['category' => 999999]);
        $this->assertSame(0, $r['b']['value'], 'a category with no tours counts nothing');

        Studio::saveRates(['USD' => 0.7], $this->owner);
        $r = $this->figures($this->owner, [['ref' => 'm', 'type_key' => 'fin_total_sales_value']], ['currency' => 'USD']);
        $this->assertEquals(210, $r['m']['value']);
        $this->assertSame('USD', $r['m']['currency']);
    }

    public function test_company_dashboards_are_changed_only_by_managers_and_personal_ones_stay_private(): void
    {
        Studio::ensureDefaults();
        $company = Dashboard::where('is_default', true)->first();
        $this->actingAs($this->sales)->putJson(route('dashboard-studio.update', $company), ['name' => 'Hijacked'])->assertForbidden();
        $this->assertNotSame('Hijacked', $company->fresh()->name);

        $id = $this->actingAs($this->sales)->postJson(route('dashboard-studio.store'), ['name' => 'My sales', 'clone_from' => $company->id, 'company' => true])->assertCreated()->json('id');
        $mine = Dashboard::findOrFail($id);
        $this->assertSame($this->sales->id, $mine->owner_user_id, 'without Manage dashboards a copy is personal');
        $this->assertFalse($mine->widgets()->where('type_key', 'fin_total_sales_value')->exists(), 'a copy never reveals more');

        $other = User::factory()->create();
        $other->assignRole('Sales Manager');
        $this->actingAs($other)->getJson(route('dashboard-studio.data', $mine))->assertNotFound();
        $this->actingAs($other)->deleteJson(route('dashboard-studio.destroy', $mine))->assertNotFound();
    }

    public function test_the_same_widget_can_be_added_twice_with_its_own_settings(): void
    {
        Studio::ensureDefaults();
        $d = Studio::createFromPreset('custom', $this->owner, false, 'Two of a kind');
        $payload = [
            'name' => 'Two of a kind', 'settings' => ['date_range' => 'this_year'],
            'sections' => [['id' => 'new-1', 'title' => 'Trips', 'visible' => true]],
            'widgets' => [
                ['id' => null, 'section_id' => 'new-1', 'type_key' => 'ops_upcoming_trips', 'enabled' => true, 'title' => 'Next week', 'display' => 'table', 'width' => 'w-lg', 'filters' => ['days' => 7]],
                ['id' => null, 'section_id' => 'new-1', 'type_key' => 'ops_upcoming_trips', 'enabled' => true, 'title' => 'Next quarter', 'display' => 'list', 'width' => 'w-full', 'filters' => ['days' => 90], 'click_url' => 'https://evil.example.com/x'],
            ],
        ];
        $saved = $this->actingAs($this->owner)->putJson(route('dashboard-studio.update', $d), $payload)->assertOk()->json('dashboard');
        $this->assertCount(2, $saved['widgets']);
        $this->assertSame(['Next week', 'Next quarter'], array_column($saved['widgets'], 'title'));
        $this->assertSame(7, $saved['widgets'][0]['filters']['days']);
        $this->assertSame(90, $saved['widgets'][1]['filters']['days']);
        $this->assertNull($saved['widgets'][1]['click_url'], 'only links inside this site are kept');
        $this->assertSame('this_year', $saved['settings']['date_range']);
    }

    public function test_deleting_a_dashboard_or_a_widget_never_touches_crm_records(): void
    {
        Studio::ensureDefaults();
        $default = Dashboard::where('is_default', true)->first();
        $this->actingAs($this->owner)->deleteJson(route('dashboard-studio.destroy', $default))->assertStatus(422);

        $sales = Dashboard::where('preset_key', 'sales')->whereNull('owner_user_id')->first();
        $this->actingAs($this->owner)->putJson(route('dashboard-studio.update', $sales), ['name' => $sales->name, 'sections' => Studio::serialize($sales, $this->owner)['sections'], 'widgets' => []])->assertOk();
        $this->assertSame(0, $sales->widgets()->count());
        $this->actingAs($this->owner)->deleteJson(route('dashboard-studio.destroy', $sales))->assertOk();

        $this->assertNull(Dashboard::find($sales->id));
        $this->assertSame(1, Booking::count());
        $this->assertTrue($this->booking->fresh()->exists);
    }

    public function test_reset_returns_a_dashboard_to_its_preset(): void
    {
        Studio::ensureDefaults();
        $d = Dashboard::where('preset_key', 'finance')->first();
        $count = $d->widgets()->count();
        $d->widgets()->limit(2)->get()->each->delete();
        $this->actingAs($this->owner)->postJson(route('dashboard-studio.reset', $d))->assertOk();
        $this->assertSame($count, $d->widgets()->count());
    }
}
