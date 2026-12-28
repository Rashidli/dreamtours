<?php

namespace Tests\Feature;

use App\Jobs\SendMessage;
use App\Mail\TemplatedMessage;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Setting;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use App\Support\Messages;
use App\Support\Privacy;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Invoices: amounts from the ledger, a frozen copy per invoice, an editable template, PDF by email. */
class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->actingAs($this->admin);
    }

    private function booking(string $price = '270.00', string $departs = '+30 days', string $email = 'maria@example.com'): Booking
    {
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara', 'slug' => 'n-'.uniqid()]]);
        $departure = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now()->modify($departs)->setTime(8, 0), 'price' => 105, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $booking = Booking::create(['tour_id' => $tour->id, 'tour_departure_id' => $departure->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Maria', 'last_name' => 'Lopez', 'email' => $email, 'phone' => '416-555-0101', 'participant_count' => 3, 'currency' => 'CAD', 'total_amount' => $price, 'deposit_amount' => '100.00']);
        foreach ([['Maria', 'adult', 105], ['Juan', 'adult', 105], ['Leo', 'child', 60]] as [$name, $category, $fare]) {
            $booking->passengers()->create(['first_name' => $name, 'last_name' => 'Lopez', 'category' => $category, 'price' => $fare]);
        }

        return $booking;
    }

    private function issue(Booking $booking, array $extra = []): Invoice
    {
        $this->post(route('invoices.store', $booking), $extra + ['bill_to' => 'Maria Lopez', 'issued_on' => '2026-12-28', 'due_on' => '2027-01-10'])->assertSessionHasNoErrors()->assertRedirect();

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_invoice_shows_the_ledger_figures_and_numbers_count_up(): void
    {
        $booking = $this->booking();
        BookingMoney::adjust($booking, 'discount', '20.00', 'Early bird', null, $this->admin);
        BookingMoney::record($booking, ['amount' => '100.00', 'method' => 'etransfer'], $this->admin, true);
        BookingMoney::record($booking, ['amount' => '30.00', 'method' => 'cash'], $this->admin, false);

        $first = $this->issue($booking, ['bill_to' => 'Lopez Inc.', 'note' => 'PO 77']);
        $second = $this->issue($booking);
        $year = now('America/Toronto')->year;
        $this->assertSame(["INV-{$year}-00001", "INV-{$year}-00002"], [$first->number, $second->number]);
        $this->assertSame(['250.00', '150.00'], [(string) $first->total, (string) $first->balance]);

        $this->get(route('invoices.show', [$booking, $first]))->assertOk()->assertSee('Lopez Inc.')->assertSee('PO 77')->assertSee('Juan Lopez')
            ->assertSeeInOrder(['Charges', 'CA$210', 'CA$60', 'Subtotal', 'CA$270', 'Discounts', 'CA$20', 'Total', 'CA$250', 'Paid', 'CA$100', 'Balance to pay', 'CA$150', 'CA$30', 'being verified'], false);
        $this->assertStringStartsWith('%PDF', $this->get(route('invoices.show', [$booking, $first, 'pdf' => 1]))->assertOk()->getContent());
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee($first->number)->assertSee('Create an invoice');
    }

    public function test_one_line_when_the_fares_do_not_add_up_to_the_price(): void
    {
        $this->assertEquals([['label' => 'Trip price', 'qty' => 1, 'price' => '300.00', 'amount' => '300.00']], $this->issue($this->booking('300.00'))->snapshot['lines']);
    }

    public function test_template_and_booking_changes_do_not_touch_issued_invoices(): void
    {
        $booking = $this->booking();
        $old = $this->issue($booking);
        $before = $this->get(route('invoices.show', [$booking, $old]))->getContent();

        Setting::set('invoice_title', 'TAX INVOICE');
        Setting::set('invoice_tax_number', '12345 RT0001');
        Setting::set('invoice_show_passengers', '0');
        $booking->update(['total_amount' => '500.00']);

        $this->assertSame($before, $this->get(route('invoices.show', [$booking, $old]))->getContent());
        $this->get(route('invoices.show', [$booking, $this->issue($booking)]))->assertSee('TAX INVOICE')->assertSee('12345 RT0001')->assertSee('CA$500')->assertDontSee('Juan Lopez');
        $this->get(route('settings.index'))->assertOk()->assertSee('GST/HST number');
    }

    public function test_email_carries_the_pdf_also_when_resent(): void
    {
        Queue::fake();
        $booking = $this->booking();
        $invoice = $this->issue($booking, ['send' => 1]);
        $message = Message::firstOrFail();
        $this->assertSame(['maria@example.com', 'invoice:'.$invoice->id, $booking->id], [$message->recipient, $message->source, $message->booking_id]);
        Queue::assertPushed(SendMessage::class, 1);

        foreach ([$message, Messages::resend($message, $this->admin)] as $m) {
            $files = (new TemplatedMessage($m))->attachments();
            $this->assertCount(1, $files);
            $this->assertSame($invoice->number.'.pdf', $files[0]->as);
        }
    }

    public function test_the_mail_is_really_sent_with_the_attachment(): void
    {
        config(['mail.default' => 'array', 'queue.default' => 'sync']);
        $invoice = $this->issue($this->booking(), ['send' => 1]);
        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame($invoice->number.'.pdf', $sent->getAttachments()[0]->getFilename());
        $this->assertStringStartsWith('%PDF', $sent->getAttachments()[0]->getBody());
        $this->assertSame('sent', Message::firstOrFail()->status);
    }

    public function test_void_cancelled_and_other_bookings_are_guarded(): void
    {
        $booking = $this->booking();
        $invoice = $this->issue($booking);
        $this->get(route('invoices.show', [$this->booking(email: 'other@example.com'), $invoice]))->assertNotFound();
        $this->post(route('invoices.void', [$booking, $invoice]))->assertSessionHasErrors('reason');
        $this->post(route('invoices.void', [$booking, $invoice]), ['reason' => 'Wrong name'])->assertRedirect();
        $this->get(route('invoices.show', [$booking, $invoice]))->assertSee('VOID')->assertSee('Wrong name');
        $this->post(route('invoices.email', [$booking, $invoice]))->assertStatus(422);
        $this->delete(route('bookings.destroy', $booking))->assertSessionHasErrors('booking');
        $booking->update(['status' => 'cancelled']);
        $this->post(route('invoices.store', $booking), ['bill_to' => 'X', 'issued_on' => '2026-12-28'])->assertSessionHasErrors('invoice');
    }

    public function test_permissions(): void
    {
        $booking = $this->booking();
        $invoice = $this->issue($booking);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('list-bookings');
        $this->actingAs($viewer)->get(route('invoices.show', [$booking, $invoice]))->assertForbidden();
        $viewer->givePermissionTo('view-financial-info');
        $this->get(route('invoices.show', [$booking, $invoice]))->assertOk();
        $this->post(route('invoices.store', $booking), ['bill_to' => 'X', 'issued_on' => '2026-12-28'])->assertForbidden();
        $this->post(route('invoices.void', [$booking, $invoice]), ['reason' => 'x'])->assertForbidden();
    }

    public function test_erasing_a_customer_clears_the_name_but_keeps_the_amounts(): void
    {
        $booking = $this->booking(departs: '-10 days');
        BookingMoney::record($booking, ['amount' => '270.00', 'method' => 'cash'], $this->admin, true);
        $invoice = $this->issue($booking, ['bill_address' => '1 Main St', 'note' => 'For Maria']);
        Privacy::anonymize(Customer::findOrFail($booking->customer_id), $this->admin);

        $raw = json_encode($invoice->fresh()->snapshot);
        foreach (['Maria', 'Lopez', 'Main St', 'maria@example.com'] as $gone) {
            $this->assertStringNotContainsString($gone, $raw);
        }
        $this->assertSame('270.00', (string) $invoice->fresh()->total);
    }
}
