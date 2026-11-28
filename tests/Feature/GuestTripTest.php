<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\DepartureStaff;
use App\Models\DepartureStop;
use App\Models\DepartureVehicle;
use App\Models\Message;
use App\Models\PickupPoint;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\GuestTrip;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The guest trip page; CRM Journey D end to end (a leader moves the return time 4:30 → 5:00). */
class GuestTripTest extends TestCase
{
    use RefreshDatabase;

    private User $leader;
    private TourDeparture $trip;
    private Booking $booking;
    private DepartureStop $stop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-12 09:00', 'America/Toronto')->utc());
        $this->leader = User::factory()->create(['name' => 'Leo Leader', 'phone' => '416-555-0199']);
        $this->leader->assignRole('Tour Leader');
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => '2026-12-12 07:30:00', 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        DepartureStaff::create(['tour_departure_id' => $this->trip->id, 'user_id' => $this->leader->id, 'role' => 'leader']);
        $stopPoint = PickupPoint::create(['address' => '65 Front St W', 'is_active' => true, 'map_url' => 'https://maps.example/union', 'en' => ['name' => 'Union Station']]);
        $this->booking = Booking::create(['tour_id' => $tour->id, 'tour_departure_id' => $this->trip->id, 'pickup_point_id' => $stopPoint->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '150.00', 'deposit_amount' => '0.00']);
        BookingPassenger::create(['booking_id' => $this->booking->id, 'first_name' => 'Ana', 'last_name' => 'Lopez', 'category' => 'adult', 'pickup_point_id' => $stopPoint->id, 'seat_number' => '12']);
        $this->stop = DepartureStop::create(['tour_departure_id' => $this->trip->id, 'name' => 'Niagara Falls', 'meeting_place' => 'Table Rock, bay 3', 'instructions' => 'Bring your boat ticket.', 'leader_notes' => 'SECRET staff note', 'arrive_at' => Carbon::parse('2026-12-12 11:00', 'America/Toronto')->utc(), 'return_at' => Carbon::parse('2026-12-12 16:30', 'America/Toronto')->utc()]);
    }

    public function test_journey_d_the_guest_page_follows_the_leaders_time_change(): void
    {
        $url = GuestTrip::url($this->booking);
        $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('Niagara Falls')->assertSee('Bus leaves 4:30 PM')->assertSee('Table Rock, bay 3')->assertSee('Bring your boat ticket.')
            ->assertSee('Union Station')->assertSee('Leo Leader')->assertDontSee('SECRET staff note');

        $this->actingAs($this->leader)->post(route('trip-plan.stops.time', [$this->trip, $this->stop]), ['field' => 'return_at', 'time' => '2026-12-12T17:00', 'reason' => 'Boat delayed', 'notify' => 1])->assertRedirect();
        auth()->logout();

        $this->get($url)->assertOk()->assertSee('Bus leaves 5:00 PM')->assertDontSee('Bus leaves 4:30 PM')->assertSee('Updated 9:00 AM: bus leaves was 4:30 PM');
        $message = Message::where('source', 'like', 'stop_change:%')->sole();
        $this->assertStringContainsString('is now 5:00 PM (was 4:30 PM)', $message->body);
        $this->assertStringContainsString('/trip/'.$this->booking->id.'?', $message->body);
    }

    public function test_seats_show_only_once_the_seating_is_published(): void
    {
        $this->get(GuestTrip::url($this->booking))->assertOk()->assertSee('Seat numbers appear here once we publish');
        $bus = DepartureVehicle::create(['tour_departure_id' => $this->trip->id, 'label' => 'Bus 1', 'layout' => ['rows' => 1, 'cols' => 1, 'cells' => [[['t' => 'seat', 'l' => '12']]]]]);
        $bus->forceFill(['published_at' => now()])->save();
        $this->booking->passengers()->update(['departure_vehicle_id' => $bus->id]);
        $this->get(GuestTrip::url($this->booking))->assertOk()->assertDontSee('Seat numbers appear here once we publish')->assertSee('12');
    }

    public function test_the_link_cannot_be_forged_is_replaced_by_a_new_one_and_closes_after_the_trip(): void
    {
        $url = GuestTrip::url($this->booking);
        $this->get(str_replace('/trip/'.$this->booking->id, '/trip/'.($this->booking->id + 1), $url))->assertForbidden(); // same answer whether that booking exists or not
        $this->get(str_replace('v=1', 'v=2', $url))->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->actingAs($this->leader)->post(route('bookings.trip-link', $this->booking))->assertForbidden();
        $this->actingAs($admin)->post(route('bookings.trip-link', $this->booking))->assertRedirect();
        auth()->logout();
        $this->get($url)->assertStatus(410)->assertSee('This link has been replaced.');
        $this->get(GuestTrip::url($this->booking->fresh()))->assertOk();

        $this->travel(15)->days();
        $this->get(GuestTrip::url($this->booking->fresh()))->assertStatus(410)->assertSee('This trip has ended');
    }

    public function test_staff_see_the_link_on_the_booking(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->actingAs($admin)->get(route('bookings.show', $this->booking))->assertOk()->assertSee('Guest trip page')->assertSee('/trip/'.$this->booking->id.'?', false);
    }
}
