<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerCommissionRule;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use App\Support\Commissions;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Sprint note 35: rates for one trip date, booster steps, copying / removing rules, partner promo codes. */
class SprintPartnerBonusTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Tour $tour;
    private TourDeparture $trip;
    private Partner $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now()->addDays(20), 'price' => 80, 'currency' => 'CAD', 'capacity' => 60, 'reserved_seats' => 0, 'status' => 'available']);
        $this->partner = Partner::create(['code' => 'MARIA10', 'name' => 'Maria Agent', 'status' => 'active']);
    }

    private function paidBooking(int $passengers): Booking
    {
        $b = Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Guest', 'last_name' => 'One', 'email' => uniqid().'@example.com', 'phone' => '416-555-0101', 'participant_count' => $passengers, 'currency' => 'CAD', 'total_amount' => 80 * $passengers, 'deposit_amount' => '0.00']);
        $b->forceFill(['partner_id' => $this->partner->id])->saveQuietly();
        for ($i = 0; $i < $passengers; $i++) {
            BookingPassenger::create(['booking_id' => $b->id, 'first_name' => 'P'.$i, 'last_name' => 'One', 'category' => 'adult']);
        }
        BookingMoney::record($b->fresh(), ['amount' => (string) (80 * $passengers), 'method' => 'etransfer'], $this->admin, true);
        BookingMoney::sync($b->fresh());

        return $b->fresh();
    }

    private function bonus(): ?PartnerCommission
    {
        return PartnerCommission::where(['partner_id' => $this->partner->id, 'kind' => 'bonus'])->where('status', '!=', 'reversed')->first();
    }

    public function test_a_rate_for_one_trip_date_beats_the_tour_rate(): void
    {
        PartnerCommissionRule::create(['partner_id' => $this->partner->id, 'tour_id' => $this->tour->id, 'amount_per_passenger' => 9]);
        $this->actingAs($this->admin)->post(route('partners.rules.store'), ['partner_id' => $this->partner->id, 'scope' => 'date', 'tour_departure_id' => $this->trip->id, 'amount_per_passenger' => 12])->assertSessionHasNoErrors();
        $b = $this->paidBooking(1);
        $this->assertSame('12.00', Commissions::rule($b)->amount_per_passenger);
    }

    public function test_booster_steps_pay_every_passenger_on_the_date_once_reached_and_follow_cancellations(): void
    {
        PartnerCommissionRule::create(['amount_per_passenger' => 5]);
        $this->actingAs($this->admin)->post(route('partners.rules.store'), ['kind' => 'booster', 'scope' => 'any', 'min_passengers' => 10, 'amount_per_passenger' => 2])->assertSessionHasNoErrors();
        $this->post(route('partners.rules.store'), ['kind' => 'booster', 'scope' => 'any', 'min_passengers' => 15, 'amount_per_passenger' => 3])->assertSessionHasNoErrors();

        $this->paidBooking(6);
        $this->assertNull($this->bonus(), '6 sold: below the first step');
        $second = $this->paidBooking(5);
        $this->assertSame(['22.00', 11, 'eligible'], [$this->bonus()->amount, $this->bonus()->quantity, $this->bonus()->status], '11 sold × CAD 2');
        $this->paidBooking(4);
        $this->assertSame('45.00', $this->bonus()->amount, '15 sold × CAD 3');
        $this->assertSame('5.00', PartnerCommission::where('kind', 'commission')->first()->rate, 'the normal commission is unchanged');

        $second->update(['status' => 'cancelled']);
        Commissions::sync($second->fresh());
        $this->assertSame('20.00', $this->bonus()->amount, '10 left × CAD 2');
    }

    public function test_rules_can_be_copied_to_another_partner_and_removed(): void
    {
        $other = Partner::create(['code' => 'LEO22', 'name' => 'Leo Agent', 'status' => 'active']);
        $rule = PartnerCommissionRule::create(['partner_id' => $this->partner->id, 'kind' => 'booster', 'min_passengers' => 10, 'amount_per_passenger' => 2]);
        $this->actingAs($this->admin)->post(route('partners.rules.copy', $rule), ['to_partner' => $other->id])->assertRedirect();
        $copy = PartnerCommissionRule::where('partner_id', $other->id)->sole();
        $this->assertSame(['booster', 10, '2.00'], [$copy->kind, $copy->min_passengers, $copy->amount_per_passenger]);
        $this->get(route('partners.show', [$other, 'tab' => 'rules']))->assertOk()->assertSee('From <span class="fw-semibold">10</span> passengers', false);
        $this->delete(route('partners.rules.destroy', $copy))->assertRedirect();
        $this->assertNull(PartnerCommissionRule::find($copy->id));
        $this->assertNotNull($rule->fresh(), 'the original stays');
    }

    public function test_a_partner_promo_code_makes_the_booking_theirs_only_where_it_is_valid(): void
    {
        $this->actingAs($this->admin)->post(route('partners.promo.store', $this->partner), ['code' => 'maria-niagara', 'scope' => 'tour', 'tour_id' => $this->tour->id])->assertSessionHasNoErrors();
        $this->get(route('partners.show', [$this->partner, 'tab' => 'rules']))->assertSee('MARIA-NIAGARA');
        auth()->logout();
        $base = ['tour_id' => $this->tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'A', 'last_name' => 'B', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => 80, 'deposit_amount' => 0];
        $this->assertSame($this->partner->id, Booking::create($base + ['email' => 'a@example.com', 'promo_code' => ' Maria-Niagara '])->partner_id);
        $elsewhere = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Elora', 'slug' => 'elora']]);
        $this->assertNull(Booking::create(['tour_id' => $elsewhere->id] + $base + ['email' => 'b@example.com', 'promo_code' => 'MARIA-NIAGARA'])->partner_id);
    }
}
