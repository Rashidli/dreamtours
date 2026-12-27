<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Destination;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\ExchangeRates;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CBAR exchange rates, the guide's extra widget filters and the Calendar display (Dec 2026). */
class DashboardRatesFiltersCalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        Cache::flush();
        $this->owner = User::factory()->create();
        $this->owner->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->travelTo(now('America/Toronto')->setTime(10, 0)->utc());
    }

    private function cbarXml(): string
    {
        $v = fn ($code, $value) => '<Valute Code="'.$code.'"><Nominal>1</Nominal><Name>x</Name><Value>'.$value.'</Value></Valute>';

        return '<?xml version="1.0" encoding="UTF-8"?><ValCurs Date="22.12.2026"><ValType Type="Xarici valyutalar">'
            .$v('USD', '1.7').$v('EUR', '1.8165').$v('GBP', '2.1692').$v('CAD', '1.1836').'</ValType></ValCurs>';
    }

    private function figures(array $widgets, array $global = []): array
    {
        return $this->actingAs($this->owner)->postJson(route('dashboard-studio.query'), ['widgets' => $widgets, 'global' => $global + ['date_range' => 'all_time']])->assertOk()->json('results');
    }

    private function booking(Tour $tour, string $total, array $extra = [], int $inDays = 20): Booking
    {
        $d = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now('America/Toronto')->addDays($inDays)->format('Y-m-d').' 09:00:00', 'price' => $total, 'currency' => 'CAD', 'capacity' => 20, 'reserved_seats' => 1, 'status' => 'available']);

        return Booking::create($extra + ['tour_id' => $tour->id, 'tour_departure_id' => $d->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'Test', 'email' => uniqid().'@example.com', 'phone' => '416-555-0101', 'participant_count' => 1, 'seat_count' => 1, 'currency' => 'CAD', 'total_amount' => $total, 'deposit_amount' => '0.00']);
    }

    private function tour(string $name, ?int $destination = null): Tour
    {
        return Tour::create(['destination_id' => $destination, 'duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name).'-'.uniqid()]]);
    }

    public function test_cbar_rates_are_crossed_through_azn_and_stored_by_date(): void
    {
        Http::fake(['www.cbar.az/*' => Http::response($this->cbarXml())]);

        $this->assertSame('cbar', ExchangeRates::fetch('2026-12-22'));
        $rates = ExchangeRates::latest(false);

        $this->assertEqualsWithDelta(1.1836 / 1.7, $rates['USD']['rate'], 0.000001, '1 CAD in USD = CAD/AZN ÷ USD/AZN');
        $this->assertEqualsWithDelta(1.1836 / 2.1692, $rates['GBP']['rate'], 0.000001);
        $this->assertSame('2026-12-22', $rates['EUR']['date']);
        $this->assertSame('cbar', $rates['EUR']['source']);
    }

    public function test_valyuta_is_the_fallback_and_only_its_cbar_figures_are_used(): void
    {
        Http::fake([
            'www.cbar.az/*' => Http::response('down', 503),
            'www.valyuta.com/api/calculator/CAD/AZN/*' => Http::response(['body' => [['from' => 'CAD', 'to' => 'AZN', 'result' => 1.1836, 'date' => '2026-12-22', 'source' => 'cbar']], 'code' => 200]),
            'www.valyuta.com/api/calculator/USD/AZN/*' => Http::response(['body' => [['from' => 'USD', 'to' => 'AZN', 'result' => 1.7, 'date' => '2026-12-22', 'source' => 'cbar']], 'code' => 200]),
            'www.valyuta.com/api/calculator/EUR/AZN/*' => Http::response(['body' => [['from' => 'EUR', 'to' => 'AZN', 'result' => 1.8165, 'date' => '2026-12-22', 'source' => 'cbar']], 'code' => 200]),
            'www.valyuta.com/api/calculator/GBP/AZN/*' => Http::response(['body' => [['from' => 'GBP', 'to' => 'AZN', 'result' => 2.1692, 'date' => '2026-12-22', 'source' => 'afor']], 'code' => 200]),
        ]);

        $this->assertNull(ExchangeRates::fetch('2026-12-22'), 'a non-CBAR figure is not accepted, so nothing half-complete is stored');
        $this->assertSame(0, DB::table('exchange_rates')->count());
    }

    public function test_a_typed_rate_wins_for_the_day_and_old_rates_are_flagged(): void
    {
        DB::table('exchange_rates')->insert(['rate_date' => now('Asia/Baku')->subDays(5)->toDateString(), 'currency' => 'USD', 'per_cad' => 0.7, 'source' => 'cbar', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(ExchangeRates::latest(false)['USD']['stale']);

        ExchangeRates::saveManual(['USD' => 0.71], $this->owner->id);
        $usd = ExchangeRates::latest(false)['USD'];
        $this->assertSame(0.71, $usd['rate']);
        $this->assertSame('manual', $usd['source']);
        $this->assertSame($this->owner->name, $usd['by']);
        $this->assertFalse($usd['stale']);
    }

    public function test_figures_show_in_the_dashboard_currency_or_a_widgets_own(): void
    {
        DB::table('exchange_rates')->insert([
            ['rate_date' => now('Asia/Baku')->toDateString(), 'currency' => 'USD', 'per_cad' => 0.5, 'source' => 'cbar', 'created_at' => now(), 'updated_at' => now()],
            ['rate_date' => now('Asia/Baku')->toDateString(), 'currency' => 'EUR', 'per_cad' => 0.25, 'source' => 'cbar', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->booking($this->tour('Niagara'), '400.00');

        $r = $this->figures([
            ['ref' => 'dash', 'type_key' => 'fin_total_sales_value'],
            ['ref' => 'own', 'type_key' => 'fin_total_sales_value', 'filters' => ['currency' => 'EUR']],
        ], ['currency' => 'USD']);

        $this->assertSame('USD', $r['dash']['currency']);
        $this->assertEquals(200, $r['dash']['value']);
        $this->assertSame('EUR', $r['own']['currency']);
        $this->assertEquals(100, $r['own']['value']);
    }

    public function test_widget_filters_for_tour_destination_and_payment_status(): void
    {
        $ontario = Destination::create(['type' => 'city', 'is_active' => true, 'en' => ['name' => 'Ontario', 'slug' => 'ontario']]);
        $niagara = $this->tour('Niagara', $ontario->id);
        $quebec = $this->tour('Quebec');
        $paid = $this->booking($niagara, '100.00');
        $this->booking($niagara, '100.00');
        $this->booking($quebec, '100.00');
        \App\Support\BookingMoney::record($paid, ['amount' => '100.00', 'method' => 'etransfer', 'paid_on' => now('America/Toronto')->toDateString()], $this->owner, true);
        $this->assertSame('paid', $paid->fresh()->payment_status);

        $r = $this->figures([
            ['ref' => 'all', 'type_key' => 'sales_new_bookings'],
            ['ref' => 'tour', 'type_key' => 'sales_new_bookings', 'filters' => ['tours' => [$quebec->id]]],
            ['ref' => 'dest', 'type_key' => 'sales_new_bookings', 'filters' => ['destinations' => [$ontario->id]]],
            ['ref' => 'unpaid', 'type_key' => 'sales_new_bookings', 'filters' => ['payment_status' => ['unpaid', 'nonsense']]],
            ['ref' => 'both', 'type_key' => 'sales_new_bookings', 'filters' => ['destinations' => [$ontario->id], 'payment_status' => ['unpaid']]],
        ]);

        $this->assertSame(3, $r['all']['value']);
        $this->assertSame(1, $r['tour']['value']);
        $this->assertSame(2, $r['dest']['value']);
        $this->assertSame(2, $r['unpaid']['value']);
        $this->assertSame(1, $r['both']['value']);
    }

    public function test_upcoming_departures_and_money_due_come_with_calendar_entries(): void
    {
        $tour = $this->tour('Niagara');
        $b = $this->booking($tour, '300.00', ['balance_due_date' => now('America/Toronto')->addDays(5)->toDateString()], 10);

        $r = $this->figures([
            ['ref' => 'trips', 'type_key' => 'ops_upcoming_trips', 'display' => 'calendar'],
            ['ref' => 'due', 'type_key' => 'fin_expected_payments', 'display' => 'calendar'],
        ]);

        $this->assertSame(now('America/Toronto')->addDays(10)->toDateString(), $r['trips']['events'][0]['date']);
        $this->assertStringContainsString('/passengers', $r['trips']['events'][0]['url']);
        $this->assertNotEmpty($r['due']['events'], 'the balance date is on the calendar');
        $this->assertStringContainsString('due_from=', $r['due']['events'][0]['url']);

        $this->actingAs($this->owner)->get(route('home'))->assertOk()->assertSee('More filters')->assertSee('calendarHtml', false);
    }

    public function test_a_figure_can_be_shown_as_a_line_that_adds_up_to_it(): void
    {
        $tour = $this->tour('Niagara');
        foreach ([0, 0, 2, 5] as $daysAgo) {
            $this->booking($tour, '100.00')->forceFill(['created_at' => now()->subDays($daysAgo)])->saveQuietly();
        }
        $w = fn (string $key, array $extra = []) => $extra + ['ref' => $key, 'type_key' => $key, 'display' => 'line_chart'];
        $r = $this->figures([$w('sales_total_bookings'), $w('fin_total_sales_value')], ['date_range' => 'last_7_days']);
        foreach (['sales_total_bookings' => 4, 'fin_total_sales_value' => 400] as $key => $total) {
            $line = $r[$key]['chart'];
            $this->assertEquals([$total, $total], [$r[$key]['value'], array_sum($line['series'][0]['data'])], $key);
            $this->assertCount(7, $line['labels']);
        }
        $this->assertEquals([0, 1, 0, 0, 1, 0, 2], $r['sales_total_bookings']['chart']['series'][0]['data']);
        // Hidden amounts stay hidden, all time stays readable, and a figure without a period has no line.
        $masked = $this->figures([$w('fin_total_sales_value')], ['date_range' => 'last_7_days', 'mask' => true])['fin_total_sales_value']['chart'];
        $this->assertSame([null], array_values(array_unique($masked['series'][0]['data'], SORT_REGULAR)));
        $all = $this->figures([$w('sales_total_bookings')])['sales_total_bookings']['chart'];
        $this->assertCount(24, $all['labels']);
        $this->assertArrayNotHasKey('chart', $this->figures([$w('sales_pending_bookings')])['sales_pending_bookings']);
        $this->assertContains('line_chart', \App\Support\DashboardStudio\Catalog::get('sales_total_bookings')['displays']);
    }
}
