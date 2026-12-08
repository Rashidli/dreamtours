<?php

namespace Tests\Feature;

use App\Models\DepartureStaff;
use App\Models\DepartureStop;
use App\Models\DepartureVehicle;
use App\Models\Message;
use App\Models\SeatHold;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Models\VehicleLayout;
use App\Support\SeatHolds;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Sprint 1–2 operations: seat holds (24), a second bus on sale (36), day-plan changes told to the team (34). */
class SprintOperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private TourDeparture $trip;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jenn', 'email' => 'jenn@example.com']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now('America/Toronto')->addDays(20)->format('Y-m-d 08:00:00'), 'price' => 100, 'currency' => 'CAD', 'capacity' => 10, 'reserved_seats' => 0, 'status' => 'available']);
    }

    public function test_held_seats_are_taken_until_the_deadline_and_the_person_can_send_a_payment_screenshot(): void
    {
        $this->actingAs($this->admin)->post(route('seat-holds.store'), ['tour_departure_id' => $this->trip->id, 'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'seats' => 4, 'expires_at' => now('America/Toronto')->addDay()->format('Y-m-d\TH:i'), 'notify' => 1])
            ->assertRedirect(route('seat-holds.index'));
        $hold = SeatHold::sole();
        $this->assertSame(6, $this->trip->fresh()->available_seats);
        $mail = Message::where('source', 'seat_hold')->sole();
        $this->assertSame('ana@example.com', $mail->recipient);
        $this->assertStringContainsString('Held until', $mail->body);

        $this->post(route('seat-holds.store'), ['tour_departure_id' => $this->trip->id, 'name' => 'Too many', 'seats' => 7, 'expires_at' => now('America/Toronto')->addDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('seats');
        $this->get(route('seat-holds.index'))->assertOk()->assertSee('Ana Lopez');

        // The private page takes a screenshot; with one waiting, the deadline does not release the seats.
        auth()->logout();
        $url = SeatHolds::url($hold);
        $this->get($url)->assertOk()->assertSee('4 seats');
        $this->get(route('front.hold', $hold->reference))->assertForbidden();
        $this->post($url, ['proof' => UploadedFile::fake()->image('paid.png')])->assertRedirect();
        $this->assertNotNull($hold->fresh()->proof_at);
        $this->travel(2)->days();
        $this->assertSame(0, SeatHolds::expireDue());

        // Without a screenshot it expires and the seats return.
        $other = SeatHolds::create($this->trip, ['name' => 'Leo', 'seats' => 2, 'expires_at' => now()->addHour()], $this->admin);
        $this->assertSame(4, $this->trip->fresh()->available_seats);
        $this->travel(2)->hours();
        $this->assertSame(1, SeatHolds::expireDue());
        $this->assertSame(['expired', 6], [$other->fresh()->status, $this->trip->fresh()->available_seats]);

        $this->actingAs($this->admin)->post(route('seat-holds.release', $hold))->assertRedirect();
        $this->assertSame(10, $this->trip->fresh()->available_seats);
    }

    public function test_booking_a_full_date_hold_moves_the_held_seats_into_the_booking(): void
    {
        $stop = \App\Models\PickupPoint::create(['address' => '65 Front St W', 'is_active' => true, 'en' => ['name' => 'Union Station']]);
        $this->trip->pickupPoints()->sync([$stop->id => ['sort_order' => 1]]);
        $hold = SeatHolds::create($this->trip, ['name' => 'Ana Lopez', 'seats' => 10, 'expires_at' => now()->addDay()], $this->admin, false);
        $this->assertSame(0, $this->trip->fresh()->available_seats);
        $this->actingAs($this->admin)->get(route('bookings.create', ['hold' => $hold->id]))->assertOk()->assertSee('Booking the seat hold');
        $this->post(route('bookings.store'), [
            'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com', 'phone' => '416-555-0101', 'tour_departure_id' => $this->trip->id, 'status' => 'payment_pending', 'seat_hold_id' => $hold->id,
            'passengers' => [['first_name' => 'Ana', 'last_name' => 'Lopez', 'fare' => 'adult', 'pickup_point_id' => $stop->id], ['first_name' => 'Leo', 'last_name' => 'Lopez', 'fare' => 'adult', 'pickup_point_id' => $stop->id]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $hold->refresh();
        $this->assertSame(['booked', \App\Models\Booking::sole()->id], [$hold->status, $hold->booking_id]);
        $this->assertSame(8, $this->trip->fresh()->available_seats, 'the unused held seats are free again');
    }

    public function test_a_second_bus_opened_for_sale_adds_seats_and_the_site_shows_each_bus(): void
    {
        $cells = [[['t' => 'seat', 'l' => '1A'], ['t' => 'seat', 'l' => '1B'], ['t' => 'aisle'], ['t' => 'seat', 'l' => '1C'], ['t' => 'seat', 'l' => '1D']]];
        $layout = VehicleLayout::create(['name' => 'Coach 4', 'layout' => ['cells' => $cells], 'seat_count' => 4]);
        $this->actingAs($this->admin)->post(route('departure-vehicles.store', $this->trip), ['vehicle_layout_id' => $layout->id]);
        $this->trip->update(['capacity' => 4]);
        $this->post(route('departure-vehicles.store', $this->trip), ['vehicle_layout_id' => $layout->id, 'open_for_sale' => 1]);
        $trip = $this->trip->fresh();
        $this->assertSame(8, $trip->capacity);
        $this->assertSame([['label' => 'Bus 1', 'seats' => 4, 'left' => 4], ['label' => 'Bus 2', 'seats' => 4, 'left' => 4]], $trip->busAvailability());
        SeatHolds::create($trip, ['name' => 'Group', 'seats' => 5, 'expires_at' => now()->addDay()], $this->admin, false);
        $this->assertSame([0, 3], array_column($trip->fresh()->busAvailability(), 'left'));
        $this->get(route('front.tours.show', 'niagara-falls'))->assertOk()->assertSee('Bus 1: full · Bus 2: 3 seats left');
    }

    public function test_a_day_plan_change_is_told_to_the_tour_leader_and_super_admins(): void
    {
        $leader = User::factory()->create(['name' => 'Lia Leader', 'email' => 'lia@example.com']);
        $boss = User::factory()->create(['name' => 'Boss', 'email' => 'boss@example.com']);
        $boss->assignRole('superadmin');
        DepartureStaff::create(['tour_departure_id' => $this->trip->id, 'user_id' => $leader->id, 'role' => 'leader']);
        $stop = DepartureStop::create(['tour_departure_id' => $this->trip->id, 'day_number' => 1, 'sort_order' => 1, 'name' => 'Table Rock', 'arrive_at' => now()->addDays(20)]);

        $this->actingAs($this->admin)->post(route('trip-plan.stops.time', [$this->trip, $stop]), ['field' => 'arrive_at', 'time' => now('America/Toronto')->addDays(20)->format('Y-m-d').'T11:30', 'reason' => 'Traffic'])->assertRedirect();
        $sent = Message::where('source', 'trip_plan_team')->pluck('recipient')->sort()->values()->all();
        $this->assertSame(['boss@example.com', 'lia@example.com'], $sent, 'leader and the other super admin; not the person who changed it');
        $this->assertStringContainsString('Traffic', Message::where('recipient', 'lia@example.com')->sole()->body);
        $this->assertDatabaseHas('staff_alerts', ['type' => 'trip_plan_changed']);

        $this->post(route('trip-plan.stops.cancel', [$this->trip, $stop]), ['reason' => 'Closed'])->assertRedirect();
        $this->assertSame(4, Message::where('source', 'trip_plan_team')->count());
    }
}
