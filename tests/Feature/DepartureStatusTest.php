<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\MessageRule;
use App\Models\MessageTemplate;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use App\Support\Messages;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Closing, reopening and cancelling one date of a tour, and what happens to its bookings' reminders. */
class DepartureStatusTest extends TestCase
{
    use RefreshDatabase;

    private Tour $tour;
    private TourDeparture $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->actingAs($admin);
        $this->travelTo(now('America/Toronto')->setTime(10, 0)->utc());
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Blue Mountain', 'slug' => 'blue-mountain']]);
        $this->trip = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now('America/Toronto')->addDays(7)->setTime(7, 30)->format('Y-m-d H:i:s'), 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
    }

    private function booking(): Booking
    {
        $b = Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com', 'phone' => '416-555-0101', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '300.00', 'deposit_amount' => '0.00', 'balance_due_date' => now()->addDays(3)->toDateString()]);
        BookingMoney::sync($b->fresh());

        return $b->fresh();
    }

    private function save(string $status)
    {
        return $this->put(route('tour-departures.update', [$this->tour, $this->trip]), ['departs_at' => $this->trip->departs_at->format('Y-m-d\TH:i'), 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'status' => $status])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_one_click_closes_and_reopens_a_date(): void
    {
        $url = route('tour-departures.status', [$this->tour, $this->trip]);
        $this->get(route('tours.edit', $this->tour))->assertOk()->assertSee('Close bookings');
        $this->patch($url, ['status' => 'closed'])->assertSessionHas('message');
        $this->assertSame('closed', $this->trip->fresh()->status);
        $this->assertFalse(TourDeparture::open()->whereKey($this->trip->id)->exists());
        $this->get(route('tours.edit', $this->tour))->assertOk()->assertSee('Reopen bookings');
        $this->patch($url, ['status' => 'available']);
        $this->assertSame('available', $this->trip->fresh()->status);
    }

    public function test_the_button_cannot_revive_a_cancelled_date_or_set_other_statuses(): void
    {
        $url = route('tour-departures.status', [$this->tour, $this->trip]);
        $this->patch($url, ['status' => 'hidden'])->assertSessionHasErrors('status');
        $this->trip->update(['status' => 'cancelled']);
        $this->patch($url, ['status' => 'available'])->assertSessionHas('warning');
        $this->assertSame('cancelled', $this->trip->fresh()->status);

        $this->actingAs(User::factory()->create())->patch($url, ['status' => 'closed'])->assertForbidden();
    }

    public function test_cancelling_a_date_warns_about_active_bookings_once(): void
    {
        $b = $this->booking();
        $this->save('cancelled')->assertSessionHas('warning', fn ($w) => str_contains($w, '1 booking on it is still active'));
        $this->assertSame('confirmed', $b->fresh()->status);
        $this->get(route('tours.edit', $this->tour))->assertOk()->assertSee('This date is cancelled, but 1 booking is still active');
        $this->app['session']->forget('warning');
        $this->save('cancelled')->assertSessionMissing('warning');
    }

    public function test_cancelling_an_empty_date_does_not_warn(): void
    {
        $this->save('cancelled')->assertSessionMissing('warning');
    }

    public function test_no_payment_reminder_for_a_cancelled_date_but_other_messages_may_go(): void
    {
        $b = $this->booking();
        $rule = MessageRule::where('key', 'payment_reminder')->firstOrFail();
        $rule->update(['is_active' => true]);
        $balance = MessageTemplate::where('key', 'balance_due')->firstOrFail();
        $this->assertCount(1, Messages::dueForRule($rule->fresh()));

        $this->trip->update(['status' => 'cancelled']);
        $this->assertSame(['queued' => 0, 'skipped' => 0], Messages::runRule($rule->fresh('template')));
        $this->assertSame('Trip date is cancelled', Messages::ineligible($b->fresh(), $balance));
        $this->assertNull(Messages::ineligible($b->fresh(), MessageTemplate::where('key', 'general')->first()));

        $this->trip->update(['status' => 'closed']); // closed = full trip still runs, so the balance is still asked
        $this->assertCount(1, Messages::dueForRule($rule->fresh()));
    }

    public function test_save_changes_can_save_a_date_in_the_background(): void
    {
        $data = ['departs_at' => $this->trip->departs_at->format('Y-m-d\TH:i'), 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'status' => 'closed'];
        $url = route('tour-departures.update', [$this->tour, $this->trip]);
        $this->putJson($url, $data)->assertOk()->assertExactJson(['status' => 'closed']);
        $this->assertSame('closed', $this->trip->fresh()->status);
        $this->putJson($url, ['capacity' => 0] + $data)->assertUnprocessable()->assertJsonValidationErrors('capacity');
    }

    public function test_the_form_for_new_dates_is_folded_away_when_the_tour_has_dates(): void
    {
        $open = fn () => (bool) preg_match('/<details[^>]*id="add-dates"[^>]*\sopen\b/', $this->get(route('tours.edit', $this->tour))->assertOk()->assertSee('Status of new dates')->getContent());
        $this->assertFalse($open());
        $this->trip->delete();
        $this->assertTrue($open());
    }
}
