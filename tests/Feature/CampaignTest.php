<?php

namespace Tests\Feature;

use App\Jobs\SendMessage;
use App\Mail\TemplatedMessage;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\MarketingSuppression;
use App\Models\Message;
use App\Models\Segment;
use App\Models\Setting;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\Campaigns;
use App\Support\Consent;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §19 campaigns with §24 / CASL rules: consent only, sender + unsubscribe in every email, spread sending. */
class CampaignTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Segment $everyone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jenn Manager', 'email' => 'jenn@example.com']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->everyone = Segment::create(['name' => 'Everyone', 'match' => 'all', 'rules' => []]);
        Setting::set('site_name', 'DreamTour');
        Setting::set('phone', '416-726-6393');
    }

    private function customer(string $first, bool $optIn = true): Customer
    {
        $c = Customer::create(['first_name' => $first, 'last_name' => 'L', 'email' => strtolower($first).'@example.com', 'source' => 'manual']);
        if ($optIn) {
            Consent::set($c, 'email', true, 'Test');
        }

        return $c->fresh();
    }

    private function campaign(array $extra = []): Campaign
    {
        return Campaign::create(array_merge(['name' => 'Christmas', 'segment_id' => $this->everyone->id, 'subject' => 'Hi {First Name}', 'body' => "Hello {First Name},\n\nNew trips are out.", 'status' => 'draft', 'created_by' => $this->admin->id], $extra));
    }

    public function test_only_people_who_may_get_promotions_receive_it_with_sender_and_unsubscribe(): void
    {
        $ana = $this->customer('Ana');
        $this->customer('Ben', optIn: false);
        $this->customer('Cara');
        MarketingSuppression::create(['value' => 'cara@example.com', 'kind' => 'email']);

        $campaign = $this->campaign();
        $this->assertSame(1, Campaigns::start($campaign, $this->admin));
        $m = Message::where('source', 'campaign:'.$campaign->id)->sole();
        $this->assertSame([$ana->id, 'Hi Ana', 'sent'], [$m->customer_id, $m->subject, $m->status]);
        $this->assertStringContainsString("Hello Ana,\n\nNew trips are out.", $m->body);
        $this->assertStringContainsString('Unsubscribe: '.url('/unsubscribe/'.$ana->id), $m->body);
        $this->assertStringContainsString('DreamTour · 416-726-6393', $m->body);

        $headers = (new TemplatedMessage($m))->headers()->text;
        $this->assertStringStartsWith('<'.url('/unsubscribe/'.$ana->id), $headers['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);

        $this->assertSame(0, Campaigns::start($campaign->fresh(), $this->admin), 'a campaign goes out once');
        $this->assertSame(['sending', 1], [$campaign->fresh()->status, $campaign->fresh()->audience_count]);
    }

    public function test_sending_is_spread_and_whoever_unsubscribes_meanwhile_is_skipped(): void
    {
        Queue::fake();
        Setting::set('campaign_rate_per_minute', '2');
        foreach (['Ana', 'Ben', 'Cara', 'Dan', 'Eve'] as $name) {
            $this->customer($name);
        }
        $campaign = $this->campaign();
        Campaigns::start($campaign, $this->admin);
        $delays = [];
        Queue::assertPushed(SendMessage::class, function ($job) use (&$delays) { $delays[] = $job->delay; return true; });
        $this->assertSame([0, 0, 60, 60, 120], $delays);

        $ben = Customer::where('first_name', 'Ben')->first();
        Consent::set($ben, 'email', false, 'Unsubscribe link');
        $msg = Message::where('source', 'campaign:'.$campaign->id)->where('customer_id', $ben->id)->first();
        (new SendMessage($msg->id))->handle();
        $this->assertSame('cancelled', $msg->fresh()->status);
        $this->assertStringContainsString('No Email opt-in', $msg->fresh()->failure_reason);
    }

    public function test_schedule_cancel_and_results(): void
    {
        Queue::fake();
        $ana = $this->customer('Ana');
        $campaign = $this->campaign();
        $this->actingAs($this->admin)->post(route('campaigns.send', $campaign), ['when' => 'later', 'scheduled_at' => now('America/Toronto')->addHour()->format('Y-m-d\TH:i')])->assertRedirect();
        $this->assertSame('scheduled', $campaign->fresh()->status);
        $this->assertSame(0, Campaigns::dispatchDue());
        $this->travel(61)->minutes();
        $this->assertSame(1, Campaigns::dispatchDue());

        // Stop before it went out.
        $this->actingAs($this->admin)->post(route('campaigns.cancel', $campaign))->assertRedirect();
        $this->assertSame(['cancelled', 'cancelled'], [$campaign->fresh()->status, Message::where('source', 'campaign:'.$campaign->id)->value('status')]);

        // Results: a booking by a recipient within 30 days counts; one after does not.
        Message::where('source', 'campaign:'.$campaign->id)->update(['status' => 'sent']);
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara', 'slug' => 'niagara']]);
        $trip = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now()->addMonths(2), 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $book = fn () => Booking::create(['customer_id' => $ana->id, 'tour_id' => $tour->id, 'tour_departure_id' => $trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'L', 'email' => 'ana@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '150.00', 'deposit_amount' => '0.00']);
        $this->travel(5)->days();
        $book();
        $this->travel(30)->days();
        $book();
        $stats = Campaigns::stats($campaign->fresh());
        $this->assertSame([1, '150.00', 1], [$stats['bookings'], $stats['revenue'], $stats['sent']]);

        // Sprint note 53: delivery is unknown (not 0) until the provider reports it; then it is counted.
        $this->assertSame([null, null, 100.0], [$stats['delivered'], $stats['read'], $stats['conversion']]);
        $this->actingAs($this->admin)->get(route('campaigns.show', $campaign))->assertOk()->assertSee('Delivered to the inbox')->assertSee('Not available');
        Message::where('source', 'campaign:'.$campaign->id)->update(['status' => 'delivered']);
        $this->assertSame(1, Campaigns::stats($campaign->fresh())['delivered']);
    }

    public function test_test_emails_previews_and_permissions(): void
    {
        $this->customer('Ana');
        $campaign = $this->campaign();
        $this->actingAs($this->admin)->post(route('campaigns.test', $campaign), ['to' => 'jenn@example.com'])->assertRedirect();
        $test = Message::where('source', 'campaign_test:'.$campaign->id)->sole();
        $this->assertSame(['jenn@example.com', '[Test] Hi Ana'], [$test->recipient, $test->subject]);
        $this->assertSame(0, Campaigns::stats($campaign)['sent'], 'tests are not results');

        $this->actingAs($this->admin)->post(route('campaigns.preview'), ['segment_id' => $this->everyone->id, 'subject' => 'Hi {First Name}', 'body' => '{Nope}'])
            ->assertOk()->assertJsonPath('audience.eligible', 1)->assertJsonPath('subject', 'Hi Ana')->assertJsonPath('unknown', ['Nope']);
        $this->actingAs($this->admin)->get(route('campaigns.show', $campaign))->assertOk()->assertSee('Send or schedule');
        $this->actingAs($this->admin)->get(route('campaigns.index'))->assertOk()->assertSee('Christmas');

        $sales = User::factory()->create();
        $sales->assignRole('Sales Manager');
        $this->actingAs($sales)->get(route('campaigns.show', $campaign))->assertOk();
        $this->actingAs($sales)->post(route('campaigns.send', $campaign), ['when' => 'now'])->assertForbidden();
        $leader = User::factory()->create();
        $leader->assignRole('Tour Leader');
        $this->actingAs($leader)->get(route('campaigns.index'))->assertForbidden();

        $this->actingAs($this->admin)->post(route('campaigns.send', $campaign), ['when' => 'now'])->assertRedirect();
        $this->actingAs($this->admin)->get(route('campaigns.show', $campaign))->assertOk()->assertSee('Bookings after it')->assertDontSee('Send or schedule');
    }
}
