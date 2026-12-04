<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmed;
use App\Mail\BookingReceived;
use App\Mail\TemplatedMessage;
use App\Mail\VisaEnquiryReceived;
use App\Models\Booking;
use App\Models\Message;
use App\Models\Setting;
use App\Models\Tour;
use App\Models\TourDeparture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Every email uses the website design; message-centre text is laid out as designed blocks. */
class EmailDesignTest extends TestCase
{
    use RefreshDatabase;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('site_name', 'DreamTour');
        Setting::set('phone', '416-726-6393');
        Setting::set('email', 'info@example.com');
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $trip = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now('America/Toronto')->addWeek()->format('Y-m-d H:i:s'), 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $this->booking = Booking::create(['tour_id' => $tour->id, 'tour_departure_id' => $trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com', 'phone' => '416-555-0101', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '100.00', 'deposit_amount' => '0.00']);
    }

    public function test_customer_and_office_emails_use_the_site_design(): void
    {
        $customer = (new BookingConfirmed($this->booking))->render();
        $this->assertStringContainsString('/assets/email/logo.png', $customer);
        $this->assertStringContainsString('go and see them.', $customer);
        $this->assertStringContainsString("Questions? We're here to help.", $customer);
        $this->assertStringContainsString('Open your trip page', $customer, 'the confirmation links the guest trip page');

        $office = (new BookingReceived($this->booking, forAdmin: true))->render();
        $this->assertStringContainsString('Office notification', $office);
        $this->assertStringNotContainsString("Questions? We're here to help.", $office);
    }

    public function test_a_template_message_is_rendered_as_card_button_and_signoff(): void
    {
        $m = Message::create(['channel' => 'email', 'source' => 'manual', 'recipient' => 'ana@example.com', 'booking_id' => $this->booking->id, 'status' => 'queued', 'subject' => 'See you soon',
            'body' => "Hello Ana,\n\nA reminder about your trip.\n\nPickup: Square One\nSeats: 12\n\nYour trip page (always up to date): https://example.com/trip/1\n\nThank you,\nDreamTour"]);
        $html = (new TemplatedMessage($m))->render();
        $this->assertStringContainsString('Open your trip page &rarr;', $html);
        $this->assertStringContainsString('Square One</td>', $html);
        $this->assertStringContainsString('<strong style="color:#0b1120;">DreamTour</strong>', $html);
        $this->assertStringNotContainsString('{', strip_tags(preg_replace('~<style.*?</style>~s', '', $html)));
    }

    public function test_visa_enquiry_goes_to_the_visa_address_only(): void
    {
        Mail::fake();
        Setting::set('visa_email', 'visa@example.com');
        $this->post(route('front.visa-enquiries.store'), ['full_name' => 'Ana Lopez', 'email' => 'ana@example.com', 'phone_country' => 'CA', 'phone' => '4165550101', 'country' => 'United States', 'assistance' => ['forms']])->assertSessionHasNoErrors();
        Mail::assertQueued(VisaEnquiryReceived::class, fn ($mail) => $mail->hasTo('visa@example.com') && !$mail->hasTo('ana@example.com'));
        Mail::assertQueuedCount(1);
        $this->assertStringContainsString('Office notification', (new VisaEnquiryReceived(\App\Models\VisaEnquiry::sole()))->render());
    }
}
