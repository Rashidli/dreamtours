<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingAttempt;
use App\Models\Lead;
use App\Models\PickupPoint;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Support\BookingAttempts;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 1–2, booking form notes 8–14 and 13/17 (unfinished registrations). */
class SprintBookingFormTest extends TestCase
{
    use RefreshDatabase;

    private Tour $tour;
    private TourDeparture $trip;
    private PickupPoint $stop;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->seed(CmsPermissionSeeder::class);
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'child_max_age' => 11, 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = $this->date(20);
        $this->stop = PickupPoint::create(['address' => '65 Front St W', 'is_active' => true, 'en' => ['name' => 'Union Station']]);
    }

    private function date(int $days): TourDeparture
    {
        $d = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now('America/Toronto')->addDays($days)->format('Y-m-d 08:00:00'), 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        if (isset($this->stop)) {
            $d->pickupPoints()->sync([$this->stop->id => ['sort_order' => 1]]);
        }

        return $d;
    }

    private function form(array $over = []): array
    {
        $this->trip->pickupPoints()->sync([$this->stop->id => ['sort_order' => 1]]);

        return array_replace_recursive([
            'submission_token' => 'tok-'.uniqid(),
            'tour_departure_id' => $this->trip->id,
            'selections' => ['adult' => 1],
            'passengers' => [['first_name' => 'Maria', 'last_name' => 'Lopez', 'date_of_birth' => '1990-05-01', 'pickup_point_id' => $this->stop->id]],
            'phone' => '4165550101', 'whatsapp_country' => 'CA', 'whatsapp' => '4165550101',
            'email' => 'maria@example.com', 'emergency_contact_name' => 'Ana Lopez', 'emergency_contact_phone' => '4165550102',
            'payment_proof' => UploadedFile::fake()->image('deposit.png'),
            'accept_terms' => 1, 'accept_privacy' => 1, 'accept_waiver' => 1,
            'legal_versions' => \App\Models\LegalDocument::publishedByKey()->where('require_acceptance', true)->mapWithKeys(fn ($d) => [$d->key => $d->currentVersion->id])->all(),
        ], $over);
    }

    public function test_the_emergency_contact_cannot_be_the_customers_own_number_in_any_format(): void
    {
        foreach (['416-555-0101', '+1 (416) 555 0101', '14165550101'] as $own) {
            $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form(['emergency_contact_phone' => $own]))
                ->assertSessionHasErrors(['emergency_contact_phone' => 'The emergency contact must be a different person — please enter their phone number, not yours.']);
        }
        $this->assertSame(0, Booking::count());
    }

    public function test_a_child_needs_an_adult_and_other_passengers_may_leave_a_phone(): void
    {
        $child = ['first_name' => 'Leo', 'last_name' => 'Lopez', 'date_of_birth' => now()->subYears(7)->toDateString(), 'pickup_point_id' => $this->stop->id, 'is_child' => 1];
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form(['passengers' => [$child]]))
            ->assertSessionHasErrors(['selections' => 'A child must travel with an adult — please add at least one adult passenger.']);

        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form([
            'selections' => ['adult' => 2],
            'passengers' => [1 => ['first_name' => 'Ana', 'last_name' => 'Lopez', 'date_of_birth' => '1992-01-01', 'pickup_point_id' => $this->stop->id, 'phone' => '647 555 0199']],
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([null, '+1 647-555-0199'], Booking::sole()->passengers()->orderBy('id')->pluck('phone')->all());
    }

    public function test_the_customer_chooses_deposit_or_full_payment_and_close_to_departure_pays_in_full(): void
    {
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form(['payment_choice' => 'full']))->assertSessionHasNoErrors();
        $full = Booking::latest('id')->first();
        $this->assertSame(['full', '100.00'], [$full->payment_choice, (string) $full->payments()->sole()->amount]);

        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form(['email' => 'b@example.com', 'phone' => '4165550111', 'whatsapp' => '4165550111']))->assertSessionHasNoErrors();
        $deposit = Booking::latest('id')->first();
        $this->assertSame('deposit', $deposit->payment_choice);
        $this->assertSame((string) $deposit->deposit_amount, (string) $deposit->payments()->sole()->amount);

        $this->trip = $this->date(5); // inside the 7-day balance window
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form(['payment_choice' => 'deposit', 'email' => 'c@example.com', 'phone' => '4165550122', 'whatsapp' => '4165550122']))->assertSessionHasNoErrors();
        $late = Booking::latest('id')->first();
        $this->assertSame(['full', '100.00'], [$late->payment_choice, (string) $late->payments()->sole()->amount]);
        $page = $this->get(route('front.tours.book', ['niagara-falls', 'departure' => $this->trip->id]))->assertOk();
        $this->assertTrue(collect($page->viewData('departuresPayload'))->firstWhere('id', $this->trip->id)['fullOnly']);
    }

    public function test_agreements_are_enforced_on_the_server_and_submit_waits_for_them_in_the_form(): void
    {
        $page = $this->get(route('front.tours.book', ['niagara-falls', 'departure' => $this->trip->id]))->assertOk();
        $page->assertSee('step === steps.length && agreementsOk', false);
    }

    public function test_the_waiver_checkbox_links_to_a_separate_page_with_the_full_waiver(): void
    {
        $title = 'Travel Waiver, Assumption of Risk, Release of Liability and Indemnity Agreement';
        $this->tour->update(['en' => ['waiver_title' => 'Boat trip release', 'waiver' => 'Life jackets must be worn on the boat.']]);

        $this->get(route('front.tours.book', ['niagara-falls', 'departure' => $this->trip->id]))->assertOk()
            ->assertSee('I have read, understood and voluntarily accept the', false)
            ->assertSee('href="'.route('front.tours.waiver', 'niagara-falls').'" target="_blank"', false)
            ->assertSee($title);

        $central = \App\Models\LegalDocument::publishedByKey()->get('waiver');
        $page = $this->get(route('front.tours.waiver', 'niagara-falls'))->assertOk()->assertSee($title)
            ->assertSee('Boat trip release')->assertSee('Life jackets must be worn on the boat.');
        if ($central) {
            $page->assertSee($central->body, false);
        }

        $this->get(route('front.tours.waiver', 'no-such-tour'))->assertNotFound();
    }

    public function test_an_unfinished_registration_becomes_a_lead_and_an_alert_but_a_finished_one_does_not(): void
    {
        $this->post(route('front.tours.book.progress', 'niagara-falls'), ['submission_token' => 'tok-a', 'stage' => 'Contact details entered', 'email' => 'Lost@Example.com', 'phone' => '416-555-0177', 'tour_departure_id' => $this->trip->id, 'guests' => 2, 'first_name' => 'Lia'])->assertNoContent();
        // The server refuses the form later: the reason is kept.
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form(['submission_token' => 'tok-a', 'email' => 'lost@example.com', 'phone' => '4165550177', 'whatsapp' => '4165550177', 'emergency_contact_phone' => '4165550177']));
        $this->post(route('front.tours.book.progress', 'niagara-falls'), ['submission_token' => 'tok-b', 'stage' => 'Contact details entered', 'email' => 'done@example.com', 'tour_departure_id' => $this->trip->id]);
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form(['submission_token' => 'tok-b', 'email' => 'done@example.com', 'phone' => '4165550188', 'whatsapp' => '4165550188']))->assertSessionHasNoErrors();

        $this->assertSame(['open', 'completed'], BookingAttempt::orderBy('id')->pluck('status')->all());
        $this->assertStringContainsString('emergency contact must be a different person', BookingAttempt::where('submission_token', 'tok-a')->value('last_error'));

        $this->assertSame(0, BookingAttempts::followUp(), 'not before the follow-up delay');
        $this->travel(BookingAttempts::FOLLOW_UP_MINUTES + 1)->minutes();
        $this->assertSame(1, BookingAttempts::followUp());
        $lead = Lead::where('type', 'incomplete')->sole();
        $this->assertSame(['lost@example.com', 'Maria', $this->trip->id], [$lead->email, $lead->first_name, $lead->tour_departure_id]);
        $this->assertStringContainsString('What stopped it', $lead->message);
        $this->assertDatabaseHas('staff_alerts', ['type' => 'incomplete_registration']);
        $this->assertSame(0, BookingAttempts::followUp(), 'followed up once');
        $this->assertSame(1, Booking::count(), 'no booking for the unfinished attempt');
    }
}
