<?php

namespace Tests\Feature;

use App\Models\LandingPage;
use App\Models\Lead;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\LandingPages;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §20 campaign landing pages: built by staff, live tour data, requests become tagged leads. */
class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;
    private User $sales;
    private Tour $tour;
    private TourDeparture $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->editor = User::factory()->create();
        $this->editor->assignRole('Content Manager');
        $this->sales = User::factory()->create(['name' => 'Sam Sales']);
        $this->sales->assignRole('Sales Manager');
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now()->addDays(20), 'price' => 129, 'currency' => 'CAD', 'capacity' => 40, 'reserved_seats' => 0, 'status' => 'available']);
    }

    private function page(): LandingPage
    {
        $this->actingAs($this->editor)->post(route('landing-pages.store'), ['name' => 'Niagara Christmas lights', 'kind' => 'single', 'tour_id' => $this->tour->id])->assertRedirect();

        return LandingPage::sole();
    }

    private function save(LandingPage $page, array $over = []): void
    {
        $this->actingAs($this->editor)->put(route('landing-pages.update', $page), array_merge([
            'name' => $page->name, 'slug' => $page->slug, 'tour_id' => $this->tour->id, 'headline' => 'See the lights', 'noindex' => 1,
            'promo_price' => '99', 'promo_label' => 'Early-bird from', 'campaign_name' => 'XMAS26', 'utm_source' => 'google', 'utm_medium' => 'cpc',
            'assigned_user_id' => $this->sales->id, 'conversion_send_to' => 'AW-123456/AbC',
            'sections' => json_encode([['type' => 'dates', 'data' => ['heading' => 'Choose your date']], ['type' => 'faq', 'data' => ['heading' => 'Questions', 'items' => [['q' => 'Is lunch included?', 'a' => 'No.'], ['q' => '', 'a' => 'dropped']]]], ['type' => 'evil', 'data' => []], ['type' => 'form', 'data' => ['heading' => 'Ask us', 'button' => 'Send']]]),
        ], $over))->assertRedirect()->assertSessionHasNoErrors();
    }

    private function form(array $over = []): array
    {
        return array_merge(['first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com', 'guests' => 3, 'tour_departure_id' => $this->trip->id, 'accept_privacy' => 1, 't' => Crypt::encryptString((string) (time() - 10))], $over);
    }

    public function test_staff_build_preview_and_publish_a_page(): void
    {
        $page = $this->page();
        $this->assertSame(['advantages', 'dates', 'itinerary', 'inclusions', 'reviews', 'faq', 'form', 'contact'], array_column($page->sections, 'type'));
        $this->save($page);
        $page->refresh();
        $this->assertSame(['dates', 'faq', 'form'], array_column($page->sections, 'type'), 'unknown sections are dropped');
        $this->assertCount(1, $page->sections[1]['data']['items'], 'empty questions are dropped');

        $this->get('/lp/'.$page->slug)->assertNotFound(); // draft
        $this->actingAs($this->editor)->get(route('landing-pages.preview', $page))->assertOk()->assertSee('Preview — Draft')->assertSee('See the lights');
        $this->actingAs($this->editor)->post(route('landing-pages.status', $page), ['to' => 'published'])->assertRedirect();
        auth()->logout();

        $this->get('/lp/'.$page->slug)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('See the lights')->assertSee(money('99'))->assertSee('Promotional price for this campaign. The booking form shows the price of the date you choose.')
            ->assertSee(money('129'))->assertSee('40 seats left')->assertSee(route('front.tours.book', ['niagara-falls', 'departure' => $this->trip->id]), false)
            ->assertSee('Is lunch included?')->assertDontSee('gtag(\'event\', \'conversion\'', false);
    }

    public function test_a_request_becomes_a_tagged_lead_for_the_sales_contact(): void
    {
        $page = $this->page();
        $this->save($page);
        $page->update(['status' => 'published']);

        $this->post('/lp/'.$page->slug, $this->form())->assertRedirect($page->url().'#request')->assertSessionHas('lp_sent');
        $lead = Lead::sole();
        $this->assertSame([$page->id, 'XMAS26', 'google', 'cpc', 'XMAS26', $this->tour->id, $this->trip->id, 3, $this->sales->id, 'landing_page'],
            [$lead->landing_page_id, $lead->campaign_name, $lead->utm_source, $lead->utm_medium, $lead->utm_campaign, $lead->tour_id, $lead->tour_departure_id, $lead->guests, $lead->assigned_user_id, $lead->source]);
        $this->assertFalse((bool) $lead->customer->marketing_opt_in, 'no tick, no marketing');

        $this->followingRedirects()->get('/lp/'.$page->slug)->assertSee('Thank you — we got your request.');
        $this->withSession(['lp_sent' => true])->get('/lp/'.$page->slug)->assertSee("send_to: \"AW-123456\\/AbC\"", false);

        // The visitor's own ad tags win over the page defaults; ticking the box opts in.
        $this->withSession(['attribution' => ['utm_source' => 'facebook', 'utm_campaign' => 'retarget']])->post('/lp/'.$page->slug, $this->form(['email' => 'ben@example.com', 'marketing_consent' => 1]));
        $second = Lead::latest('id')->first();
        $this->assertSame(['facebook', 'cpc', 'retarget'], [$second->utm_source, $second->utm_medium, $second->utm_campaign]);
        $this->assertTrue((bool) $second->customer->marketing_opt_in);
        // The page's leads, and only those, in the lead list filter.
        Lead::create(['lead_stage_id' => $lead->lead_stage_id, 'type' => 'contact', 'first_name' => 'Zed', 'last_name' => 'Other', 'email' => 'zed@example.com', 'source' => 'website']);
        $this->actingAs($this->sales)->get(route('leads.index', ['landing' => $page->id, 'view' => 'list']))->assertOk()->assertSee('Ana Lopez')->assertDontSee('Zed Other');
    }

    public function test_spam_and_wrong_dates_are_kept_out(): void
    {
        $page = $this->page();
        $page->update(['status' => 'published']);
        $this->post('/lp/'.$page->slug, $this->form(['website' => 'http://spam']))->assertSessionHas('lp_sent');
        $this->post('/lp/'.$page->slug, $this->form(['t' => Crypt::encryptString((string) time())]))->assertSessionHas('lp_sent');
        $this->post('/lp/'.$page->slug, $this->form(['t' => 'forged']))->assertSessionHas('lp_sent');
        $this->assertSame(0, Lead::count(), 'honeypot, too fast and forged forms create nothing');

        $other = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Ottawa', 'slug' => 'ottawa']]);
        $otherTrip = TourDeparture::create(['tour_id' => $other->id, 'departs_at' => now()->addDays(9), 'price' => 99, 'currency' => 'CAD', 'capacity' => 40, 'reserved_seats' => 0, 'status' => 'available']);
        $this->post('/lp/'.$page->slug, $this->form(['tour_departure_id' => $otherTrip->id]))->assertSessionHasErrors('tour_departure_id');
        $this->post('/lp/'.$page->slug, $this->form(['email' => null, 'phone' => null]))->assertSessionHasErrors('email');
        $this->post('/lp/'.$page->slug, $this->form(['accept_privacy' => null]))->assertSessionHasErrors('accept_privacy');
    }

    public function test_clone_archive_and_permissions(): void
    {
        $page = $this->page();
        $page->update(['status' => 'published']);
        $this->actingAs($this->editor)->post(route('landing-pages.copy', $page))->assertRedirect();
        $copy = LandingPage::latest('id')->first();
        $this->assertSame(['draft', 'niagara-christmas-lights-copy', 'Niagara Christmas lights (copy)'], [$copy->status, $copy->slug, $copy->name]);

        $this->actingAs($this->editor)->post(route('landing-pages.status', $page), ['to' => 'archived'])->assertRedirect();
        auth()->logout();
        $this->get('/lp/'.$page->slug)->assertNotFound();

        $this->actingAs($this->sales)->get(route('landing-pages.index'))->assertOk()->assertSee('Niagara Christmas lights');
        $this->actingAs($this->sales)->get(route('landing-pages.edit', $copy))->assertForbidden();
        $this->actingAs($this->sales)->post(route('landing-pages.status', $copy), ['to' => 'published'])->assertForbidden();
        $leader = User::factory()->create();
        $leader->assignRole('Tour Leader');
        $this->actingAs($leader)->get(route('landing-pages.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('landing-pages.edit', $copy))->assertOk()->assertSee('Display only.');
    }

    public function test_a_compare_page_lists_its_tours_live(): void
    {
        $other = Tour::create(['duration_days' => 2, 'duration_nights' => 1, 'status' => 'published', 'en' => ['name' => 'Ottawa', 'slug' => 'ottawa']]);
        TourDeparture::create(['tour_id' => $other->id, 'departs_at' => now()->addDays(9), 'price' => 199, 'currency' => 'CAD', 'capacity' => 40, 'reserved_seats' => 0, 'status' => 'available']);
        $page = LandingPage::create(['slug' => 'compare', 'name' => 'Compare', 'kind' => 'multi', 'status' => 'published', 'tour_ids' => [$other->id, $this->tour->id], 'headline' => 'Pick a trip', 'sections' => LandingPages::defaults('multi')]);
        $this->get('/lp/compare')->assertOk()->assertSeeInOrder(['Ottawa', money('199'), 'Niagara Falls', money('129')]);
    }
}
