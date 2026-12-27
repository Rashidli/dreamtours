<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Message;
use App\Support\Consent;
use App\Models\Social;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Services\ImageUploadService;
use App\Support\AutoDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sprint 1–2, website notes 1, 3, 4, 7 (and 32–33). */
class SprintSiteTest extends TestCase
{
    use RefreshDatabase;

    private function tour(string $slug, bool $autoDraft, string $departs, ?string $returns = null): Tour
    {
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'auto_draft' => $autoDraft, 'en' => ['name' => ucfirst($slug), 'slug' => $slug]]);
        TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => $departs, 'returns_at' => $returns, 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);

        return $tour;
    }

    public function test_finished_tours_move_to_draft_only_when_switched_on_and_after_the_last_day(): void
    {
        $tz = 'America/Toronto';
        $done = $this->tour('done', true, now($tz)->subDays(2)->format('Y-m-d 08:00:00'));
        $off = $this->tour('off', false, now($tz)->subDays(2)->format('Y-m-d 08:00:00'));
        $multi = $this->tour('multi', true, now($tz)->subDays(2)->format('Y-m-d 08:00:00'), now($tz)->format('Y-m-d 20:00:00')); // returns today
        $later = $this->tour('later', true, now($tz)->subDays(2)->format('Y-m-d 08:00:00'));
        TourDeparture::create(['tour_id' => $later->id, 'departs_at' => now($tz)->addWeek()->format('Y-m-d 08:00:00'), 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);

        $this->artisan('tours:auto-draft')->assertSuccessful();

        $this->assertSame(['draft', 'published', 'published', 'published'], [$done->fresh()->status, $off->fresh()->status, $multi->fresh()->status, $later->fresh()->status]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'tour_auto_drafted']);
        $this->assertSame([], AutoDraft::run(), 'running again changes nothing');
    }

    public function test_uploaded_images_keep_their_descriptive_name(): void
    {
        Storage::fake('public');
        $service = app(ImageUploadService::class);
        $first = $service->upload(UploadedFile::fake()->image('Elora Christmas Village.jpg', 40, 30));
        $second = $service->upload(UploadedFile::fake()->image('elora-christmas-village.jpg', 40, 30));
        $this->assertSame(['elora-christmas-village.webp', 'elora-christmas-village-2.webp'], [$first, $second]);
        Storage::disk('public')->assertExists($first);
    }

    public function test_social_links_show_the_brand_logo(): void
    {
        $tiktok = new Social(['title' => 'TikTok', 'link' => 'https://www.tiktok.com/@dreamtourpa.com']);
        $html = view('front.partials.social_icon', ['social' => $tiktok])->render();
        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('M12.525.02', $html);
        $unknown = view('front.partials.social_icon', ['social' => new Social(['title' => 'Blog', 'link' => 'https://example.com'])])->render();
        $this->assertStringNotContainsString('M12.525.02', $unknown);
    }

    public function test_newsletter_sign_up_opts_the_address_in_with_consent_history(): void
    {
        $this->from('/visa-support')->post(route('front.newsletter.store'), ['newsletter_email' => 'Ana@Example.com', 'newsletter_page' => 'visa'])
            ->assertRedirect('/visa-support#newsletter')->assertSessionHas('newsletter_done');
        $customer = Customer::where('email', 'ana@example.com')->sole();
        $this->assertFalse((bool) $customer->marketing_opt_in, 'nobody is subscribed before the button in the email');
        $mail = Message::where('source', 'newsletter_confirm')->sole();
        $this->assertSame('ana@example.com', $mail->recipient);
        preg_match('~https?://\S+~', $mail->body, $url);
        $this->get(str_replace('page=visa', 'page=home', $url[0]))->assertForbidden();
        $this->get($url[0])->assertOk()->assertSee('You are subscribed.');
        $this->assertTrue((bool) $customer->fresh()->marketing_opt_in);
        $this->assertDatabaseHas('marketing_consents', ['customer_id' => $customer->id, 'channel' => 'email', 'status' => 'granted', 'source' => 'Newsletter sign-up (visa page), confirmed by email']);

        // Unsubscribing later beats the old button; a new sign-up gets a new email, at most one per 10 minutes.
        $this->travel(5)->minutes();
        Consent::stop($customer->fresh(), 'email', 'Unsubscribe link');
        $this->get($url[0])->assertOk()->assertSee('no longer valid');
        $this->assertFalse((bool) $customer->fresh()->marketing_opt_in);
        $this->post(route('front.newsletter.store'), ['newsletter_email' => 'ana@example.com', 'newsletter_page' => 'home']);
        $this->assertSame(1, Message::where('source', 'newsletter_confirm')->count());
        $this->travel(6)->minutes();
        $this->post(route('front.newsletter.store'), ['newsletter_email' => 'ana@example.com', 'newsletter_page' => 'about']);
        $this->assertSame(2, Message::where('source', 'newsletter_confirm')->count());
        $this->travel(8)->days();
        preg_match('~https?://\S+~', Message::where('source', 'newsletter_confirm')->latest('id')->first()->body, $old);
        $this->get($old[0])->assertForbidden();

        $this->post(route('front.newsletter.store'), ['newsletter_email' => 'ana@example.com']);
        $this->assertSame(1, Customer::count(), 'signing up twice does not duplicate the customer');

        $this->post(route('front.newsletter.store'), ['newsletter_email' => 'bot@example.com', 'website' => 'spam']);
        $this->assertNull(Customer::where('email', 'bot@example.com')->first());
        $this->post(route('front.newsletter.store'), ['newsletter_email' => 'not-an-email'])->assertSessionHasErrors('newsletter_email');
    }
}
