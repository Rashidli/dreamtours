<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\TourItineraryDay;
use App\Models\TourItineraryItem;
use App\Models\User;
use App\Support\Finance;
use App\Support\GuestTrip;
use App\Support\Messages;
use App\Support\TripDay;
use App\Support\TripTime;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regression: trip times are stored as the Toronto wall-clock time staff typed. Nothing may shift them by the
 * UTC offset (a 7:30 AM trip once showed as 2:30 AM, and an early trip's plan landed on the day before).
 */
class TripTimeTest extends TestCase
{
    use RefreshDatabase;

    private Tour $tour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-01 12:00', 'America/Toronto'));
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
    }

    private function trip(string $at): TourDeparture
    {
        return TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => $at, 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
    }

    private function booking(TourDeparture $trip): Booking
    {
        return Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'L', 'email' => 'ana@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '100.00', 'deposit_amount' => '0.00']);
    }

    public function test_a_7_30_trip_shows_as_7_30_everywhere(): void
    {
        $trip = $this->trip('2026-12-12 07:30:00');
        $booking = $this->booking($trip);

        $vars = Messages::variables($booking);
        $this->assertSame(['Saturday, December 12, 2026', '7:30 AM'], [$vars['Tour Date'], $vars['Departure Time']]);
        $this->get(GuestTrip::url($booking))->assertOk()->assertSee('leaves 7:30 AM')->assertDontSee('2:30 AM');
        $this->assertSame('2026-12-12 12:30:00', TripTime::instant($trip->departs_at)->format('Y-m-d H:i:s'), 'the real moment is 12:30 UTC');

        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->actingAs($admin)->get(route('trip-plan.show', $trip))->assertOk()->assertSee('Sat, Dec 12, 2026 · 7:30 AM');
    }

    public function test_an_early_morning_trip_keeps_its_own_date(): void
    {
        $trip = $this->trip('2026-12-12 01:00:00');
        $day = TourItineraryDay::create(['tour_id' => $this->tour->id, 'day_number' => 1, 'sort_order' => 1]);
        TourItineraryItem::create(['tour_itinerary_day_id' => $day->id, 'arrival_time' => '09:00:00', 'duration_minutes' => 60, 'sort_order' => 1, 'en' => ['location_name' => 'Falls']]);
        $admin = User::factory()->create();
        TripDay::prepare($trip, $admin);
        $this->assertSame('2026-12-12 09:00', $trip->stops()->first()->arrive_at->timezone('America/Toronto')->format('Y-m-d H:i'));

        // A trip at 11 PM on Dec 31 belongs to December's figures.
        $late = $this->trip('2026-12-31 23:00:00');
        $this->assertTrue(Finance::departuresBetween('2026-12-01', '2026-12-31')->contains('id', $late->id));
        $this->assertFalse(Finance::departuresBetween('2027-01-01', '2027-01-31')->contains('id', $late->id));
    }

    public function test_balance_reminders_pick_the_trip_date_not_a_shifted_one(): void
    {
        $trip = $this->trip('2026-12-08 01:00:00'); // 7 days after Dec 1, very early
        $booking = $this->booking($trip);
        \App\Support\BookingMoney::sync($booking->fresh());
        $rule = \App\Models\MessageRule::where('key', 'payment_reminder')->first();
        $rule->update(['is_active' => true, 'days_before' => [7], 'on_due_date' => false]);
        $this->assertSame([$booking->id], Messages::dueForRule($rule->fresh())->pluck('booking.id')->all());
    }

    public function test_a_trip_later_today_is_still_open_in_php_and_in_sql(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 07:00', 'America/Toronto')); // 12:00 UTC
        $later = $this->trip('2026-12-12 10:00:00');  // 10 AM Toronto — still 3 hours away
        $gone = $this->trip('2026-12-12 06:00:00');   // 6 AM Toronto — has left
        $this->assertTrue($later->fresh()->departs_at->isFuture());
        $this->assertTrue($gone->fresh()->departs_at->isPast());
        $this->assertTrue($later->fresh()->departs_at->isToday());
        $this->assertSame([$later->id], TourDeparture::upcoming()->pluck('id')->all());
        $this->assertSame('10:00 AM', $later->fresh()->departs_at->format('g:i A'), 'shown exactly as typed');
        $this->assertSame('2026-12-12 10:00:00', \Illuminate\Support\Facades\DB::table('tour_departures')->where('id', $later->id)->value('departs_at'), 'stored exactly as typed');
    }
}
