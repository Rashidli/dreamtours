<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Tour;
use App\Models\TourCategory;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Dashboard checked against the owner's guide (browser QA, Dec 2026): links keep filters, received vs outstanding pie. */
class DashboardQaRound3Test extends TestCase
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

    private function booking(Tour $tour, string $total, string $last): Booking
    {
        $d = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now('America/Toronto')->addDays(20)->format('Y-m-d').' 09:00:00', 'price' => $total, 'currency' => 'CAD', 'capacity' => 20, 'reserved_seats' => 0, 'status' => 'available']);

        return Booking::create(['tour_id' => $tour->id, 'tour_departure_id' => $d->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => $last, 'email' => uniqid().'@example.com', 'phone' => '416-555-0101', 'participant_count' => 1, 'seat_count' => 1, 'currency' => 'CAD', 'total_amount' => $total, 'deposit_amount' => '0.00']);
    }

    private function figures(array $widgets, array $global = []): array
    {
        return $this->actingAs($this->owner)->postJson(route('dashboard-studio.query'), ['widgets' => $widgets, 'global' => $global + ['date_range' => 'all_time']])->assertOk()->json('results');
    }

    public function test_a_category_filtered_card_opens_the_same_rows(): void
    {
        $oneDay = TourCategory::create(['type' => 'tour', 'is_active' => true, 'sort_order' => 1, 'en' => ['name' => 'One-Day Tour', 'slug' => 'one-day']]);
        $niagara = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-'.uniqid()]]);
        $ottawa = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Ottawa', 'slug' => 'ottawa-'.uniqid()]]);
        $niagara->categories()->attach($oneDay->id);
        $in = $this->booking($niagara, '300.00', 'Inside');
        $out = $this->booking($ottawa, '300.00', 'Outside');
        BookingMoney::record($in, ['amount' => '100.00', 'method' => 'etransfer', 'paid_on' => now('America/Toronto')->toDateString()], $this->owner, true);
        BookingMoney::record($out, ['amount' => '100.00', 'method' => 'etransfer', 'paid_on' => now('America/Toronto')->toDateString()], $this->owner, true);

        $r = $this->figures([
            ['ref' => 'b', 'type_key' => 'sales_new_bookings', 'filters' => ['categories' => [$oneDay->id]]],
            ['ref' => 'p', 'type_key' => 'fin_payments_received', 'filters' => ['categories' => [$oneDay->id]]],
            ['ref' => 'all', 'type_key' => 'sales_new_bookings'],
        ]);

        $this->assertSame(1, $r['b']['value']);
        $this->assertStringContainsString('category', urldecode($r['b']['url']));
        $this->assertStringNotContainsString('category', urldecode($r['all']['url']), 'no filter, no extra parameter');

        $list = $this->actingAs($this->owner)->get($r['b']['url'])->assertOk();
        $list->assertSee($in->reference)->assertDontSee($out->reference)->assertSee('Category: One-Day Tour');

        $ledger = $this->get($r['p']['url'])->assertOk();
        $ledger->assertSee($in->reference)->assertDontSee($out->reference);
    }

    public function test_received_vs_outstanding_shows_both_slices(): void
    {
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-'.uniqid()]]);
        $b = $this->booking($tour, '400.00', 'Pie');
        BookingMoney::record($b, ['amount' => '150.00', 'method' => 'etransfer', 'paid_on' => now('America/Toronto')->toDateString()], $this->owner, true);

        $r = $this->figures([['ref' => 'c', 'type_key' => 'custom_chart', 'filters' => ['chart' => ['source' => 'finance', 'metrics' => ['collected', 'outstanding'], 'group' => 'total', 'type' => 'donut']]]]);

        $chart = $r['c']['chart'];
        $this->assertSame(['Received', 'Outstanding'], $chart['labels']);
        $this->assertCount(1, $chart['series']);
        $this->assertEqualsWithDelta(150.0, $chart['series'][0]['data'][0], 0.001);
        $this->assertEqualsWithDelta(250.0, $chart['series'][0]['data'][1], 0.001);
    }
}
