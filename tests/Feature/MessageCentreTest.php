<?php

namespace Tests\Feature;

use App\Jobs\SendMessage;
use App\Mail\BookingConfirmed;
use App\Models\Booking;
use App\Models\DepartureStaff;
use App\Models\Message;
use App\Models\MessageRule;
use App\Models\MessageTemplate;
use App\Models\PickupPoint;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use App\Support\Messages;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §14 message centre; AT-09 (paid, cancelled and complimentary bookings get no balance reminders), AT-10 (states). */
class MessageCentreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private TourDeparture $trip;
    private Tour $tour;
    private PickupPoint $stop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jenn Manager']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->travelTo(now('America/Toronto')->setTime(10, 0)->utc()); // a Toronto morning, as the scheduler runs
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-'.uniqid()]]);
        $this->trip = $this->departureInDays(7);
        $this->stop = PickupPoint::create(['address' => '65 Front St W', 'is_active' => true, 'en' => ['name' => 'Union Station']]);
        $leader = User::factory()->create(['name' => 'Leo Leader', 'phone' => '416-555-0199']);
        DepartureStaff::create(['tour_departure_id' => $this->trip->id, 'user_id' => $leader->id, 'role' => 'leader']);
    }

    private function departureInDays(int $days): TourDeparture
    {
        return TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now('America/Toronto')->addDays($days)->setTime(7, 30)->format('Y-m-d H:i:s'), 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
    }

    /** A booking of $total with $paid confirmed, synced like the real ledger does. */
    private function booking(string $first, string $total = '300.00', string $paid = '100.00', array $extra = [], ?TourDeparture $trip = null): Booking
    {
        $b = Booking::create(array_merge(['tour_id' => $this->tour->id, 'tour_departure_id' => ($trip ?? $this->trip)->id, 'pickup_point_id' => $this->stop->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => $first, 'last_name' => 'Lopez', 'email' => strtolower($first).'@example.com', 'phone' => '416-555-0101', 'participant_count' => 2, 'currency' => 'CAD', 'total_amount' => $total, 'deposit_amount' => '0.00', 'balance_due_date' => now()->addDays(3)->toDateString()], $extra));
        if ((float) $paid > 0) {
            BookingMoney::record($b, ['amount' => $paid, 'method' => 'e_transfer', 'received_at' => now()->toDateString()], $this->admin, true);
        }
        BookingMoney::sync($b->fresh());

        return $b->fresh();
    }

    private function rule(): MessageRule
    {
        $rule = MessageRule::where('key', 'payment_reminder')->firstOrFail();
        $rule->update(['is_active' => true]);

        return $rule->fresh('template');
    }

    public function test_a_template_is_filled_with_the_booking_details(): void
    {
        $b = $this->booking('Maria');
        $t = MessageTemplate::where('key', 'balance_due')->firstOrFail();
        $body = Messages::render($t->body, Messages::variables($b));

        $this->assertStringContainsString('Hello Maria,', $body);
        $this->assertStringContainsString('Your remaining balance for Niagara Falls on '.$this->trip->departs_at->format('l, F j, Y').' is '.money('200', 'CAD').'.', $body);
        $this->assertStringContainsString($b->reference, $body);
        $this->assertSame([], Messages::unknownVariables($t->body));
        $this->assertSame(['Custmer Name'], Messages::unknownVariables('Hi {Custmer Name}, {Tour Name}'));
        $this->assertSame('Leo Leader', Messages::variables($b)['Leader Name']);
    }

    public function test_balance_reminders_skip_paid_cancelled_complimentary_paused_and_addressless_bookings(): void
    {
        $owes = $this->booking('Owes');
        $this->booking('Paid', '300.00', '300.00');
        $this->booking('Cancelled', '300.00', '0', ['status' => 'cancelled']);
        $this->booking('Paused', '300.00', '0')->forceFill(['messages_paused_at' => now()])->save();
        $this->booking('Noemail', '300.00', '0', ['email' => 'not-an-email']);
        $comp = $this->booking('Comp', '150.00', '0');
        DB::table('bookings')->where('id', $comp->id)->update(['payment_status' => 'complimentary']);
        $this->booking('Later', '300.00', '0', [], $this->departureInDays(10)); // not 14/7/3/1 days away

        $stats = Messages::runRule($this->rule());

        $this->assertSame([$owes->id], Message::pluck('booking_id')->all());
        $this->assertSame(1, $stats['queued']);
        $m = Message::first();
        $this->assertSame('sent', $m->status, 'the array mailer accepted it');
        $this->assertSame('rule:payment_reminder:7', $m->source);
        $this->assertStringContainsString('Balance reminder: Niagara Falls', $m->subject);
    }

    public function test_a_reminder_is_never_sent_twice_even_if_the_rule_runs_again(): void
    {
        $this->booking('Maria');
        Messages::runRule($this->rule());
        $second = Messages::runRule($this->rule());

        $this->assertSame(1, Message::count());
        $this->assertSame(['queued' => 0, 'skipped' => 1], $second);
    }

    public function test_the_due_date_reminder_goes_on_the_due_date(): void
    {
        $b = $this->booking('Due', '300.00', '0', ['balance_due_date' => now('America/Toronto')->toDateString()], $this->departureInDays(20));
        Messages::runRule($this->rule());
        $this->assertSame('rule:payment_reminder:due', Message::where('booking_id', $b->id)->value('source'));
    }

    public function test_no_reminder_while_a_payment_waits_for_verification(): void
    {
        $b = $this->booking('Proof');
        $payment = BookingMoney::record($b, ['amount' => '200.00', 'method' => 'etransfer'], $this->admin, false);
        $this->assertSame(['queued' => 0, 'skipped' => 1], Messages::runRule($this->rule()));

        BookingMoney::reject($payment, 'Not received');
        $this->assertSame(['queued' => 1, 'skipped' => 0], Messages::runRule($this->rule()));
    }

    public function test_one_reminder_when_the_due_date_is_also_a_days_before_date(): void
    {
        $this->booking('Same', '300.00', '0', ['balance_due_date' => now('America/Toronto')->toDateString()]); // departs in 7 days
        Messages::runRule($this->rule());
        Messages::runRule($this->rule());
        $this->assertSame(['rule:payment_reminder:7'], Message::pluck('source')->all());
    }

    /** Total 500: deposit 100 paid, then 4 monthly instalments of 100, the first one due today. */
    private function planBooking(string $first, int $departsIn, string $paid = '100.00', int $firstDueIn = 0): Booking
    {
        $day = now('America/Toronto')->startOfDay()->addDays($firstDueIn);
        $items = array_map(fn ($k) => ['n' => $k + 1, 'due_date' => $day->copy()->addMonthsNoOverflow($k)->toDateString(), 'amount' => '100.00'], range(0, 3));
        $final = now('America/Toronto')->addDays($departsIn - 7)->toDateString();

        return $this->booking($first, '500.00', $paid, ['deposit_amount' => '100.00', 'balance_due_date' => $final,
            'payment_plan' => ['frequency' => 'monthly', 'total' => '500.00', 'deposit' => '100.00', 'balance' => '400.00', 'count' => 4, 'final_due_date' => $final, 'registered_on' => $day->copy()->subMonthNoOverflow()->toDateString(), 'items' => $items]], $this->departureInDays($departsIn));
    }

    public function test_a_payment_plan_is_asked_for_the_instalment_on_its_date_only(): void
    {
        $due = $this->planBooking('Ana', 150);
        $this->planBooking('Early', 150, firstDueIn: 5);
        $this->planBooking('Ahead', 150, '200.00'); // first instalment already paid
        Messages::runRule($this->rule());
        Messages::runRule($this->rule());

        $m = Message::sole();
        $this->assertSame([$due->id, 'instalment_due'], [$m->booking_id, $m->template->key]);
        $this->assertStringContainsString('due now is '.money('100', 'CAD').' (due '.now('America/Toronto')->format('F j, Y').')', $m->body);
        $this->assertStringContainsString('Remaining balance on your plan: '.money('400', 'CAD'), $m->body);
        $this->assertStringContainsString('instalment date', $m->sourceLabel());
        $this->assertStringNotContainsString('{', $m->body);
    }

    public function test_a_payment_plan_with_a_missed_instalment_and_one_past_its_final_date(): void
    {
        // 14 days before departure with two instalments of 100 behind: only those are asked for.
        $late = $this->planBooking('Late', 14, firstDueIn: -32);
        // 3 days before departure the final date has passed: the whole balance, with the normal text.
        $final = $this->planBooking('Final', 3, firstDueIn: -130);
        // 14 days before departure, nothing due yet.
        $this->planBooking('Fine', 14, firstDueIn: 2);
        Messages::runRule($this->rule());

        $this->assertSame(2, Message::count());
        $a = Message::where('booking_id', $late->id)->sole();
        $b = Message::where('booking_id', $final->id)->sole();
        $this->assertSame(['instalment_due', 'balance_due'], [$a->template->key, $b->template->key]);
        $this->assertStringContainsString('due now is '.money('200', 'CAD'), $a->body);
        $this->assertStringContainsString('is '.money('400', 'CAD').'.', $b->body);
    }

    public function test_switched_off_rules_send_nothing(): void
    {
        $this->booking('Maria');
        Messages::runRule(MessageRule::where('key', 'payment_reminder')->first()->load('template'));
        $this->assertSame(0, Message::count());
    }

    public function test_staff_send_to_a_date_and_ineligible_guests_are_left_out_with_a_reason(): void
    {
        $a = $this->booking('Ana');
        $c = $this->booking('Carl', '300.00', '0', ['status' => 'cancelled']);
        $t = MessageTemplate::where('key', 'trip_reminder')->first();

        $this->actingAs($this->admin)->get(route('messages.compose', ['departure' => $this->trip->id]))->assertOk()->assertSee('Ana Lopez')->assertSee('Booking is cancelled');
        $this->actingAs($this->admin)->post(route('messages.send'), ['template_id' => $t->id, 'subject' => $t->subject, 'body' => $t->body, 'bookings' => [$a->id, $c->id], 'departure' => $this->trip->id])
            ->assertRedirect()->assertSessionHas('message', '1 message queued.')->assertSessionHas('warning', 'Not sent to '.$c->reference.' (Booking is cancelled).');

        $m = Message::sole();
        $this->assertSame('manual', $m->source);
        $this->assertSame($this->admin->id, $m->created_by);
        $this->assertSame($t->version, $m->template_version);
        $this->assertStringContainsString('Your tour leader: Leo Leader 416-555-0199', $m->body);
    }

    public function test_an_unknown_detail_in_the_text_is_refused(): void
    {
        $a = $this->booking('Ana');
        $t = MessageTemplate::where('key', 'general')->first();
        $this->actingAs($this->admin)->post(route('messages.send'), ['template_id' => $t->id, 'subject' => 'Hi', 'body' => 'Hello {Frist Name}', 'bookings' => [$a->id]])
            ->assertSessionHasErrors('body');
        $this->assertSame(0, Message::count());
    }

    public function test_a_failed_message_is_marked_with_the_reason_and_the_office_is_alerted(): void
    {
        $m = Messages::queue($this->booking('Maria'), MessageTemplate::where('key', 'general')->first(), 'manual', $this->admin);
        $m->forceFill(['status' => 'queued'])->save();
        (new SendMessage($m->id))->failed(new \RuntimeException('550 mailbox unavailable'));

        $m->refresh();
        $this->assertSame('failed', $m->status);
        $this->assertSame('550 mailbox unavailable', $m->failure_reason);
        $this->assertDatabaseHas('staff_alerts', ['type' => 'email_failed', 'dedupe_key' => 'message-failed:'.$m->id]);

        $this->actingAs($this->admin)->post(route('messages.resend', $m))->assertRedirect();
        $copy = Message::latest('id')->first();
        $this->assertSame(['resend', $m->id, 'sent'], [$copy->source, $copy->resend_of, $copy->status]);
        $this->assertSame($m->body, $copy->body);
    }

    public function test_automatic_emails_are_logged_once_and_message_centre_mail_is_not_doubled(): void
    {
        $b = $this->booking('Maria');
        Mail::to($b->email)->send(new BookingConfirmed($b));
        $this->assertDatabaseHas('messages', ['source' => 'system:BookingConfirmed', 'booking_id' => $b->id, 'recipient' => 'maria@example.com', 'status' => 'sent']);

        Messages::queue($b, MessageTemplate::where('key', 'general')->first(), 'manual', $this->admin);
        $this->assertSame(2, Message::where('booking_id', $b->id)->count());
    }

    public function test_editing_a_template_keeps_the_old_text_as_a_version(): void
    {
        $t = MessageTemplate::where('key', 'general')->first();
        $this->actingAs($this->admin)->put(route('message-templates.update', $t), ['name' => $t->name, 'subject' => 'New subject {Tour Name}', 'body' => 'New body', 'is_active' => 1])->assertRedirect();
        $t->refresh();
        $this->assertSame(2, $t->version);
        $this->assertSame([2, 1], $t->versions()->pluck('version')->all());
        $this->actingAs($this->admin)->put(route('message-templates.update', $t), ['name' => $t->name, 'subject' => 'Hi {Nope}', 'body' => 'x'])->assertSessionHasErrors('body');
    }

    public function test_pausing_a_booking_stops_its_messages(): void
    {
        $b = $this->booking('Maria');
        $this->actingAs($this->admin)->post(route('bookings.messages-pause', $b))->assertRedirect();
        $this->assertSame('Messages paused for this booking', Messages::ineligible($b->fresh()));
        $this->actingAs($this->admin)->post(route('bookings.messages-pause', $b))->assertRedirect();
        $this->assertNull(Messages::ineligible($b->fresh()));
    }

    public function test_pages_open_for_the_office_and_stay_closed_to_a_tour_leader(): void
    {
        $b = $this->booking('Maria');
        Messages::runRule($this->rule());
        $this->actingAs($this->admin)->get(route('messages.index'))->assertOk()->assertSee('Balance reminder')->assertSee('Rule: Balance reminders (7 days before)');
        $this->actingAs($this->admin)->get(route('message-templates.index'))->assertOk()->assertSee('Automatic reminders');
        $this->actingAs($this->admin)->get(route('message-templates.edit', MessageTemplate::first()))->assertOk();
        $this->actingAs($this->admin)->get(route('bookings.show', $b))->assertOk()->assertSee('Pause messages')->assertSee('Send message');
        $this->actingAs($this->admin)->get(route('tour-departures.passengers', $this->trip))->assertOk()->assertSee('Message passengers');

        $leader = User::factory()->create();
        $leader->assignRole('Tour Leader');
        $this->actingAs($leader)->get(route('messages.index'))->assertForbidden();
        $this->actingAs($leader)->post(route('messages.send'), [])->assertForbidden();
    }
}
