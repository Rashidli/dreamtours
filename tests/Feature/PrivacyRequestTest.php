<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Customer;
use App\Models\Message;
use App\Models\PrivacyRequest;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §24: data access / correction / deletion requests with an admin workflow. */
class PrivacyRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Customer $customer;
    private Booking $booking;
    private TourDeparture $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));
        $this->admin->givePermissionTo('manage-privacy-requests');
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now('America/Toronto')->subMonth()->format('Y-m-d H:i:s'), 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $this->customer = Customer::create(['first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com', 'phone' => '416-555-0101', 'date_of_birth' => '1990-05-01']);
        $this->booking = Booking::create(['customer_id' => $this->customer->id, 'tour_id' => $tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com', 'phone' => '416-555-0101', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '100.00', 'deposit_amount' => '0.00', 'food_allergies' => 'peanuts']);
        DB::table('bookings')->where('id', $this->booking->id)->update(['amount_paid' => '100.00', 'outstanding_amount' => '0.00', 'payment_status' => 'paid']);
        BookingPassenger::create(['booking_id' => $this->booking->id, 'first_name' => 'Ana', 'last_name' => 'Lopez', 'phone' => '416-555-0101']);
        DB::table('booking_payments')->insert(['receipt_number' => 'R-1', 'booking_id' => $this->booking->id, 'kind' => 'payment', 'amount' => '100.00', 'currency' => 'CAD', 'method' => 'cash', 'paid_on' => '2026-10-01', 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        Message::create(['channel' => 'email', 'source' => 'manual', 'recipient' => 'ana@example.com', 'recipient_name' => 'Ana Lopez', 'customer_id' => $this->customer->id, 'booking_id' => $this->booking->id, 'subject' => 'Your trip', 'body' => 'Hi Ana', 'status' => 'logged']);
    }

    public function test_the_website_form_creates_a_request_with_a_30_day_deadline_an_alert_and_an_acknowledgement(): void
    {
        $this->get(route('front.privacy-request'))->assertOk()->assertSee('Your personal data');
        $this->post(route('front.privacy-request.store'), ['type' => 'correction', 'name' => 'Ana', 'email' => 'ana@example.com'])->assertSessionHasErrors('details');
        $this->post(route('front.privacy-request.store'), ['type' => 'deletion', 'name' => 'Ana Lopez', 'email' => 'ana@example.com'])->assertRedirect(route('front.privacy-request'));
        $pr = PrivacyRequest::sole();
        $this->assertSame(['deletion', 'new', 'website'], [$pr->type, $pr->status, $pr->source]);
        $this->assertSame(now('America/Toronto')->addDays(30)->toDateString(), $pr->due_on->toDateString());
        $this->assertDatabaseHas('staff_alerts', ['type' => 'privacy_request']);
        $this->assertDatabaseHas('messages', ['source' => 'privacy_request', 'recipient' => 'ana@example.com']);

        // A bot filling the hidden field creates nothing.
        $this->post(route('front.privacy-request.store'), ['type' => 'access', 'name' => 'x', 'email' => 'x@example.com', 'website' => 'spam']);
        $this->assertSame(1, PrivacyRequest::count());
    }

    public function test_access_needs_identity_check_then_exports_everything_held(): void
    {
        $pr = PrivacyRequest::create(['type' => 'access', 'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'source' => 'website']);
        $this->actingAs($this->admin)->get(route('privacy-requests.index'))->assertOk()->assertSee($pr->reference)->assertSee('Ana Lopez · ana@example.com');
        $this->post(route('privacy-requests.link', $pr), ['customer_id' => $this->customer->id]);
        $this->get(route('privacy-requests.export', $pr))->assertStatus(422); // identity not checked yet

        $this->post(route('privacy-requests.verify', $pr), ['verification_note' => ''])->assertSessionHasErrors('verification_note');
        $this->post(route('privacy-requests.verify', $pr), ['verification_note' => 'Called phone on file'])->assertRedirect();
        $json = $this->get(route('privacy-requests.export', $pr))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->assertSame('ana@example.com', $json['customer']['email']);
        $this->assertSame('peanuts', $json['bookings'][0]['food_allergies']);
        $this->assertCount(1, $json['payments']);
        $this->assertSame('Hi Ana', $json['messages_sent_to_you'][0]['body']);
        $this->assertArrayNotHasKey('internal_notes', $json['bookings'][0]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'privacy_data_exported']);

        $this->post(route('privacy-requests.close', $pr), ['status' => 'completed', 'outcome' => 'Sent by email'])->assertRedirect();
        $this->assertSame('completed', $pr->fresh()->status);
    }

    public function test_deletion_erases_personal_details_but_keeps_the_money(): void
    {
        $pr = PrivacyRequest::create(['type' => 'deletion', 'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'source' => 'website', 'customer_id' => $this->customer->id]);
        $this->actingAs($this->admin);
        $this->post(route('privacy-requests.verify', $pr), ['verification_note' => 'Confirmed booking reference by phone']);
        $this->post(route('privacy-requests.erase', $pr), ['confirm' => 'delete'])->assertSessionHasErrors('confirm');
        $this->post(route('privacy-requests.erase', $pr), ['confirm' => 'DELETE'])->assertRedirect()->assertSessionHasNoErrors();

        $c = $this->customer->fresh();
        $this->assertNotNull($c->anonymized_at);
        $this->assertSame(['Deleted', null, null, null], [$c->first_name, $c->email, $c->phone, $c->date_of_birth]);
        $b = $this->booking->fresh();
        $this->assertSame(['Deleted', '', null], [$b->first_name, $b->email, $b->food_allergies]);
        $this->assertSame(['100.00', '100.00'], [(string) $b->total_amount, (string) $b->amount_paid], 'amounts stay');
        $this->assertSame($this->booking->reference, $b->reference);
        $this->assertSame('100.00', (string) DB::table('booking_payments')->where('booking_id', $b->id)->value('amount'), 'payments stay');
        $this->assertSame('Passenger', BookingPassenger::where('booking_id', $b->id)->value('first_name'));
        $this->assertSame('[removed]', Message::where('booking_id', $b->id)->value('body'));
        $this->assertDatabaseMissing('activity_logs', ['subject_label' => 'Ana Lopez']);
        $this->assertSame('completed', $pr->fresh()->status);
        $this->assertStringContainsString('Amounts and receipts kept', $pr->fresh()->outcome);
        $this->assertStringNotContainsString('ana@example.com', json_encode(\App\Support\Privacy::export($c)));
    }

    public function test_deletion_waits_for_a_trip_still_to_come_or_money_owed(): void
    {
        $this->trip->update(['departs_at' => now('America/Toronto')->addWeek()->format('Y-m-d H:i:s')]);
        DB::table('bookings')->where('id', $this->booking->id)->update(['outstanding_amount' => '40.00']);
        $pr = PrivacyRequest::create(['type' => 'deletion', 'name' => 'Ana', 'email' => 'ana@example.com', 'source' => 'staff', 'customer_id' => $this->customer->id]);
        $this->actingAs($this->admin);
        $this->post(route('privacy-requests.verify', $pr), ['verification_note' => 'In person, ID seen']);
        $this->get(route('privacy-requests.index'))->assertSee('Cannot erase yet.')->assertSee('has not happened yet');
        $this->post(route('privacy-requests.erase', $pr), ['confirm' => 'DELETE'])->assertSessionHasErrors('confirm');
        $this->assertNull($this->customer->fresh()->anonymized_at);
        $this->assertSame('ana@example.com', $this->customer->fresh()->email);
    }

    public function test_only_permitted_staff_see_requests(): void
    {
        $leader = User::factory()->create();
        $leader->assignRole('Tour Leader');
        $this->actingAs($leader)->get(route('privacy-requests.index'))->assertForbidden();
    }
}
