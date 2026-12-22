<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Dashboard;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\DashboardStudio\ChartStudio;
use App\Support\DashboardStudio\Studio;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Customizable dashboard, phase 3: Statistics & Charts studio and quick actions. */
class DashboardChartsActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->owner = User::factory()->create();
        $this->owner->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));

        $role = Role::firstOrCreate(['name' => 'Sales Manager', 'guard_name' => 'web']);
        $role->syncPermissions(Permission::whereIn('name', ['list-bookings', 'create-bookings', 'list-leads', 'list-customers'])->get());
        $this->sales = User::factory()->create();
        $this->sales->assignRole($role);

        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-'.uniqid()]]);
        $d = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now()->addDays(5)->setTime(12, 0), 'price' => 150, 'currency' => 'CAD', 'capacity' => 10, 'reserved_seats' => 0, 'status' => 'available']);
        foreach ([[2, '300.00'], [1, '150.00']] as $i => [$seats, $total]) {
            Booking::create(['tour_id' => $tour->id, 'tour_departure_id' => $d->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'Guest', 'last_name' => (string) $i, 'email' => "g$i@example.com", 'phone' => '416-555-0101', 'participant_count' => $seats, 'seat_count' => $seats, 'currency' => 'CAD', 'total_amount' => $total, 'deposit_amount' => '0.00']);
        }
    }

    private function chart(User $user, array $cfg, string $range = 'this_month'): array
    {
        return $this->actingAs($user)->postJson(route('dashboard-studio.query'), [
            'widgets' => [['ref' => 'c', 'type_key' => 'custom_chart', 'filters' => ['chart' => $cfg]]],
            'global' => ['date_range' => $range],
        ])->assertOk()->json('results.c');
    }

    public function test_every_recommended_chart_computes(): void
    {
        foreach (ChartStudio::TEMPLATES as $key => [$name, $cfg]) {
            foreach (['this_month', 'all_time'] as $range) {
                $r = $this->chart($this->owner, $cfg, $range);
                $this->assertArrayNotHasKey('unavailable', $r, "$key failed for $range");
                $this->assertSame('chart', $r['unit'], $key);
                $this->assertSame(count($r['chart']['labels']), count($r['chart']['series'][0]['data']), $key);
            }
        }
    }

    public function test_a_chart_adds_up_the_real_records(): void
    {
        $r = $this->chart($this->owner, ['source' => 'bookings', 'metrics' => ['count', 'passengers'], 'group' => 'tour', 'type' => 'bar']);
        $this->assertSame(['Niagara Falls'], $r['chart']['labels']);
        $this->assertEquals([2], $r['chart']['series'][0]['data']);
        $this->assertEquals([3], $r['chart']['series'][1]['data']);

        $money = $this->chart($this->owner, ['source' => 'bookings', 'metrics' => ['value'], 'group' => 'total', 'type' => 'bar']);
        $this->assertEquals(450, $money['value']);
    }

    public function test_one_chart_keeps_one_unit_and_at_most_three_measures(): void
    {
        $cfg = ChartStudio::clean(['source' => 'bookings', 'metrics' => ['count', 'value', 'passengers', 'cancelled', 'nope'], 'group' => 'nope', 'type' => 'nope', 'limit' => 999]);
        $this->assertSame(['count', 'passengers', 'cancelled'], $cfg['metrics'], 'money is dropped: one value axis only');
        $this->assertSame('bar', $cfg['type']);
        $this->assertContains($cfg['group'], array_keys(ChartStudio::GROUPS));
        $this->assertLessThanOrEqual(30, $cfg['limit']);
    }

    public function test_money_charts_are_never_sent_to_a_role_without_financial_access(): void
    {
        $this->assertSame(['restricted' => true], $this->chart($this->sales, ['source' => 'bookings', 'metrics' => ['value'], 'group' => 'month', 'type' => 'bar']));
        $this->assertSame(['restricted' => true], $this->chart($this->sales, ['source' => 'finance', 'metrics' => ['profit'], 'group' => 'tour', 'type' => 'hbar']));
        $this->assertSame([2], array_map('intval', $this->chart($this->sales, ['source' => 'bookings', 'metrics' => ['count'], 'group' => 'tour', 'type' => 'bar'])['chart']['series'][0]['data']));

        $boot = $this->actingAs($this->sales)->get(route('home'))->assertOk()->viewData('boot');
        $tpl = collect($boot['chartMeta']['templates'])->keyBy('key');
        $this->assertFalse($tpl['tpl_revenue_expenses']['allowed']);
        $this->assertTrue($tpl['tpl_booking_growth']['allowed']);
    }

    public function test_privacy_mode_masks_chart_amounts(): void
    {
        $r = $this->actingAs($this->owner)->postJson(route('dashboard-studio.query'), [
            'widgets' => [['ref' => 'c', 'type_key' => 'custom_chart', 'filters' => ['chart' => ['source' => 'bookings', 'metrics' => ['value'], 'group' => 'tour', 'type' => 'bar']]]],
            'global' => ['date_range' => 'this_month', 'mask' => true],
        ])->json('results.c');
        $this->assertTrue($r['chart']['masked']);
        $this->assertSame([null], $r['chart']['series'][0]['data']);
    }

    public function test_charts_are_saved_with_the_dashboard(): void
    {
        Studio::ensureDefaults();
        $d = Studio::createFromPreset('custom', $this->owner, false, 'Charts');
        $saved = $this->actingAs($this->owner)->putJson(route('dashboard-studio.update', $d), [
            'name' => 'Charts', 'sections' => [['id' => 'new-1', 'title' => 'Charts', 'visible' => true]],
            'widgets' => [['id' => null, 'section_id' => 'new-1', 'type_key' => 'custom_chart', 'enabled' => true, 'title' => 'Mine', 'display' => 'chart', 'width' => 'w-lg',
                'filters' => ['chart' => ['source' => 'leads', 'metrics' => ['count'], 'group' => 'source', 'type' => 'donut', 'evil' => '<script>']]]],
        ])->assertOk()->json('dashboard');
        $chart = $saved['widgets'][0]['filters']['chart'];
        $this->assertSame('leads', $chart['source']);
        $this->assertSame('donut', $chart['type']);
        $this->assertArrayNotHasKey('evil', $chart);

        // A sales person's copy leaves out money charts.
        $d->widgets()->create(['section_id' => $d->sections()->first()->id, 'type_key' => 'custom_chart', 'enabled' => true, 'display' => 'chart', 'width' => 'w-lg', 'sort_order' => 9,
            'filters' => ['chart' => ['source' => 'finance', 'metrics' => ['profit'], 'group' => 'tour', 'type' => 'hbar']]]);
        $d->update(['owner_user_id' => null]);
        $types = collect(Studio::serialize($d->fresh(), $this->sales)['widgets'])->pluck('filters.chart.source')->all();
        $this->assertSame(['leads'], $types);
    }

    public function test_quick_actions_follow_the_dashboard_and_the_role(): void
    {
        Studio::ensureDefaults();
        $d = Dashboard::where('is_default', true)->first();
        $owner = collect(Studio::serialize($d, $this->owner)['quick_actions'])->keyBy('key');
        $this->assertCount(18, $owner);
        $this->assertTrue($owner['new_booking']['enabled'] && $owner['new_booking']['allowed']);
        $this->assertFalse($owner['financial_report']['enabled']);

        $list = Studio::serialize($d, $this->owner)['quick_actions'];
        $list[0]['label'] = 'Book now';
        $list[0]['colour'] = '#123456';
        $fin = array_search('financial_report', array_column($list, 'key'));
        $list[$fin]['enabled'] = true;
        $list[] = ['key' => 'drop_tables', 'enabled' => true];
        $this->actingAs($this->owner)->putJson(route('dashboard-studio.update', $d), ['name' => $d->name, 'sections' => Studio::serialize($d, $this->owner)['sections'], 'widgets' => Studio::serialize($d, $this->owner)['widgets'], 'quick_actions' => $list])->assertOk();

        $after = collect(Studio::serialize($d->fresh(), $this->owner)['quick_actions'])->keyBy('key');
        $this->assertSame('Book now', $after['new_booking']['label']);
        $this->assertSame('#123456', $after['new_booking']['colour']);
        $this->assertTrue($after['financial_report']['enabled']);
        $this->assertFalse($after->has('drop_tables'));

        // The sales person sees the dashboard's choice, but only actions their role can do.
        $sales = collect(Studio::serialize($d->fresh(), $this->sales)['quick_actions'])->keyBy('key');
        $this->assertTrue($sales['new_booking']['allowed']);
        $this->assertFalse($sales['record_payment']['allowed']);
        $this->assertFalse($sales['financial_report']['allowed']);

        $this->actingAs($this->owner)->postJson(route('dashboard-studio.reset', $d))->assertOk();
        $this->assertSame(0, $d->quickActions()->count());
    }
}
