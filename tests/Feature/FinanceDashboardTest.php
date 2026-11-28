<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use App\Support\Finance;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * CRM §21 dashboard, worked by hand. December 2026, "today" Dec 15:
 *  A  left Dec 5:   2 × 120 = 240 booked, 240 paid, 40 refunded → collected 200, outstanding 40; coach 100.
 *  B  leaves Dec 20: 1 × 120 booked, 100 paid → collected 100, outstanding 20.
 *  C  leaves Jan 10 (not a December trip), but its 50 deposit is December cash.
 *  Overhead paid in December: office 30 + ads 20. A 999 expense waiting for approval never counts.
 *
 *  trips: booked 360, outstanding 60, expenses 100, projected 260 (360 − 100)
 *  cash:  received 390 (240 + 100 + 50), refunds 40, net 350
 *  overhead 50, ads 20, realized (A only) 200 − 100 = 100, net profit 100 − 50 = 50
 *  month: cash 350, expenses paid 150
 */
class FinanceDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;
    private Tour $tour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->accountant = User::factory()->create();
        $this->accountant->assignRole('Accountant');
        $this->travelTo(Carbon::parse('2026-12-15 12:00', 'America/Toronto')->utc());
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
    }

    private function trip(string $date): TourDeparture
    {
        return TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => Carbon::parse($date.' 07:30', 'America/Toronto')->utc(), 'price' => 120, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
    }

    private function booking(TourDeparture $trip, int $pax, string $paid): Booking
    {
        $b = Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'G', 'last_name' => uniqid(), 'email' => uniqid().'@example.com', 'phone' => '1', 'participant_count' => $pax, 'currency' => 'CAD', 'total_amount' => number_format(120 * $pax, 2, '.', ''), 'deposit_amount' => '0.00']);
        BookingMoney::record($b->fresh(), ['amount' => $paid, 'method' => 'etransfer'], $this->accountant, true);
        BookingMoney::sync($b->fresh());

        return $b->fresh();
    }

    private function expense(string $amount, string $category, array $extra): void
    {
        Expense::create(array_merge(['spent_on' => '2026-12-10', 'payee' => 'Vendor', 'expense_category_id' => ExpenseCategory::where('key', $category)->value('id'), 'amount' => $amount, 'method' => 'card', 'status' => 'approved'], $extra));
    }

    private function scenario(): void
    {
        $a = $this->trip('2026-12-05');
        $b = $this->trip('2026-12-20');
        $c = $this->trip('2027-01-10');
        $ba = $this->booking($a, 2, '240.00');
        BookingMoney::refund(BookingPayment::where('booking_id', $ba->id)->first(), '40.00', 'etransfer', 'One guest could not come', $this->accountant);
        $this->booking($b, 1, '100.00');
        $this->booking($c, 1, '50.00');
        $this->expense('100.00', 'vehicle', ['scope' => 'departure', 'tour_departure_id' => $a->id]);
        $this->expense('30.00', 'overhead', ['scope' => 'overhead']);
        $this->expense('20.00', 'marketing', ['scope' => 'overhead']);
        $this->expense('999.00', 'fuel', ['scope' => 'overhead', 'status' => 'pending']);
    }

    public function test_december_comes_out_as_worked_by_hand(): void
    {
        $this->scenario();
        $d = Finance::dashboard(['from' => '2026-12-01', 'to' => '2026-12-31']);

        $this->assertSame(2, $d['departures']->count());
        $this->assertSame(['360.00', '60.00', '100.00', '260.00'], [$d['trips']['booked'], $d['trips']['outstanding'], $d['trips']['expenses'], $d['trips']['projected']]);
        $this->assertSame(['390.00', '40.00', '350.00'], [$d['paid'], $d['refunded'], $d['net_collected']]);
        $this->assertSame(['50.00', '20.00', '150.00'], [$d['overhead'], $d['ads'], $d['operating']]);
        $this->assertSame(['100.00', '50.00', 1], [$d['realized'], $d['net_profit'], $d['trips_left']]);
        $this->assertSame([['label' => 'Dec 2026', 'cash' => '350.00', 'expenses' => '150.00']], $d['months']);
    }

    public function test_the_page_filters_and_downloads(): void
    {
        $this->scenario();
        $this->actingAs($this->accountant)->get(route('finance.index'))->assertOk()
            ->assertSeeInOrder(['Gross booking value', money('360'), 'Outstanding receivables', money('60'), 'Projected margin', money('260')])
            ->assertSeeInOrder(['Received', money('390'), 'Refunds', money('40'), 'Net collected', money('350')])
            ->assertSeeInOrder(['Realized trip profit', money('100'), 'Net profit', money('50')]);

        // Another tour: nothing of these trips, and the January trip's deposit is not cash of this tour either.
        $other = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Ottawa', 'slug' => 'ottawa']]);
        $this->actingAs($this->accountant)->get(route('finance.index', ['tour' => $other->id]))->assertOk()->assertSee('No trips leave in this period.');

        $csv = $this->actingAs($this->accountant)->get(route('finance.index', ['export' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString('"Net profit (realized − overhead)",50.00', $csv->streamedContent());
        $this->actingAs($this->accountant)->get(route('finance.index', ['export' => 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->actingAs($this->accountant)->get(route('finance.index', ['export' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->accountant)->get(route('finance.index', ['preset' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-31']))->assertOk()->assertSee('Jan 1, 2027');
    }

    public function test_only_accounting_roles(): void
    {
        foreach (['Sales Manager', 'Content Manager', 'Tour Leader', 'Referral Partner'] as $role) {
            $u = User::factory()->create();
            $u->assignRole($role);
            $this->actingAs($u)->get(route('finance.index'))->assertForbidden();
        }
    }
}
