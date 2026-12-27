<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\DepartureStaff;
use App\Models\DepartureStop;
use App\Models\Message;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\TourItineraryDay;
use App\Models\TourItineraryItem;
use App\Models\User;
use App\Support\TripDay;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §13 tour-day plan and timed alerts; AT-11: a time change updates the plan and stops the obsolete reminder. */
class TripDayTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $leader;
    private Tour $tour;
    private TourDeparture $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jenn Manager']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->leader = User::factory()->create(['name' => 'Leo Leader', 'phone' => '416-555-0199']);
        $this->leader->assignRole('Tour Leader');
        $this->travelTo(Carbon::parse('2026-12-12 06:00', 'America/Toronto')->utc());
        $this->tour = Tour::create(['duration_days' => 2, 'duration_nights' => 1, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-'.uniqid()]]);
        $this->trip = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => '2026-12-12 07:30:00', 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        DepartureStaff::create(['tour_departure_id' => $this->trip->id, 'user_id' => $this->leader->id, 'role' => 'leader']);
    }

    private function booking(string $first, array $extra = []): Booking
    {
        $b = Booking::create(array_merge(['tour_id' => $this->tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => $first, 'last_name' => 'Lopez', 'email' => strtolower($first).'@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '150.00', 'deposit_amount' => '0.00'], $extra));
        BookingPassenger::create(['booking_id' => $b->id, 'first_name' => $first, 'last_name' => 'Lopez', 'category' => 'adult']);

        return $b;
    }

    private function stop(string $name, string $arrive, string $return): DepartureStop
    {
        return DepartureStop::create(['tour_departure_id' => $this->trip->id, 'name' => $name, 'meeting_place' => 'Bus bay 3', 'arrive_at' => Carbon::parse($arrive, 'America/Toronto')->utc(), 'return_at' => Carbon::parse($return, 'America/Toronto')->utc()]);
    }

    public function test_the_plan_is_made_from_the_tour_itinerary_with_real_dates(): void
    {
        $d1 = TourItineraryDay::create(['tour_id' => $this->tour->id, 'day_number' => 1, 'sort_order' => 1]);
        TourItineraryItem::create(['tour_itinerary_day_id' => $d1->id, 'arrival_time' => '10:00:00', 'duration_minutes' => 90, 'sort_order' => 1, 'en' => ['location_name' => 'Niagara Falls']]);
        $d2 = TourItineraryDay::create(['tour_id' => $this->tour->id, 'day_number' => 2, 'sort_order' => 2]);
        TourItineraryItem::create(['tour_itinerary_day_id' => $d2->id, 'arrival_time' => '09:00:00', 'departure_time' => '11:15:00', 'sort_order' => 1, 'en' => ['location_name' => 'Niagara-on-the-Lake']]);

        $this->actingAs($this->leader)->post(route('trip-plan.prepare', $this->trip))->assertRedirect();
        $stops = $this->trip->stops()->get();
        $this->assertSame(['Niagara Falls', 'Niagara-on-the-Lake'], $stops->pluck('name')->all());
        $this->assertSame('2026-12-12 10:00', $stops[0]->arrive_at->timezone('America/Toronto')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-12 11:30', $stops[0]->return_at->timezone('America/Toronto')->format('Y-m-d H:i'));
        $this->assertSame('2026-12-13 11:15', $stops[1]->return_at->timezone('America/Toronto')->format('Y-m-d H:i'));
        $this->assertSame(0, TripDay::prepare($this->trip, $this->admin), 'never built twice');
    }

    public function test_the_leader_changes_a_time_and_guests_are_told_with_old_and_new_time(): void
    {
        $this->booking('Ana');
        $this->booking('Carl', ['status' => 'cancelled']);
        $this->booking('Paula')->forceFill(['messages_paused_at' => now()])->save();
        $stop = $this->stop('Niagara Falls', '2026-12-12 10:00', '2026-12-12 15:00');

        $this->actingAs($this->leader)->post(route('trip-plan.stops.time', [$this->trip, $stop]), ['field' => 'return_at', 'time' => '2026-12-12T15:30', 'reason' => 'Boat cruise delayed', 'notify' => 1])
            ->assertRedirect()->assertSessionHas('message', 'Niagara Falls: back on the bus now 3:30 PM. 1 guest is being told.');

        $this->assertSame('2026-12-12 15:30', $stop->fresh()->return_at->timezone('America/Toronto')->format('Y-m-d H:i'));
        $change = $stop->changes()->sole();
        $this->assertSame([$this->leader->id, 'Boat cruise delayed', 1], [$change->changed_by, $change->reason, $change->recipients]);
        $m = Message::where('source', '!=', 'trip_plan_team')->sole(); // the leader / super admins get their own note (sprint note 33)
        $this->assertSame(['ana@example.com', 'stop_change:'.$change->id], [$m->recipient, $m->source]);
        $this->assertStringContainsString('Niagara Falls: the bus leaves is now 3:30 PM (was 3:00 PM)', $m->body);
        $this->assertStringContainsString('Meeting place: Bus bay 3', $m->body);

        $this->actingAs($this->admin)->get(route('trip-plan.show', $this->trip))->assertOk()->assertSee('3:00 PM')->assertSee('Boat cruise delayed')->assertSee('1 guest told');
    }

    public function test_an_obsolete_reminder_is_cancelled_and_the_new_one_follows_the_new_time(): void
    {
        Queue::fake();
        $this->trip->forceFill(['trip_alerts_on' => true])->save();
        $this->booking('Ana');
        $stop = $this->stop('Niagara Falls', '2026-12-12 10:00', '2026-12-12 11:30');

        $this->travelTo(Carbon::parse('2026-12-12 11:00', 'America/Toronto')->utc()); // 30 min before the bus leaves
        $this->assertSame(1, TripDay::sendDue());
        $this->assertSame(0, TripDay::sendDue(), 'running again sends nothing twice');
        $old = Message::sole();
        $this->assertSame('queued', $old->status);

        TripDay::changeTime($stop, 'return_at', Carbon::parse('2026-12-12 12:00', 'America/Toronto')->utc(), $this->leader, 'Lunch ran late', notify: false);
        $this->assertSame('cancelled', $old->fresh()->status, 'the reminder about 11:30 must not go out');

        $this->travelTo(Carbon::parse('2026-12-12 11:15', 'America/Toronto')->utc());
        $this->assertSame(0, TripDay::sendDue(), 'the 15-minute reminder for the OLD time is never sent');
        $this->travelTo(Carbon::parse('2026-12-12 11:30', 'America/Toronto')->utc());
        $this->assertSame(1, TripDay::sendDue());
        $this->assertStringContainsString('the bus leaves Niagara Falls at 12:00 PM', Message::latest('id')->first()->body);
    }

    public function test_no_reminder_right_after_a_change_notice_none_late_and_none_when_alerts_are_off(): void
    {
        Queue::fake();
        $this->booking('Ana');
        $stop = $this->stop('Niagara Falls', '2026-12-12 10:00', '2026-12-12 11:30');
        $this->travelTo(Carbon::parse('2026-12-12 11:00', 'America/Toronto')->utc());
        $this->assertSame(0, TripDay::sendDue(), 'alerts are off by default');

        $this->trip->forceFill(['trip_alerts_on' => true])->save();
        TripDay::changeTime($stop, 'return_at', Carbon::parse('2026-12-12 11:31', 'America/Toronto')->utc(), $this->admin, null, notify: true);
        $this->assertSame(0, TripDay::sendDue(), 'guests just got the change notice');

        $this->travelTo(Carbon::parse('2026-12-12 11:22', 'America/Toronto')->utc()); // 15-min window was 11:16–11:21
        $this->assertSame(0, TripDay::sendDue(), 'never late');
    }

    public function test_the_departure_reminder_goes_before_the_trip(): void
    {
        Queue::fake();
        $this->trip->forceFill(['trip_alerts_on' => true])->save();
        $this->booking('Ana');
        $this->travelTo(Carbon::parse('2026-12-12 05:31', 'America/Toronto')->utc()); // 119 minutes before 7:30
        $this->assertSame(1, TripDay::sendDue());
        $this->assertSame('reminder:departure:'.$this->trip->id.':120', Message::sole()->source);
    }

    public function test_only_staff_on_the_trip_or_the_office_see_and_change_it(): void
    {
        $stop = $this->stop('Niagara Falls', '2026-12-12 10:00', '2026-12-12 15:00');
        $stranger = User::factory()->create();
        $stranger->assignRole('Tour Leader');
        $this->actingAs($stranger)->get(route('trip-plan.show', $this->trip))->assertForbidden();
        $this->actingAs($stranger)->post(route('trip-plan.stops.time', [$this->trip, $stop]), ['field' => 'return_at', 'time' => '2026-12-12T16:00'])->assertForbidden();
        $this->actingAs($this->leader)->post(route('trip-plan.alerts', $this->trip))->assertForbidden(); // the office decides on alerts

        $this->actingAs($this->leader)->get(route('trip-plan.show', $this->trip))->assertOk()->assertSee('Change time')->assertSee('Niagara Falls');
        $this->actingAs($this->leader)->get(route('my-trips.show', $this->trip))->assertOk()->assertSee('Open day plan');
        $this->actingAs($this->admin)->post(route('trip-plan.alerts', $this->trip))->assertRedirect();
        $this->assertTrue($this->trip->fresh()->trip_alerts_on);
    }

    public function test_a_new_departure_time_is_told_to_the_tour_leader(): void
    {
        $this->trip->forceFill(['departs_at' => '2026-12-20 07:30:00'])->save();
        $form = ['price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'status' => 'available'];
        $url = route('tour-departures.update', [$this->tour, $this->trip]);
        $this->actingAs($this->admin)->put($url, $form + ['departs_at' => '2026-12-20T07:30'])->assertSessionHasNoErrors();
        $this->assertSame(0, \App\Models\Message::where('source', 'trip_plan_team')->count(), 'saving without a new time is silent');

        $this->put($url, $form + ['departs_at' => '2026-12-20T08:15'])->assertSessionHasNoErrors();
        $m = \App\Models\Message::where('source', 'trip_plan_team')->sole(); // the admin made the change, so only the leader hears
        $this->assertSame($this->leader->email, $m->recipient);
        $this->assertStringStartsWith('Trip time changed', $m->subject);
        $this->assertStringContainsString('7:30 AM → Sun, Dec 20, 2026 8:15 AM', $m->body);
    }
}
