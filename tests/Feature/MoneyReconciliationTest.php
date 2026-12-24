<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingAdjustment;
use App\Models\BookingPayment;
use App\Models\Customer;
use App\Models\Destination;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerCommissionRule;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\TourDeparturePrice;
use App\Models\User;
use App\Support\BookingMoney;
use App\Support\DashboardStudio\Metrics;
use App\Support\Finance;
use App\Support\InstalmentPlan;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * One customer's money must read the same everywhere: the booking, the customer's page, Payments & balances,
 * the trip's finance page, the finance dashboard and the home dashboard. Amounts are worked out by hand.
 */
class MoneyReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Tour $tour;
    private TourDeparture $a;
    private TourDeparture $b;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Cache::flush();
        $this->clock('2026-12-10 12:00');
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jenn Manager']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->tour = $this->tour('Niagara Falls');
        $this->tour->forceFill(['deposit_per_person' => 50])->save();
        $this->a = $this->date($this->tour, '2027-01-19 08:00', ['adult' => '200.50', 'child' => '120.00']);
        $this->b = $this->date($this->tour, '2027-04-20 08:00', ['adult' => '230.00', 'child' => '130.00']);
    }

    private function clock(string $toronto): void
    {
        $this->travelTo(Carbon::parse($toronto, 'America/Toronto')->utc());
    }

    private function tour(string $name): Tour
    {
        return Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => $name, 'slug' => str($name)->slug().'-'.uniqid()]]);
    }

    private function date(Tour $tour, string $at, array $fares): TourDeparture
    {
        $d = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => $at.':00', 'price' => $fares['adult'], 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        foreach (array_keys($fares) as $i => $code) {
            TourDeparturePrice::create(['tour_departure_id' => $d->id, 'code' => $code, 'price' => $fares[$code], 'sort_order' => $i]);
        }

        return $d;
    }

    /** Booked by staff through the real form. $people: first name => fare. */
    private function book(array $people, ?TourDeparture $on = null, string $email = 'maria@example.com', string $status = 'confirmed'): Booking
    {
        $this->actingAs($this->admin)->post(route('bookings.store'), [
            'first_name' => 'Maria', 'last_name' => 'Lopez', 'email' => $email, 'phone' => '416-555-'.substr((string) (10000 + crc32($email) % 9999), -4),
            'tour_departure_id' => ($on ?? $this->a)->id, 'status' => $status,
            'passengers' => collect($people)->map(fn ($fare, $name) => ['first_name' => $name, 'last_name' => 'Lopez', 'fare' => $fare])->values()->all(),
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Booking::latest('id')->firstOrFail();
    }

    private function pay(Booking $b, string $amount, string $status = 'confirmed'): BookingPayment
    {
        $this->actingAs($this->admin)->post(route('booking-payments.store', $b), ['amount' => $amount, 'method' => 'etransfer', 'paid_on' => now('America/Toronto')->toDateString(), 'status' => $status])->assertSessionHasNoErrors();

        return BookingPayment::latest('id')->firstOrFail();
    }

    private function passenger(Booking $b, string $name) { return $b->passengers()->where('first_name', $name)->firstOrFail(); }

    private function partner(): Partner
    {
        $partner = Partner::create(['code' => 'MARIA10', 'name' => 'Maria Agent', 'status' => 'active']);
        PartnerCommissionRule::create(['kind' => 'rate', 'partner_id' => $partner->id, 'amount_per_passenger' => '10.00', 'is_active' => true]);

        return $partner;
    }

    private function widgets(array $keys, array $filters = []): array
    {
        Cache::flush();
        $r = $this->actingAs($this->admin)->postJson(route('dashboard-studio.query'), ['widgets' => array_map(fn ($k) => ['ref' => $k, 'type_key' => $k] + ($filters ? ['filters' => $filters] : []), $keys), 'global' => ['date_range' => 'all_time']])->assertOk()->json('results');

        return array_map(fn ($w) => number_format((float) $w['value'], 2, '.', ''), $r);
    }

    /** The same three figures on every screen. $due: owed after discounts, $net: collected less refunds, $owes: still to pay. */
    private function assertEverywhere(string $step, string $due, string $net, string $owes, string $pending = '0.00'): void
    {
        foreach (Booking::all() as $b) {
            $s = BookingMoney::summary($b);
            $this->assertSame([$s['net'], $s['outstanding'], $s['pending'], $s['refunds']], [(string) $b->amount_paid, (string) $b->outstanding_amount, (string) $b->pending_amount, (string) $b->refunded_amount], "$step: stored columns = ledger");
        }
        $live = Booking::where('status', '!=', 'cancelled')->sole();
        $s = BookingMoney::summary($live);
        $this->assertSame([$due, $net, $owes, $pending], [$s['due'], $s['net'], $s['outstanding'], $s['pending']], "$step: booking");

        $customer = Customer::query()->select('customers.*')->withStats()->findOrFail($live->customer_id);
        $this->assertSame([$net, $owes], [number_format((float) $customer->total_paid, 2, '.', ''), number_format((float) $customer->outstanding, 2, '.', '')], "$step: customer");
        $this->actingAs($this->admin)->get(route('customers.show', $customer))->assertOk()->assertSeeInOrder(['Lifetime spend', money($net), 'Outstanding', money($owes)], false);

        $owing = $this->get(route('payments.index', ['tab' => 'outstanding']))->assertOk()->viewData('totals');
        $this->assertSame($owes, number_format((float) $owing->outstanding, 2, '.', ''), "$step: balances report");
        $ledger = $this->get(route('payments.index', ['tab' => 'ledger', 'from' => '2026-01-01', 'to' => '2027-12-31']))->assertOk()->viewData('totals');
        $this->assertSame([$net, $pending], [$ledger['net'], number_format((float) $ledger['pending'], 2, '.', '')], "$step: payment ledger");

        $trip = $this->get(route('departures.finance', $this->a))->assertOk()->viewData('f');
        $this->assertSame([$due, $net, $owes], [$trip['booked'], $trip['collected'], $trip['outstanding']], "$step: trip finance");
        $fin = $this->get(route('finance.index', ['from' => '2026-12-01', 'to' => '2027-01-31']))->assertOk();
        $this->assertSame([$due, $owes, $net], [$fin->viewData('trips')['booked'], $fin->viewData('trips')['outstanding'], $fin->viewData('net_collected')], "$step: finance dashboard");

        $w = $this->widgets(['fin_total_sales_value', 'fin_payments_received', 'fin_refunds_issued', 'fin_outstanding_balances']);
        $this->assertSame([$due, $net, $owes], [$w['fin_total_sales_value'], bcsub($w['fin_payments_received'], $w['fin_refunds_issued'], 2), $w['fin_outstanding_balances']], "$step: home dashboard");
    }

    public function test_one_customers_journey_reads_the_same_on_every_screen(): void
    {
        $partner = $this->partner();
        Customer::create(['first_name' => 'Maria', 'last_name' => 'Lopez', 'email' => 'maria@example.com'])->forceFill(['partner_id' => $partner->id])->save();

        $b = $this->book(['Maria' => 'adult', 'Ana' => 'adult', 'Leo' => 'child']); // 200.50 + 200.50 + 120 = 521
        $this->assertSame('150.00', (string) $b->deposit_amount);
        $this->assertEverywhere('booked', '521.00', '0.00', '521.00');

        $deposit = $this->pay($b, '150.00', 'pending');
        $this->assertEverywhere('deposit waiting', '521.00', '0.00', '521.00', '150.00');
        $this->post(route('booking-payments.confirm', [$b, $deposit]))->assertSessionHasNoErrors();
        $this->assertEverywhere('deposit confirmed', '521.00', '150.00', '371.00');
        $this->assertSame('deposit_paid', $b->fresh()->payment_status);

        $this->post(route('booking-adjustments.store', $b), ['kind' => 'discount', 'amount' => '21.00', 'reason' => 'Returning guest'])->assertSessionHasNoErrors();
        $this->assertEverywhere('discount', '500.00', '150.00', '350.00');

        $this->post(route('booking-passengers.cancel', [$b, $this->passenger($b, 'Ana')]), ['reason' => 'Ill'])->assertSessionHasNoErrors();
        $this->assertEverywhere('one passenger cancelled', '299.50', '150.00', '149.50'); // 521 − 200.50 − 21

        $this->pay($b, '200.00');
        $this->assertEverywhere('overpaid', '299.50', '350.00', '0.00');
        $this->assertSame('50.50', BookingMoney::summary($b->fresh())['credit']);

        $this->post(route('booking-payments.refund', [$b, BookingPayment::latest('id')->first()]), ['amount' => '50.50', 'method' => 'etransfer', 'reason' => 'Overpaid'])->assertSessionHasNoErrors();
        $this->assertEverywhere('refunded', '299.50', '299.50', '0.00');
        $this->assertSame('paid', $b->fresh()->payment_status);
        $c = PartnerCommission::where('booking_id', $b->id)->where('status', '!=', 'reversed')->sole();
        $this->assertSame(['20.00', 2, 'eligible'], [$c->amount, $c->quantity, $c->status], 'two guests still travelling');

        Expense::create(['spent_on' => '2026-12-10', 'payee' => 'Coach', 'expense_category_id' => ExpenseCategory::where('key', 'vehicle')->value('id'), 'amount' => '100.00', 'method' => 'card', 'status' => 'approved', 'scope' => 'departure', 'tour_departure_id' => $this->a->id]);
        $trip = Finance::forDepartures([$this->a->id])[$this->a->id];
        $this->assertSame(['100.00', '20.00', '179.50', '179.50'], [$trip['expenses'], $trip['commissions'], $trip['projected'], $trip['cash_position']]);

        $this->clock('2027-01-25 12:00'); // the trip has run
        $this->assertSame('179.50', Finance::dashboard(['from' => '2027-01-01', 'to' => '2027-01-31'])['net_profit']);
        $this->assertSame('179.50', $this->widgets(['fin_net_profit'], ['tour' => $this->tour->id])['fin_net_profit']);
        $this->assertEverywhere('after the trip', '299.50', '299.50', '0.00');
    }

    public function test_cancelling_and_reopening_a_booking_keeps_its_cash(): void
    {
        $b = $this->book(['Maria' => 'adult']);
        $this->pay($b, '80.00');
        $this->put(route('bookings.update', $b), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertSame(['0.00', '80.00', '80.00'], [(string) $b->fresh()->outstanding_amount, (string) $b->fresh()->amount_paid, BookingMoney::summary($b->fresh())['credit']]);
        $trip = Finance::forDepartures([$this->a->id])[$this->a->id];
        $this->assertSame(['0.00', '80.00', '0.00'], [$trip['booked'], $trip['collected'], $trip['outstanding']]);
        $this->put(route('bookings.update', $b), ['status' => 'confirmed'])->assertSessionHasNoErrors();
        $this->assertEverywhere('reopened', '200.50', '80.00', '120.50');
    }

    public function test_the_finance_destination_filter_covers_cash_as_well_as_trips(): void
    {
        [$north, $south] = array_map(fn ($n) => Destination::create(['type' => 'city', 'is_active' => true, 'en' => ['name' => $n, 'slug' => strtolower($n)]]), ['North', 'South']);
        $this->tour->forceFill(['destination_id' => $north->id])->save();
        $other = $this->tour('Ottawa');
        $other->forceFill(['destination_id' => $south->id])->save();
        $this->pay($this->book(['Maria' => 'adult']), '100.00');
        $this->pay($this->book(['Sam' => 'adult'], $this->date($other, '2027-01-20 08:00', ['adult' => '90.00']), 'sam@example.com'), '90.00');

        $d = Finance::dashboard(['from' => '2026-12-01', 'to' => '2027-01-31', 'destination' => $north->id]);
        $this->assertSame(['200.50', '100.00', '100.00'], [$d['trips']['booked'], $d['trips']['collected'], $d['paid']]);
        $this->assertSame('100.00', $d['months'][0]['cash']);
    }

    /** What is still to come on an instalment plan always adds up to what the booking owes. */
    public function test_an_instalment_plan_follows_discounts_and_price_changes(): void
    {
        $this->tour->forceFill(['instalments_enabled' => true])->save();
        $b = $this->book(['Maria' => 'adult', 'Ana' => 'adult'], $this->b); // 460, deposit 100
        $plan = InstalmentPlan::make($this->tour->fresh(), $this->b, '460.00', '100.00');
        $this->assertSame(['90.00', '90.00', '90.00', '90.00'], array_column($plan['items'], 'amount')); // Jan 10, Feb 10, Mar 10, Apr 10
        $b->forceFill(['payment_plan' => $plan])->save();
        $this->pay($b, '100.00');
        $sum = fn () => (function ($s) { return number_format($s['overdue'] + array_sum(array_column($s['due'], 1)), 2, '.', ''); })(Metrics::schedule($b->fresh(), '2026-12-10'));

        $this->assertSame('360.00', $sum());
        BookingMoney::adjust($b->fresh(), 'discount', '60.00', 'Promo', null, $this->admin);
        $this->assertSame(['300.00', '300.00'], [(string) $b->fresh()->outstanding_amount, $sum()], 'after a discount');
        $this->put(route('bookings.update', $b), ['status' => 'confirmed', 'total_amount' => '500.00'])->assertSessionHasNoErrors();
        $this->assertSame(['340.00', '340.00'], [(string) $b->fresh()->outstanding_amount, $sum()], 'after a higher price');
        $this->post(route('booking-passengers.cancel', [$b, $this->passenger($b, 'Ana')]), ['reason' => 'Ill'])->assertSessionHasNoErrors();
        $this->assertSame(['110.00', '110.00'], [(string) $b->fresh()->outstanding_amount, $sum()], 'after a passenger cancelled');
    }

    public function test_an_instalment_plan_follows_the_booking_to_its_new_date(): void
    {
        $this->tour->forceFill(['instalments_enabled' => true])->save();
        $b = $this->book(['Maria' => 'adult']); // Jan 19, 200.50, deposit 50
        $b->forceFill(['payment_plan' => InstalmentPlan::make($this->tour->fresh(), $this->a, '200.50', '50.00')])->save();
        $this->pay($b, '50.00');
        $this->post(route('booking-passengers.move', [$b, $this->passenger($b, 'Maria')]), ['tour_departure_id' => $this->b->id, 'reason' => 'Rescheduled'])->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame(['230.00', '180.00', '2027-04-13'], [(string) $b->total_amount, (string) $b->outstanding_amount, $b->balance_due_date->toDateString()]);
        $s = Metrics::schedule($b, '2027-01-20'); // the old plan ended Jan 12; the new one: Jan 10, Feb 10, Mar 10, Apr 10
        $this->assertSame('2027-04-13', $b->payment_plan['final_due_date']);
        $this->assertEqualsWithDelta(180.00, $s['overdue'] + array_sum(array_column($s['due'], 1)), 0.001);
        $this->assertLessThan(180.0, $s['overdue'], 'instalments of the new date are not all overdue');
    }

    public function test_the_deposit_follows_the_number_of_guests(): void
    {
        $b = $this->book(['Maria' => 'adult', 'Ana' => 'adult', 'Leo' => 'child']);
        $this->assertSame('150.00', (string) $b->deposit_amount);
        $this->post(route('booking-passengers.move', [$b, $this->passenger($b, 'Leo')]), ['tour_departure_id' => $this->b->id, 'reason' => 'School'])->assertSessionHasNoErrors();
        $new = Booking::where('split_from_booking_id', $b->id)->sole();
        $this->assertSame(['100.00', '50.00'], [(string) $b->fresh()->deposit_amount, (string) $new->deposit_amount], '50 per person, as on the tour');
    }

    /** A free seat or discount given to one passenger goes with them; the family still owes its own fares. */
    public function test_a_passengers_own_discount_moves_with_them(): void
    {
        $b = $this->book(['Maria' => 'adult', 'Leo' => 'child']); // 320.50
        $leo = $this->passenger($b, 'Leo');
        $this->post(route('booking-adjustments.store', $b), ['kind' => 'complimentary', 'amount' => '120.00', 'reason' => 'Prize', 'booking_passenger_id' => $leo->id])->assertSessionHasNoErrors();
        $this->assertSame('200.50', (string) $b->fresh()->outstanding_amount);
        $this->post(route('booking-passengers.move', [$b, $leo]), ['tour_departure_id' => $this->b->id, 'reason' => 'School'])->assertSessionHasNoErrors();
        $new = Booking::where('split_from_booking_id', $b->id)->sole();
        $this->assertSame(['200.50', '10.00'], [(string) $b->fresh()->outstanding_amount, (string) $new->outstanding_amount], '130 on the new date less the 120 prize');
        $this->assertSame($new->id, BookingAdjustment::sole()->booking_id);
    }

    public function test_a_discount_larger_than_the_price_never_makes_sales_negative(): void
    {
        $b = $this->book(['Maria' => 'adult', 'Leo' => 'child']);
        $this->post(route('booking-adjustments.store', $b), ['kind' => 'discount', 'amount' => '250.00', 'reason' => 'Goodwill'])->assertSessionHasNoErrors();
        $this->post(route('booking-passengers.cancel', [$b, $this->passenger($b, 'Leo')]), ['reason' => 'Ill'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', BookingMoney::summary($b->fresh())['due']);
        $this->assertSame('0.00', Finance::forDepartures([$this->a->id])[$this->a->id]['booked']);
        $this->assertSame('0.00', $this->widgets(['fin_total_sales_value'])['fin_total_sales_value']);
    }

    public function test_volume_bonuses_and_commissions_are_costs_of_their_trip(): void
    {
        $partner = $this->partner();
        PartnerCommissionRule::create(['kind' => 'booster', 'partner_id' => $partner->id, 'min_passengers' => 2, 'amount_per_passenger' => '3.00', 'is_active' => true]);
        $b = $this->book(['Maria' => 'adult', 'Ana' => 'adult']);
        \App\Support\Commissions::assign($b, $partner, $this->admin, 'Referred');
        $this->pay($b->fresh(), '401.00');
        $this->assertSame('26.00', bcadd((string) PartnerCommission::where('status', '!=', 'reversed')->sum('amount'), '0', 2), '2 × 10 commission + 2 × 3 bonus');
        $this->assertSame(['26.00', '375.00'], array_values(array_intersect_key(Finance::forDepartures([$this->a->id])[$this->a->id], ['commissions' => 1, 'projected' => 1])));
        $this->assertSame('26.00', $this->widgets(['fin_partner_commissions'], ['tour' => $this->tour->id])['fin_partner_commissions'], 'dashboard, one tour');
        $page = $this->get(route('departures.finance', $this->a))->assertOk();
        $this->assertSame('26.00', bcadd((string) $page->viewData('commissions')->sum('amount'), '0', 2), 'the list adds up to the total');
    }

    public function test_moving_a_booking_takes_its_bonus_off_the_old_date(): void
    {
        $partner = $this->partner();
        PartnerCommissionRule::create(['kind' => 'booster', 'partner_id' => $partner->id, 'min_passengers' => 1, 'amount_per_passenger' => '3.00', 'is_active' => true]);
        $b = $this->book(['Maria' => 'adult']);
        \App\Support\Commissions::assign($b, $partner, $this->admin, 'Referred');
        $this->pay($b->fresh(), '230.00');
        $this->post(route('booking-passengers.move', [$b, $this->passenger($b, 'Maria')]), ['tour_departure_id' => $this->b->id, 'reason' => 'Rescheduled'])->assertSessionHasNoErrors();
        $bonus = PartnerCommission::where('kind', 'bonus')->where('status', '!=', 'reversed')->get();
        $this->assertSame([[$this->b->id, '3.00']], $bonus->map(fn ($r) => [$r->tour_departure_id, $r->amount])->all(), 'one bonus, on the new date');
    }

    public function test_a_split_booking_stays_with_the_partner_who_brought_it(): void
    {
        $partner = $this->partner();
        $b = $this->book(['Maria' => 'adult', 'Ana' => 'adult']);
        \App\Support\Commissions::assign($b, $partner, $this->admin, 'Referred');
        Customer::whereKey($b->customer_id)->update(['partner_id' => null]); // the credit is on the booking, not the customer
        $this->post(route('booking-passengers.move', [$b, $this->passenger($b, 'Ana')]), ['tour_departure_id' => $this->b->id, 'reason' => 'Work'])->assertSessionHasNoErrors();
        $this->assertSame($partner->id, Booking::where('split_from_booking_id', $b->id)->sole()->partner_id);
        $this->assertSame('20.00', bcadd((string) PartnerCommission::where('status', '!=', 'reversed')->sum('amount'), '0', 2));
    }

    public function test_removing_a_passenger_from_the_details_form_lowers_the_commission(): void
    {
        $partner = $this->partner();
        $b = $this->book(['Maria' => 'adult', 'Ana' => 'adult']);
        \App\Support\Commissions::assign($b, $partner, $this->admin, 'Referred');
        [$maria, $ana] = [$this->passenger($b, 'Maria'), $this->passenger($b, 'Ana')];
        $this->put(route('bookings.details', $b), ['first_name' => 'Maria', 'last_name' => 'Lopez', 'email' => 'maria@example.com', 'phone' => '416-555-0101', 'passengers' => [
            $maria->id => ['first_name' => 'Maria', 'last_name' => 'Lopez'], $ana->id => ['first_name' => 'Ana', 'last_name' => 'Lopez', 'remove' => 1],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['10.00', 1], [PartnerCommission::where('status', '!=', 'reversed')->sole()->amount, (int) $b->fresh()->participant_count]);
    }

    /** 9 pm on Dec 31 in Toronto is already Jan 1 in UTC. */
    public function test_evening_money_is_dated_and_judged_by_the_toronto_day(): void
    {
        $b = $this->book(['Maria' => 'adult']);
        $this->clock('2026-12-31 21:00');
        $p = BookingMoney::record($b, ['amount' => '100.00', 'method' => 'cash'], $this->admin, true);
        $refund = BookingMoney::refund($p, '40.00', 'cash', 'Change', $this->admin);
        $this->assertSame(['2026-12-31', '2026-12-31'], [$p->paid_on->toDateString(), $refund->paid_on->toDateString()]);
        $this->assertStringStartsWith('R-2026-', $p->receipt_number);
        $d = Finance::dashboard(['from' => '2026-12-01', 'to' => '2026-12-31']);
        $this->assertSame(['100.00', '40.00'], [$d['paid'], $d['refunded']]);

        $b->fresh()->update(['balance_due_date' => '2026-12-31']);
        $this->assertFalse(BookingMoney::summary($b->fresh())['overdue'], 'due today is not overdue yet');
        $this->clock('2027-01-01 00:30');
        $this->assertTrue(BookingMoney::summary($b->fresh())['overdue']);
    }

    public function test_the_trip_date_filter_uses_the_trips_own_calendar_day(): void
    {
        $early = $this->date($this->tour, '2027-01-20 03:00', ['adult' => '90.00']);
        $this->book(['Maria' => 'adult']);                                 // Jan 19
        $this->book(['Sam' => 'adult'], $early, 'sam@example.com');        // Jan 20, 3 am
        $day = fn ($d) => number_format((float) $this->get(route('payments.index', ['tab' => 'outstanding', 'trip_from' => $d, 'trip_to' => $d]))->assertOk()->viewData('totals')->outstanding, 2, '.', '');
        $this->assertSame(['200.50', '90.00'], [$day('2027-01-19'), $day('2027-01-20')]);
    }

    public function test_a_booking_with_payments_cannot_be_deleted_and_says_why(): void
    {
        $b = $this->book(['Maria' => 'adult']);
        $this->pay($b, '50.00');
        $this->from(route('bookings.index'))->delete(route('bookings.destroy', $b))->assertRedirect(route('bookings.index'))->assertSessionHasErrors();
        $this->assertTrue(Booking::whereKey($b->id)->exists());
        $this->assertSame(1, BookingPayment::count());
    }

    /** Browser test report 2026-12-24: the dashboard kept old amounts for up to 45 seconds after a change. */
    public function test_the_dashboard_shows_a_money_change_at_once(): void
    {
        $b = $this->book(['Maria' => 'adult']);
        Cache::flush();
        $read = fn () => array_map(fn ($w) => number_format((float) $w['value'], 2, '.', ''), $this->postJson(route('dashboard-studio.query'), ['widgets' => array_map(fn ($k) => ['ref' => $k, 'type_key' => $k], ['fin_total_sales_value', 'fin_payments_received', 'fin_outstanding_balances', 'fin_total_expenses']), 'global' => ['date_range' => 'all_time']])->assertOk()->json('results'));
        $this->assertSame(['200.50', '0.00', '200.50', '0.00'], array_values($read()));
        $this->post(route('booking-adjustments.store', $b), ['kind' => 'discount', 'amount' => '20.50', 'reason' => 'Promo']);
        $this->assertSame(['180.00', '0.00', '180.00', '0.00'], array_values($read()), 'discount');
        $this->pay($b, '100.00');
        Expense::create(['spent_on' => '2026-12-10', 'payee' => 'Coach', 'expense_category_id' => ExpenseCategory::where('key', 'vehicle')->value('id'), 'amount' => '30.00', 'method' => 'card', 'status' => 'approved', 'scope' => 'overhead']);
        $this->assertSame(['180.00', '100.00', '80.00', '30.00'], array_values($read()), 'payment and expense');
    }

    public function test_the_customer_page_shows_credit_beside_what_is_owed(): void
    {
        $b = $this->book(['Maria' => 'adult', 'Leo' => 'child']);
        $this->pay($b, '320.50');
        $this->post(route('booking-passengers.move', [$b, $this->passenger($b, 'Leo')]), ['tour_departure_id' => $this->b->id, 'reason' => 'School'])->assertSessionHasNoErrors();
        $this->get(route('customers.show', $b->customer_id))->assertOk()
            ->assertSeeInOrder(['Outstanding', 'CA$130', 'CA$120 credit', 'Credit CA$120', $b->reference, 'settle this before collecting more', 'Collect CA$130'], false);
    }

    public function test_the_booking_history_lists_payments_and_discounts_in_toronto_time(): void
    {
        $b = $this->book(['Maria' => 'adult']);
        $this->post(route('booking-adjustments.store', $b), ['kind' => 'discount', 'amount' => '20.50', 'reason' => 'Promo']);
        $this->pay($b, '100.00');
        $page = $this->get(route('bookings.show', $b))->assertOk()->assertSee('submitted Dec 10, 2026 12:00 PM')->assertDontSee('5:00 PM');
        $labels = $page->viewData('activity')->pluck('subject_label')->implode('|');
        $this->assertStringContainsString('Payment R-2026-00001', $labels);
        $this->assertStringContainsString('Discount', $labels);
        $this->get(route('departures.finance', $this->a))->assertOk()->assertSee('1 passenger in 1 booking')->assertDontSee('1 passengers');
    }

    public function test_confirming_the_same_payment_twice_counts_once(): void
    {
        $b = $this->book(['Maria' => 'adult']);
        $p = $this->pay($b, '50.00', 'pending');
        $stale = BookingPayment::find($p->id); // a second tab, opened before the first click
        BookingMoney::confirm($p, $this->admin);
        $receipt = $p->fresh()->receipt_number;
        try {
            BookingMoney::confirm($stale, $this->admin);
            $this->fail('the second confirmation must be refused');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame([$receipt, '50.00'], [$p->fresh()->receipt_number, (string) $b->fresh()->amount_paid]);
    }
}
