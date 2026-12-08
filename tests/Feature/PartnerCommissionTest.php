<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Customer;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerCommissionRule;
use App\Models\PartnerPayout;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use App\Support\Commissions;
use App\Support\Partners;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §17 referral partners; AT-13: refunds / cancellations change commission without rewriting paid history. */
class PartnerCommissionTest extends TestCase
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
        $this->admin = User::factory()->create(['name' => 'Jenn Manager']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now()->addDays(20), 'price' => 80, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $this->partner = Partner::create(['code' => 'MARIA10', 'name' => 'Maria Agent', 'status' => 'active']);
    }

    /** A booking of $passengers at CAD 80 each, for $partner (default: Maria), with $paid confirmed. */
    private function booking(int $passengers = 2, string $paid = '0', string $status = 'confirmed', ?Partner $partner = null, string $email = 'guest@example.com'): Booking
    {
        $b = Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => $status, 'first_name' => 'Guest', 'last_name' => 'One', 'email' => $email, 'phone' => '416-555-0101', 'participant_count' => $passengers, 'currency' => 'CAD', 'total_amount' => number_format(80 * $passengers, 2, '.', ''), 'deposit_amount' => '0.00']);
        $b->forceFill(['partner_id' => ($partner ?? $this->partner)->id])->saveQuietly();
        for ($i = 0; $i < $passengers; $i++) {
            BookingPassenger::create(['booking_id' => $b->id, 'first_name' => 'P'.$i, 'last_name' => 'One', 'category' => 'adult']);
        }
        if ($paid !== '0') {
            BookingMoney::record($b->fresh(), ['amount' => $paid, 'method' => 'etransfer'], $this->admin, true);
        }
        BookingMoney::sync($b->fresh());

        return $b->fresh();
    }

    private function rows(Booking $b) { return PartnerCommission::where('booking_id', $b->id)->orderBy('id')->get(); }

    public function test_the_most_specific_rule_wins(): void
    {
        PartnerCommissionRule::create(['partner_id' => null, 'min_price' => 70, 'max_price' => 99.99, 'amount_per_passenger' => 6]);
        $b = $this->booking();
        $this->assertSame('6.00', Commissions::rule($b)->amount_per_passenger); // band beats the CAD 5 default

        PartnerCommissionRule::create(['partner_id' => $this->partner->id, 'amount_per_passenger' => 7]);
        $this->assertSame('7.00', Commissions::rule($b)->amount_per_passenger); // the partner's own rate beats all-partner rules

        PartnerCommissionRule::create(['partner_id' => $this->partner->id, 'tour_id' => $this->tour->id, 'amount_per_passenger' => 9]);
        $this->assertSame('9.00', Commissions::rule($b)->amount_per_passenger); // partner + tour is the most specific
    }

    public function test_commission_is_pending_until_confirmed_and_paid_in_full_then_approved_and_paid_once(): void
    {
        $b = $this->booking(2, '80.00');
        $row = $this->rows($b)->sole();
        $this->assertSame(['pending', '10.00', 2], [$row->status, $row->amount, $row->quantity]); // 2 × CAD 5 default

        BookingMoney::record($b, ['amount' => '80.00', 'method' => 'etransfer'], $this->admin, true);
        BookingMoney::sync($b->fresh());
        $this->assertSame('eligible', $row->fresh()->status);

        $this->actingAs($this->admin)->post(route('partners.approve'), ['ids' => [$row->id]])->assertRedirect();
        $this->assertSame('approved', $row->fresh()->status);

        $this->actingAs($this->admin)->post(route('partners.pay', $this->partner), ['ids' => [$row->id], 'paid_on' => now()->toDateString(), 'method' => 'etransfer', 'reference' => 'ET-1'])->assertRedirect();
        $this->assertSame('paid', $row->fresh()->status);
        $this->assertSame('10.00', PartnerPayout::sole()->amount);

        // The same commission cannot be paid twice.
        $this->expectException(ValidationException::class);
        Commissions::pay($this->partner, [$row->id], ['paid_on' => now()->toDateString(), 'method' => 'cash'], $this->admin);
    }

    public function test_complimentary_passengers_do_not_earn_and_the_rate_is_locked(): void
    {
        $b = $this->booking(3, '0');
        BookingMoney::adjust($b, 'complimentary', '80.00', 'Tour leader friend', $b->passengers()->first()->id, $this->admin);
        BookingMoney::sync($b->fresh());
        $row = $this->rows($b)->sole();
        $this->assertSame([2, '10.00'], [$row->quantity, $row->amount]);

        PartnerCommissionRule::whereNull('partner_id')->update(['amount_per_passenger' => 50]); // a later rule change
        BookingMoney::record($b->fresh(), ['amount' => '160.00', 'method' => 'etransfer'], $this->admin, true);
        BookingMoney::sync($b->fresh());
        $this->assertSame(['5.00', '10.00', 'eligible'], [$row->fresh()->rate, $row->fresh()->amount, $row->fresh()->status]);
        $this->assertSame('5.00', $row->fresh()->rule_snapshot['amount_per_passenger']);
    }

    public function test_a_cancellation_reverses_unpaid_commission_and_claws_back_paid_commission(): void
    {
        $unpaid = $this->booking(2, '160.00');
        $unpaid->update(['status' => 'cancelled']);
        BookingMoney::sync($unpaid->fresh());
        $this->assertSame('reversed', $this->rows($unpaid)->sole()->status);

        $paid = $this->booking(2, '160.00', email: 'paid@example.com');
        $row = $this->rows($paid)->sole();
        Commissions::approve(collect([$row]), $this->admin);
        Commissions::pay($this->partner, [$row->id], ['paid_on' => now()->toDateString(), 'method' => 'etransfer'], $this->admin);

        $paid->fresh()->update(['status' => 'cancelled']);
        BookingMoney::sync($paid->fresh());
        $rows = $this->rows($paid);
        $this->assertSame(['paid', '10.00'], [$rows[0]->status, $rows[0]->amount], 'paid history is never rewritten');
        $this->assertSame(['adjustment', 'approved', '-10.00'], [$rows[1]->kind, $rows[1]->status, $rows[1]->amount]);

        // The claw back is taken off the next payout.
        $next = $this->booking(4, '320.00', email: 'next@example.com');
        $new = $this->rows($next)->sole();
        Commissions::approve(collect([$new]), $this->admin);
        $payout = Commissions::pay($this->partner, [$new->id, $rows[1]->id], ['paid_on' => now()->toDateString(), 'method' => 'etransfer'], $this->admin);
        $this->assertSame('10.00', $payout->amount); // 20 − 10
    }

    public function test_fewer_passengers_after_payment_add_a_partial_claw_back(): void
    {
        $b = $this->booking(3, '240.00');
        $row = $this->rows($b)->sole();
        Commissions::approve(collect([$row]), $this->admin);
        Commissions::pay($this->partner, [$row->id], ['paid_on' => now()->toDateString(), 'method' => 'etransfer'], $this->admin);

        $b->passengers()->first()->delete();
        $b->forceFill(['participant_count' => 2])->saveQuietly();
        BookingMoney::sync($b->fresh());
        $claw = $this->rows($b)->last();
        $this->assertSame(['-5.00', -1, 'approved'], [$claw->amount, $claw->quantity, $claw->status]);
    }

    public function test_the_referral_link_brings_bookings_and_the_customer_stays_with_the_partner(): void
    {
        $this->get('/?ref=maria10')->assertOk()->assertCookie(Partners::COOKIE);
        $this->assertSame($this->partner->id, Partners::current()?->id);
        $b = Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'Ref', 'last_name' => 'Guest', 'email' => 'ref@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '80.00', 'deposit_amount' => '0.00']);
        $this->assertSame($this->partner->id, $b->partner_id);
        $this->assertSame($this->partner->id, Customer::find($b->customer_id)->partner_id);

        // A later booking by the same customer, without the link, still counts for the partner.
        $this->flushSession();
        $this->app['request']->cookies->remove(Partners::COOKIE);
        $again = Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'Ref', 'last_name' => 'Guest', 'email' => 'ref@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '80.00', 'deposit_amount' => '0.00']);
        $this->assertSame($this->partner->id, $again->partner_id);
    }

    public function test_a_partner_sees_only_their_own_data_and_nothing_else_in_the_admin(): void
    {
        $other = Partner::create(['code' => 'OTHER20', 'name' => 'Other Agent', 'status' => 'active']);
        $mine = $this->booking(2, '0', email: 'mine@example.com');
        $theirs = $this->booking(2, '0', partner: $other, email: 'theirs@example.com');
        $theirs->forceFill(['first_name' => 'Secret'])->saveQuietly();
        $user = User::factory()->create();
        $user->forceFill(['partner_id' => $this->partner->id])->save();
        $user->assignRole('Referral Partner');

        $this->actingAs($user)->get(route('home'))->assertRedirect(route('partner-portal.index'));
        $this->actingAs($user)->get(route('partner-portal.index'))->assertOk()->assertSee($mine->reference)->assertDontSee($theirs->reference)->assertDontSee('Secret')->assertSee($this->partner->referralUrl());
        foreach ([route('bookings.index'), route('bookings.show', $theirs), route('partners.index'), route('partners.show', $other), route('customers.index'), route('messages.index')] as $url) {
            // Forbidden, or (for another partner's record) not found at all — sprint note 40.
            $this->assertContains($this->actingAs($user)->get($url)->status(), [403, 404], $url);
        }

        $this->actingAs($user)->post(route('partner-portal.link'), ['tour_departure_id' => $this->trip->id])->assertRedirect()->assertSessionHas('new_link');
        $this->assertSame($this->partner->id, \App\Models\RegistrationLink::sole()->partner_id);
    }

    public function test_staff_reassign_a_booking_with_a_reason_and_the_ledger_follows(): void
    {
        $other = Partner::create(['code' => 'OTHER20', 'name' => 'Other Agent', 'status' => 'active']);
        $b = $this->booking(2, '0');
        $this->actingAs($this->admin)->post(route('bookings.partner', $b), ['partner_id' => $other->id])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post(route('bookings.partner', $b), ['partner_id' => $other->id, 'reason' => 'Customer said Other referred them'])->assertRedirect();

        $rows = $this->rows($b);
        $this->assertSame(['reversed', $this->partner->id], [$rows[0]->status, $rows[0]->partner_id]);
        $this->assertSame(['pending', $other->id], [$rows[1]->status, $rows[1]->partner_id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'partner_assigned']);
    }

    public function test_admin_pages_open(): void
    {
        $b = $this->booking(2, '160.00');
        $this->actingAs($this->admin)->get(route('partners.index'))->assertOk()->assertSee('Maria Agent')->assertSee('Default commission');
        $this->actingAs($this->admin)->get(route('partners.show', $this->partner))->assertOk()->assertSee('Copy referral link')->assertSee($b->reference);
        foreach (['bookings', 'rules', 'payouts'] as $tab) {
            $this->actingAs($this->admin)->get(route('partners.show', [$this->partner, 'tab' => $tab]))->assertOk();
        }
        $this->actingAs($this->admin)->get(route('partners.commissions'))->assertOk()->assertSee($b->reference);
        $this->actingAs($this->admin)->get(route('bookings.show', $b))->assertOk()->assertSee('Maria Agent')->assertSee('Change partner');
        $this->actingAs($this->admin)->post(route('partners.store'), ['name' => 'New Agent'])->assertRedirect();
        $this->assertMatchesRegularExpression('/^NEWAGENT\d\d$/', Partner::where('name', 'New Agent')->value('code'));
    }

    public function test_commissions_export_by_tab_or_all(): void
    {
        $this->booking(2, '160.00');                                     // fully paid: eligible
        $this->booking(1, '0', partner: Partner::create(['code' => 'BOB5', 'name' => 'Bob Travel', 'status' => 'active'])); // pending
        $this->actingAs($this->admin);
        $tab = $this->get(route('partners.commissions', ['status' => 'eligible', 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Maria Agent', $tab);
        $this->assertStringNotContainsString('Bob Travel', $tab);
        $all = $this->get(route('partners.commissions', ['status' => 'all', 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Bob Travel', $all);
        $this->assertStringContainsString('MARIA10', $all);
        $this->get(route('partners.commissions', ['status' => 'all']))->assertOk(); // the page itself falls back to a tab
    }
}

