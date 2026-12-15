<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmed;
use App\Mail\InstalmentPlan as InstalmentPlanMail;
use App\Models\Booking;
use App\Models\PickupPoint;
use App\Models\Tour;
use App\Models\TourCategory;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\InstalmentPlan;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** "Tour settings and website registration" brief (Dec 2026): acceptance checks of §1–7. */
class TourSettingsBriefTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Tour $tour;
    private TourDeparture $trip;
    private PickupPoint $stop;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();
        $this->seed(CmsPermissionSeeder::class);
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('superadmin');
        $this->tour = Tour::create(['duration_days' => 5, 'duration_nights' => 4, 'status' => 'published', 'deposit_per_person' => 100, 'balance_due_days' => 30, 'en' => ['name' => 'Quebec & Montreal', 'slug' => 'quebec-montreal']]);
        $this->stop = PickupPoint::create(['address' => '65 Front St W', 'is_active' => true, 'en' => ['name' => 'Union Station']]);
        $this->trip = $this->date($this->tour, 150);
        foreach (['double' => 900, 'triple' => 800, 'quad' => 700] as $code => $price) {
            $this->trip->prices()->create(['code' => $code, 'price' => $price]);
        }
    }

    private function date(Tour $tour, int $days): TourDeparture
    {
        $d = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now('America/Toronto')->addDays($days)->format('Y-m-d 08:00:00'), 'price' => 900, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $d->pickupPoints()->sync([$this->stop->id => ['sort_order' => 1]]);

        return $d;
    }

    /** Everything the tour form posts, with the brief's fields on top. */
    private function save(Tour $tour, array $over = [])
    {
        return $this->actingAs($this->admin)->put(route('tours.update', $tour), array_replace([
            'duration_days' => 5, 'duration_nights' => 4, 'status' => 'published', 'deposit_per_person' => 100, 'balance_due_days' => 30,
            'en' => ['name' => $tour->name, 'slug' => $tour->slug],
            'tour_settings_present' => 1,
        ], $over));
    }

    private function offered(Tour $tour, TourDeparture $trip): array
    {
        $page = $this->get(route('front.tours.book', [$tour->slug, 'departure' => $trip->id]))->assertOk();

        return collect(collect($page->viewData('departuresPayload'))->firstWhere('id', $trip->id)['prices'])->pluck('code')->all();
    }

    public function test_the_categories_field_shows_the_seven_trip_types_with_the_exact_labels(): void
    {
        $page = $this->actingAs($this->admin)->get(route('tours.edit', $this->tour))->assertOk();
        // RefreshDatabase runs the migrations: the two new trip types exist; the rest come from the seed data if any.
        $this->assertTrue(TourCategory::whereTranslation('slug', 'vacation-package')->exists());
        $this->assertTrue(TourCategory::whereTranslation('slug', 'all-inclusive')->exists());
        $page->assertSee('Vacation Package')->assertSee('All-Inclusive Resort');
        $this->assertSame(['One-Day Tour', 'Multi-Day Tour', 'International Tour', 'Cruise', 'Vacation Package', 'All-Inclusive Resort', 'Private & Custom Tour'], array_values(TourCategory::TRIP_TYPES));
    }

    public function test_two_hotels_and_room_options_drive_what_registration_offers(): void
    {
        $hotels = [
            ['city' => 'Quebec City', 'name' => 'Hotel Château Laurier', 'stars' => 4, 'address' => '1220 Place George-V O, Québec, QC G1R 5B8'],
            ['city' => 'Montreal', 'name' => 'Le Germain Hotel Montreal', 'stars' => 4, 'address' => '2050 Mansfield St, Montreal, QC H3A 1Y9'],
        ];
        $this->save($this->tour, ['hotels' => $hotels, 'room_codes' => ['double']])->assertRedirect()->assertSessionHasNoErrors();

        // Reopened: both hotels intact, in order.
        $this->assertSame($hotels, $this->tour->fresh()->hotels);
        $this->actingAs($this->admin)->get(route('tours.edit', $this->tour))->assertOk()
            ->assertSee('Hotel Château Laurier')->assertSee('Le Germain Hotel Montreal');
        $this->assertSame(['double'], $this->offered($this->tour, $this->trip));

        // Add Triple: exactly Double and Triple. Adding a hotel keeps the earlier ones.
        $three = array_merge($hotels, [['city' => 'Quebec City', 'name' => 'Auberge Saint-Antoine', 'stars' => 5, 'address' => '8 Rue Saint-Antoine, Québec']]);
        $this->save($this->tour, ['hotels' => $three, 'room_codes' => ['double', 'triple']])->assertSessionHasNoErrors();
        $this->assertSame(['double', 'triple'], $this->offered($this->tour, $this->trip));
        $this->assertCount(3, $this->tour->fresh()->hotels);

        // Remove Double: only Triple.
        $this->save($this->tour, ['hotels' => $three, 'room_codes' => ['triple']])->assertSessionHasNoErrors();
        $this->assertSame(['triple'], $this->offered($this->tour, $this->trip));

        // A booking for a room that is no longer offered is refused by the server too.
        $this->post(route('front.tours.book.store', $this->tour->slug), $this->form(['selections' => ['double' => 1]]))->assertSessionHasErrors('selections');
    }

    public function test_custom_occupancy_and_flights_are_saved(): void
    {
        $this->save($this->tour, ['room_codes' => ['double'], 'custom_rooms' => ['5', ''], 'flights' => [
            ['airline' => 'Air Canada', 'number' => 'AC 870', 'from' => 'Toronto (YYZ)', 'to' => 'Paris (CDG)', 'departs_at' => '2027-05-01T18:30', 'arrives_at' => '2027-05-02T07:45', 'notes' => ''],
            ['airline' => '', 'number' => '', 'from' => '', 'to' => '', 'departs_at' => '', 'arrives_at' => '', 'notes' => ''],
        ]])->assertSessionHasNoErrors();
        $tour = $this->tour->fresh();
        $this->assertSame(['double', 'room_5'], $tour->room_options);
        $this->assertCount(1, $tour->flights);
        $this->assertSame('AC 870', $tour->flights[0]['number']);
        $this->assertSame('Room for 5', $tour->priceLabel('room_5'));

        // A hotel row needs its name.
        $this->save($this->tour, ['hotels' => [['city' => 'Paris', 'name' => '', 'stars' => '', 'address' => 'Somewhere']]])->assertSessionHasErrors('hotels.0.name');
    }

    public function test_cruise_cabins_offer_only_the_enabled_balcony_and_guest_combinations(): void
    {
        $cruise = TourCategory::whereTranslation('slug', 'cruises')->first() ?? TourCategory::create(['type' => 'tour', 'is_active' => true, 'en' => ['name' => 'Cruises', 'slug' => 'cruises']]);
        $this->save($this->tour, [
            'category_ids' => [$cruise->id], // picking Cruise turns the cruise settings on, without the switch
            'cruise' => ['company' => 'Royal Caribbean', 'ship_name' => 'Symphony of the Seas', 'departure_port' => 'Miami', 'embark_at' => '2027-02-01T16:00', 'arrival_port' => 'Miami', 'disembark_at' => '2027-02-08T07:00', 'cruise_nights' => 7, 'sea_days' => 3,
                'ports' => [['country' => 'Mexico', 'port' => 'Cozumel'], ['country' => 'Mexico', 'port' => 'Costa Maya'], ['country' => 'Honduras', 'port' => 'Roatán']],
                'amenities' => 'Pools', 'dining' => 'Main dining room', 'itinerary' => [['title' => 'Miami', 'description' => 'Embark'], ['title' => '', 'at_sea' => 1, 'description' => 'Day at sea']]],
            'cabins' => [['balcony' => '1', 'guests' => 2], ['balcony' => '0', 'guests' => 4]],
            'cruise_photos' => [UploadedFile::fake()->image('ship-1.jpg', 800, 500), UploadedFile::fake()->image('ship-2.jpg', 800, 500)],
        ])->assertSessionHasNoErrors();

        $tour = $this->tour->fresh('cruiseDetail');
        $this->assertTrue($tour->is_cruise);
        $this->assertSame(['cabin_b_2', 'cabin_n_4'], $tour->room_options);
        $this->assertSame(['Mexico', 'Honduras'], $tour->cruiseDetail->countries());
        $this->assertCount(3, $tour->cruiseDetail->ports);
        $this->assertCount(2, $tour->cruiseDetail->ship_photos);
        $this->assertSame('2027-02-01 16:00', $tour->cruiseDetail->embark_at->format('Y-m-d H:i'));

        // Prices per date: the enabled cabins plus a 4-person balcony price that staff never enabled.
        $this->trip->prices()->delete();
        foreach (['cabin_b_2' => 1500, 'cabin_n_4' => 1100, 'cabin_b_4' => 1300] as $code => $price) {
            $this->trip->prices()->create(['code' => $code, 'price' => $price]);
        }
        $this->assertSame(['cabin_b_2', 'cabin_n_4'], $this->offered($tour, $this->trip));
        $this->get(route('front.tours.show', $tour->slug))->assertOk()->assertSee('Symphony of the Seas')->assertSee('Costa Maya')->assertDontSee('Cabin with balcony · 4 guests');

        // Keeping one photo and removing the other.
        $keep = $tour->cruiseDetail->ship_photos[0];
        $this->save($tour, ['is_cruise' => 1, 'cruise' => ['company' => 'Royal Caribbean', 'departure_port' => 'Miami'], 'cabins' => [['balcony' => '1', 'guests' => 2]], 'cruise_photos_keep' => [$keep]])->assertSessionHasNoErrors();
        $this->assertSame([$keep], $tour->fresh('cruiseDetail')->cruiseDetail->ship_photos);
        $this->assertSame(['cabin_b_2'], $tour->fresh()->room_options);
    }

    public function test_the_plan_is_split_equally_the_last_payment_takes_the_cents_and_nothing_is_due_after_the_deadline(): void
    {
        $plan = InstalmentPlan::calculate('1000.00', '100.00', Carbon::parse('2027-06-30'), 30, Carbon::parse('2027-01-31'));
        // Final date May 31; payments Feb 28, Mar 31, Apr 30, May 31 (no drift from the 31st).
        $this->assertSame('2027-05-31', $plan['final_due_date']);
        $this->assertSame(['2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31'], array_column($plan['items'], 'due_date'));
        $this->assertSame(['225.00', '225.00', '225.00', '225.00'], array_column($plan['items'], 'amount'));

        $odd = InstalmentPlan::calculate('1000.00', '0.01', Carbon::parse('2027-06-30'), 30, Carbon::parse('2027-02-15'));
        $this->assertSame(['333.33', '333.33', '333.33'], array_column($odd['items'], 'amount'));
        $this->assertSame('1000.00', number_format(0.01 + array_sum(array_map('floatval', array_column($odd['items'], 'amount'))), 2, '.', ''));
        $odd2 = InstalmentPlan::calculate('1000.00', '0.00', Carbon::parse('2027-06-30'), 30, Carbon::parse('2027-02-15'));
        $this->assertSame(['333.33', '333.33', '333.34'], array_column($odd2['items'], 'amount'));
        foreach ($odd2['items'] as $item) {
            $this->assertLessThanOrEqual($odd2['final_due_date'], $item['due_date']);
        }

        // Late booking: no payment fits before the deadline, so no plan.
        $this->assertNull(InstalmentPlan::calculate('1000.00', '100.00', Carbon::parse('2027-06-30'), 30, Carbon::parse('2027-05-10')));
    }

    public function test_a_booking_uses_the_tours_own_rules_and_the_confirmation_emails_the_exact_plan(): void
    {
        // Another tour keeps its own settings.
        $other = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'deposit_per_person' => 25, 'balance_due_days' => 7, 'en' => ['name' => 'Day trip', 'slug' => 'day-trip']]);

        // Staff change both rules on this tour and switch instalments on.
        $this->save($this->tour, ['room_codes' => ['double'], 'deposit_per_person' => 150, 'balance_due_days' => 45, 'instalments_enabled' => 1])->assertSessionHasNoErrors();
        $this->tour->refresh();
        $this->assertSame(['150.00', 45, true], [(string) $this->tour->deposit_per_person, $this->tour->balance_due_days, $this->tour->instalments_enabled]);
        $this->assertSame(['25.00', 7, false], [(string) $other->fresh()->deposit_per_person, $other->fresh()->balance_due_days, $other->fresh()->instalments_enabled]);

        $plan = InstalmentPlan::make($this->tour, $this->trip, '1800.00', '300.00'); // 1 double room = 2 × 900; deposit 2 × 150
        $this->assertNotNull($plan);
        $this->assertSame(InstalmentPlan::departureDate($this->trip)->subDays(45)->toDateString(), $plan['final_due_date']);
        $signature = collect($plan['items'])->map(fn ($i) => $i['due_date'].':'.$i['amount'])->implode('|');

        // A plan the customer did not see is refused.
        $this->post(route('front.tours.book.store', $this->tour->slug), $this->form(['payment_choice' => 'instalment', 'payment_plan_seen' => 'old-plan']))
            ->assertSessionHasErrors('payment_choice');

        $this->post(route('front.tours.book.store', $this->tour->slug), $this->form(['payment_choice' => 'instalment', 'payment_plan_seen' => $signature]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $booking = Booking::sole();
        $this->assertSame('instalment', $booking->payment_choice);
        $this->assertEquals($plan['items'], $booking->payment_plan['items']); // JSON storage may reorder keys
        $this->assertSame('300.00', (string) $booking->deposit_amount);
        $this->assertSame('300.00', (string) $booking->payments()->sole()->amount);
        $sum = array_sum(array_map(fn ($i) => (int) round($i['amount'] * 100), $plan['items']));
        $this->assertSame(180000, 30000 + $sum, 'deposit + instalments = total');

        // Confirmation sends the plan once, with the same amounts and dates.
        Mail::assertNotQueued(InstalmentPlanMail::class);
        $this->actingAs($this->admin)->put(route('bookings.update', $booking), ['status' => 'confirmed'])->assertRedirect();
        Mail::assertQueued(BookingConfirmed::class);
        Mail::assertQueued(InstalmentPlanMail::class, function (InstalmentPlanMail $mail) use ($plan) {
            $html = $mail->render();
            foreach ($plan['items'] as $item) {
                if (!str_contains($html, Carbon::parse($item['due_date'])->format('D, M j, Y')) || !str_contains($html, money($item['amount'], 'CAD'))) {
                    return false;
                }
            }

            return $mail->hasTo('maria@example.com') && str_contains($html, Carbon::parse($plan['final_due_date'])->format('D, M j, Y'));
        });
        $this->assertNotNull($booking->fresh()->payment_plan_sent_at);
        $this->actingAs($this->admin)->put(route('bookings.update', $booking), ['status' => 'contacted']);
        $this->actingAs($this->admin)->put(route('bookings.update', $booking), ['status' => 'confirmed']);
        $this->assertCount(1, Mail::queued(InstalmentPlanMail::class), 'sent once');
    }

    public function test_instalments_are_hidden_when_switched_off_or_when_no_payment_fits(): void
    {
        $this->save($this->tour, ['room_codes' => ['double']]);
        $this->post(route('front.tours.book.store', $this->tour->slug), $this->form(['payment_choice' => 'instalment', 'payment_plan_seen' => 'x']))
            ->assertSessionHasErrors(['payment_choice' => 'Monthly instalments are not available for this date. Please choose the deposit or full payment.']);

        // On, but the date is too close for a monthly payment before the deadline: a normal deposit booking.
        $this->save($this->tour, ['room_codes' => ['double'], 'instalments_enabled' => 1]);
        $soon = $this->date($this->tour, 45);
        $soon->prices()->create(['code' => 'double', 'price' => 900]);
        $this->assertNull(InstalmentPlan::make($this->tour->fresh(), $soon, '1800.00', '200.00'));
        $this->post(route('front.tours.book.store', $this->tour->slug), $this->form(['tour_departure_id' => $soon->id, 'payment_choice' => 'deposit']))->assertSessionHasNoErrors();
        $this->assertNull(Booking::sole()->payment_plan);

        $this->actingAs($this->admin)->put(route('bookings.update', Booking::sole()), ['status' => 'confirmed']);
        Mail::assertNotQueued(InstalmentPlanMail::class);
    }

    private function form(array $over = []): array
    {
        $passenger = fn ($first) => ['first_name' => $first, 'last_name' => 'Lopez', 'date_of_birth' => '1990-05-01', 'pickup_point_id' => $this->stop->id];

        return array_replace_recursive([
            'submission_token' => 'tok-'.uniqid(),
            'tour_departure_id' => $this->trip->id,
            'selections' => ['double' => 1],
            'passengers' => [$passenger('Maria'), $passenger('Ana')],
            'phone' => '4165550101', 'whatsapp_country' => 'CA', 'whatsapp' => '4165550101',
            'email' => 'maria@example.com', 'emergency_contact_name' => 'Ana Lopez', 'emergency_contact_phone' => '4165550102',
            'payment_proof' => UploadedFile::fake()->image('deposit.png'),
            'accept_terms' => 1, 'accept_privacy' => 1, 'accept_waiver' => 1,
            'legal_versions' => \App\Models\LegalDocument::publishedByKey()->where('require_acceptance', true)->mapWithKeys(fn ($d) => [$d->key => $d->currentVersion->id])->all(),
        ], $over);
    }
}
