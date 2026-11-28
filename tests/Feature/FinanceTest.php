<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Partner;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use App\Support\Finance;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §21 accounting: the spec's own illustration, worked by hand, plus approval, sharing and access rules. */
class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;
    private Tour $tour;
    private TourDeparture $trip;
    private TourDeparture $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->accountant = User::factory()->create(['name' => 'Alex Accountant']);
        $this->accountant->assignRole('Accountant');
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now()->addDays(10), 'price' => 120, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $this->other = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now()->addDays(17), 'price' => 120, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
    }

    private function booking(TourDeparture $trip, string $paid, ?Partner $partner = null, int $pax = 1): Booking
    {
        $b = Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'G', 'last_name' => uniqid(), 'email' => uniqid().'@example.com', 'phone' => '1', 'participant_count' => $pax, 'currency' => 'CAD', 'total_amount' => number_format(120 * $pax, 2, '.', ''), 'deposit_amount' => '0.00']);
        if ($partner) {
            $b->forceFill(['partner_id' => $partner->id])->saveQuietly();
        }
        if ($paid !== '0') {
            BookingMoney::record($b->fresh(), ['amount' => $paid, 'method' => 'etransfer'], $this->accountant, true);
        }
        BookingMoney::sync($b->fresh());

        return $b;
    }

    private function expense(string $amount, string $category, array $extra = []): Expense
    {
        return Expense::create(array_merge(['spent_on' => now()->toDateString(), 'payee' => 'Vendor', 'expense_category_id' => ExpenseCategory::where('key', $category)->value('id'), 'scope' => 'departure', 'tour_departure_id' => $this->trip->id, 'amount' => $amount, 'method' => 'card', 'status' => 'approved'], $extra));
    }

    public function test_the_spec_illustration_comes_out_exactly(): void
    {
        // 20 × $120 booked through a partner (CAD 5 default → $100 commission); $2,000 received.
        $partner = Partner::create(['code' => 'AG10', 'name' => 'Agent', 'status' => 'active']);
        for ($i = 0; $i < 16; $i++) {
            $this->booking($this->trip, '120.00', $partner);  // 16 × 120 = 1,920
        }
        $this->booking($this->trip, '80.00', $partner);         // +80 = 2,000
        for ($i = 0; $i < 3; $i++) {
            $this->booking($this->trip, '0', $partner);
        }
        // Expenses $1,450: vehicle 900, food 300, and a $500 admission shared equally with another date (250 here).
        $this->expense('900.00', 'vehicle');
        $this->expense('300.00', 'food');
        $shared = $this->expense('500.00', 'admissions', ['scope' => 'shared', 'tour_departure_id' => null, 'allocation' => 'equal']);
        Finance::saveAllocations($shared, [$this->trip->id, $this->other->id]);
        // Not counted: waiting for approval, and void.
        $this->expense('999.00', 'fuel', ['status' => 'pending']);
        $this->expense('77.00', 'parking', ['status' => 'void']);

        $f = Finance::forDepartures([$this->trip->id])[$this->trip->id];
        $this->assertSame(['2400.00', '2000.00', '400.00', '1450.00', '100.00', '850.00', '450.00', 20],
            [$f['booked'], $f['collected'], $f['outstanding'], $f['expenses'], $f['commissions'], $f['projected'], $f['cash_position'], $f['passengers']]);

        $this->actingAs($this->accountant)->get(route('departures.finance', $this->trip))->assertOk()
            ->assertSeeInOrder(['Booked revenue', money('2400'), 'Cash collected', money('2000'), 'Projected margin', money('850')])
            ->assertSee('Cash position before future collections');
    }

    public function test_cancelled_bookings_do_not_count_as_revenue_but_kept_cash_does(): void
    {
        $b = $this->booking($this->trip, '60.00');
        $b->update(['status' => 'cancelled']);
        BookingMoney::sync($b->fresh());
        $f = Finance::forDepartures([$this->trip->id])[$this->trip->id];
        $this->assertSame(['0.00', '60.00', '0.00'], [$f['booked'], $f['collected'], $f['outstanding']]);
    }

    public function test_a_shared_expense_splits_to_the_cent(): void
    {
        $third = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now()->addDays(24), 'price' => 120, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $equal = Finance::split('100.00', [$this->trip->id, $this->other->id, $third->id], 'equal');
        $this->assertSame(['33.34', '33.33', '33.33'], array_values($equal));

        $this->booking($this->trip, '0', pax: 2);
        $this->booking($this->other, '0', pax: 1);
        $byPax = Finance::split('100.00', [$this->trip->id, $this->other->id, $third->id], 'passengers');
        $this->assertSame(['66.67', '33.33', '0.00'], array_values($byPax));
    }

    public function test_recording_approving_and_voiding_through_the_pages(): void
    {
        $cat = ExpenseCategory::where('key', 'vehicle')->value('id');
        $this->actingAs($this->accountant)->post(route('expenses.store'), ['spent_on' => now()->toDateString(), 'payee' => 'Coach Canada', 'expense_category_id' => $cat, 'scope' => 'departure', 'tour_departure_id' => $this->trip->id, 'amount' => '850.00', 'tax_amount' => '97.79', 'method' => 'card'])->assertRedirect();
        $e = Expense::sole();
        $this->assertSame(['pending', '0.00'], [$e->status, Finance::forDepartures([$this->trip->id])[$this->trip->id]['expenses']]);

        $this->actingAs($this->accountant)->post(route('expenses.approve'), ['ids' => [$e->id]])->assertRedirect();
        $this->assertSame('850.00', Finance::forDepartures([$this->trip->id])[$this->trip->id]['expenses']);
        $this->actingAs($this->accountant)->get(route('expenses.edit', $e))->assertForbidden(); // approved: void, don't edit

        $this->actingAs($this->accountant)->post(route('expenses.void', $e), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->accountant)->post(route('expenses.void', $e), ['reason' => 'Entered twice'])->assertRedirect();
        $this->assertSame(['void', '0.00'], [$e->fresh()->status, Finance::forDepartures([$this->trip->id])[$this->trip->id]['expenses']]);
        $this->assertDatabaseHas('expenses', ['id' => $e->id]); // never deleted

        $this->actingAs($this->accountant)->post(route('expenses.store'), ['spent_on' => now()->toDateString(), 'payee' => 'Bus', 'expense_category_id' => $cat, 'scope' => 'shared', 'shared_departures' => [$this->trip->id], 'amount' => '10', 'method' => 'card'])->assertSessionHasErrors('shared_departures');
        $this->actingAs($this->accountant)->get(route('expenses.index'))->assertOk()->assertSee('Coach Canada');
    }

    public function test_only_accounting_roles_see_money(): void
    {
        foreach (['Sales Manager', 'Content Manager', 'Tour Leader', 'Referral Partner'] as $role) {
            $u = User::factory()->create();
            $u->assignRole($role);
            $this->actingAs($u)->get(route('expenses.index'))->assertForbidden();
            $this->actingAs($u)->get(route('departures.finance', $this->trip))->assertForbidden();
        }
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->actingAs($admin)->get(route('departures.finance', $this->trip))->assertOk();
    }

    public function test_the_accountant_exports_the_filtered_expenses(): void
    {
        $this->expense('850.00', 'vehicle', ['payee' => 'Coach Canada', 'tax_amount' => '97.79']);
        $this->expense('40.00', 'food', ['payee' => 'Tim Hortons', 'status' => 'pending']);
        $csv = $this->actingAs($this->accountant)->get(route('expenses.index', ['payee' => 'Coach', 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Coach Canada', $csv);
        $this->assertStringContainsString('850.00', $csv);
        $this->assertStringContainsString('97.79', $csv);
        $this->assertStringNotContainsString('Tim Hortons', $csv, 'only the filtered rows');
        $this->actingAs($this->accountant)->get(route('expenses.index', ['export' => 'xlsx']))->assertOk()->assertHeader('content-disposition');
        $this->actingAs($this->accountant)->get(route('expenses.index', ['export' => 'pdf']))->assertNotFound();
        $this->assertDatabaseHas('activity_logs', ['action' => 'expenses_exported']);
    }
}

