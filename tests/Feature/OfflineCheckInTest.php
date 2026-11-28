<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\DepartureStaff;
use App\Models\PassengerAttendanceEvent;
use App\Models\PickupPoint;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §11 offline check-in: marks sent later count once, keep their tap time, and never overwrite a later mark. */
class OfflineCheckInTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $leader;
    private TourDeparture $trip;
    private BookingPassenger $maria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jenn Manager']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->leader = User::factory()->create(['name' => 'Leo Leader']);
        $this->leader->assignRole('Tour Leader');
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-'.uniqid()]]);
        $this->trip = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now()->addHours(2), 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $stop = PickupPoint::create(['address' => '65 Front St W', 'is_active' => true, 'en' => ['name' => 'Union Station']]);
        $this->trip->pickupPoints()->sync([$stop->id => ['sort_order' => 1]]);
        DepartureStaff::create(['tour_departure_id' => $this->trip->id, 'user_id' => $this->leader->id, 'role' => 'leader']);
        $b = Booking::create(['tour_id' => $tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Maria', 'last_name' => 'Lopez', 'email' => 'maria@example.com', 'phone' => '416-555-0101', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '150.00', 'deposit_amount' => '0.00']);
        $this->maria = BookingPassenger::create(['booking_id' => $b->id, 'first_name' => 'Maria', 'last_name' => 'Lopez', 'category' => 'adult', 'pickup_point_id' => $stop->id, 'seat_number' => '10']);
    }

    private function send(string $status, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->leader)->postJson(route('passenger-attendance.update', [$this->trip, $this->maria]), ['status' => $status] + $extra);
    }

    public function test_a_mark_answers_with_the_new_state_without_a_reload(): void
    {
        $this->send('checked_in', ['size' => ''])->assertOk()
            ->assertJson(['result' => 'applied', 'status' => 'checked_in', 'message' => 'Maria Lopez: Checked in.'])
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'data-status="checked_in"') && str_contains($html, 'Boarded'));
        $this->assertSame('checked_in', $this->maria->fresh()->attendance_status);
    }

    public function test_an_offline_mark_sent_twice_counts_once_and_keeps_its_tap_time(): void
    {
        $id = (string) Str::uuid();
        $tap = now()->subMinutes(25)->startOfSecond();
        $payload = ['client_id' => $id, 'client_at' => $tap->toIso8601String(), 'base' => 'expected'];
        $this->send('checked_in', $payload)->assertOk()->assertJson(['result' => 'applied']);
        $this->send('checked_in', $payload)->assertOk()->assertJson(['result' => 'duplicate', 'status' => 'checked_in']);

        $this->assertSame(1, PassengerAttendanceEvent::where('booking_passenger_id', $this->maria->id)->count());
        $event = PassengerAttendanceEvent::first();
        $this->assertSame($id, $event->client_id);
        $this->assertTrue($event->marked_at->eq($tap));
        $this->assertTrue($this->maria->fresh()->attendance_at->eq($tap), 'the roster shows when the leader tapped, not when the signal came back');
    }

    public function test_a_later_mark_by_someone_else_is_kept_and_the_offline_one_is_reported(): void
    {
        $this->send('no_show', [], $this->admin)->assertOk(); // office, online, now
        $this->send('checked_in', ['client_id' => (string) Str::uuid(), 'client_at' => now()->subMinutes(10)->toIso8601String(), 'base' => 'expected'])
            ->assertOk()->assertJson(['result' => 'conflict', 'status' => 'no_show'])
            ->assertJsonPath('message', 'Maria Lopez: Jenn Manager changed this to “No-show” after your “Checked in”. Their mark was kept.');
        $this->assertSame('no_show', $this->maria->fresh()->attendance_status);
        $this->assertSame(1, PassengerAttendanceEvent::count());
    }

    public function test_an_offline_mark_made_after_the_other_change_still_applies(): void
    {
        $this->travelTo(now()->subMinutes(10));
        $this->send('checked_in', [], $this->admin)->assertOk();
        $this->travelBack();
        $this->send('boarded', ['client_id' => (string) Str::uuid(), 'client_at' => now()->subMinutes(5)->toIso8601String(), 'base' => 'expected'])
            ->assertOk()->assertJson(['result' => 'applied', 'status' => 'boarded']);
    }

    public function test_the_same_mark_already_made_by_someone_else_is_not_doubled(): void
    {
        $this->send('checked_in', [], $this->admin)->assertOk();
        $this->send('checked_in', ['client_id' => (string) Str::uuid(), 'client_at' => now()->subMinutes(3)->toIso8601String(), 'base' => 'expected'])
            ->assertOk()->assertJson(['result' => 'unchanged', 'status' => 'checked_in']);
        $this->assertSame(1, PassengerAttendanceEvent::count());
    }

    public function test_own_undo_made_offline_is_judged_by_tap_times_not_by_when_it_arrives(): void
    {
        // Checked in 30 minutes ago and undone two minutes later, both without signal; sent now.
        $this->send('checked_in', ['client_id' => (string) Str::uuid(), 'client_at' => now()->subMinutes(30)->toIso8601String(), 'base' => 'expected'])->assertOk()->assertJson(['result' => 'applied']);
        $this->send('expected', ['client_id' => (string) Str::uuid(), 'client_at' => now()->subMinutes(28)->toIso8601String(), 'base' => 'checked_in'])->assertOk()->assertJson(['result' => 'applied', 'status' => 'expected']);
        $this->assertNull($this->maria->fresh()->attendance_status);
    }

    public function test_an_undo_still_needs_the_permission_when_it_comes_from_offline(): void
    {
        $this->send('checked_in', [], $this->admin)->assertOk();
        $this->send('expected', ['client_id' => (string) Str::uuid(), 'client_at' => now()->toIso8601String(), 'base' => 'checked_in'])
            ->assertUnprocessable()->assertJsonValidationErrors('attendance');
        $this->assertSame('checked_in', $this->maria->fresh()->attendance_status);
    }

    public function test_a_tap_time_in_the_future_or_days_old_is_not_trusted(): void
    {
        $this->send('checked_in', ['client_id' => (string) Str::uuid(), 'client_at' => now()->addHour()->toIso8601String(), 'base' => 'expected'])->assertOk();
        $this->assertTrue($this->maria->fresh()->attendance_at->between(now()->subMinute(), now()));
        $this->assertNull(PassengerAttendanceEvent::first()->marked_at);
    }

    public function test_the_trip_page_carries_the_offline_data_and_the_script(): void
    {
        $this->actingAs($this->leader)->get(route('my-trips.show', $this->trip))->assertOk()
            ->assertSee('id="rs-roster-data"', false)->assertSee('"offlinePages":true', false)
            ->assertSee('assets/js/admin-checkin.js', false)->assertSee('data-pax="'.$this->maria->id.'"', false);
    }
}
