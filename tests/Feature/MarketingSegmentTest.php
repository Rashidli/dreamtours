<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerStatus;
use App\Models\CustomerTag;
use App\Models\MarketingConsent;
use App\Models\MarketingSuppression;
use App\Models\Tour;
use App\Models\TourCategory;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\BookingMoney;
use App\Support\Consent;
use App\Support\Segments;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §19 segments and §24 / CASL consent: who is in an audience, and who of them may get promotions. */
class MarketingSegmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Tour $niagara;
    private Tour $ottawa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jenn Manager']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->niagara = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara']]);
        $this->ottawa = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Ottawa', 'slug' => 'ottawa']]);
    }

    private function customer(string $first, array $extra = [], bool $optIn = true): Customer
    {
        $c = Customer::create(array_merge(['first_name' => $first, 'last_name' => 'L', 'email' => strtolower($first).'@example.com', 'source' => 'manual'], $extra));
        if ($optIn) {
            Consent::set($c, 'email', true, 'Test');
        }

        return $c->fresh();
    }

    private function book(Customer $c, Tour $tour, string $paid = '0', string $status = 'confirmed', string $daysAgo = '0'): Booking
    {
        $trip = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now()->addDays(10), 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $b = Booking::create(['customer_id' => $c->id, 'tour_id' => $tour->id, 'tour_departure_id' => $trip->id, 'type' => 'tour', 'status' => $status, 'first_name' => $c->first_name, 'last_name' => 'L', 'email' => $c->email, 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '300.00', 'deposit_amount' => '0.00']);
        $b->forceFill(['created_at' => now()->subDays((int) $daysAgo)])->saveQuietly();
        if ($paid !== '0') {
            BookingMoney::record($b->fresh(), ['amount' => $paid, 'method' => 'etransfer'], $this->admin, true);
        }
        BookingMoney::sync($b->fresh());

        return $b;
    }

    private function names(array $rules, string $match = 'all'): array
    {
        return Segments::query($rules, $match)->orderBy('first_name')->pluck('first_name')->all();
    }

    public function test_rules_follow_customer_data_and_behaviour_with_and_or(): void
    {
        $vip = CustomerStatus::firstOrCreate(['name' => 'Loyal / VIP']);
        $tag = CustomerTag::create(['name' => 'Wine lover', 'color' => 'info']);
        $cat = TourCategory::create(['is_active' => 1, 'en' => ['name' => 'One-day', 'slug' => 'one-day']]);
        $this->niagara->categories()->attach($cat->id);

        $ana = $this->customer('Ana', ['date_of_birth' => '1990-03-14', 'city' => 'Toronto', 'customer_status_id' => $vip->id]);
        $ben = $this->customer('Ben', ['city' => 'Mississauga']);
        $cara = $this->customer('Cara', ['date_of_birth' => '1985-07-01']);
        $cara->tags()->attach($tag->id);
        $this->book($ana, $this->ottawa, '300.00', daysAgo: '20');
        $this->book($ana, $this->niagara, '250.00', daysAgo: '2');  // Ana's last trip: Niagara; paid 550 in total
        $this->book($ben, $this->ottawa, '100.00');
        $this->book($cara, $this->niagara, '0', 'cancelled');       // a cancelled booking is not "booked"

        $this->assertSame(['Ana'], $this->names([['field' => 'birthday_month', 'op' => 'is', 'value' => '3']]));
        $this->assertSame(['Ana'], $this->names([['field' => 'tours_count', 'op' => 'gte', 'value' => '2']]));
        $this->assertSame(['Ana'], $this->names([['field' => 'spending', 'op' => 'gte', 'value' => '500']]));
        $this->assertSame(['Cara'], $this->names([['field' => 'never_booked', 'op' => 'yes', 'value' => '']]));
        $this->assertSame(['Ana'], $this->names([['field' => 'last_tour', 'op' => 'is', 'value' => (string) $this->niagara->id]]));
        $this->assertSame(['Ana'], $this->names([['field' => 'tour_category', 'op' => 'is', 'value' => (string) $cat->id]]));
        $this->assertSame(['Ben', 'Cara'], $this->names([['field' => 'any_tour', 'op' => 'is_not', 'value' => (string) $this->niagara->id]]));
        $this->assertSame(['Cara'], $this->names([['field' => 'tag', 'op' => 'has', 'value' => (string) $tag->id]]));
        $this->assertSame(['Ana'], $this->names([['field' => 'status', 'op' => 'is', 'value' => (string) $vip->id]]));
        $this->assertSame(['Ben'], $this->names([['field' => 'city', 'op' => 'contains', 'value' => 'ssau']]));

        $rules = [['field' => 'city', 'op' => 'is', 'value' => 'Mississauga'], ['field' => 'tag', 'op' => 'has', 'value' => (string) $tag->id]];
        $this->assertSame([], $this->names($rules, 'all'));
        $this->assertSame(['Ben', 'Cara'], $this->names($rules, 'any'));
        $this->assertSame(['Ana', 'Ben', 'Cara'], $this->names([['field' => 'nonsense', 'op' => 'is', 'value' => 'x']]), 'unknown rules are dropped');
    }

    public function test_only_opted_in_reachable_people_count_as_audience(): void
    {
        $dnc = CustomerStatus::firstOrCreate(['name' => 'Do Not Contact'], ['blocks_marketing' => true]);
        $dnc->forceFill(['blocks_marketing' => true])->save();
        $this->customer('Ana');
        $this->customer('Ben', optIn: false);
        $this->customer('Cara', ['customer_status_id' => $dnc->id]);
        $this->customer('Dan');
        MarketingSuppression::create(['value' => 'dan@example.com', 'kind' => 'email']);
        $this->customer('Eve', ['email' => 'not-an-email']);

        $a = Segments::audience([], 'all', 'email');
        $this->assertSame([5, 1], [$a['total'], $a['eligible']]); // only Ana
        $this->assertSame(['Ana'], Segments::eligibleQuery([], 'all')->pluck('first_name')->all());
        $this->assertSame('On the do-not-contact list', Consent::blocked(Customer::where('first_name', 'Dan')->first()));
        $this->assertSame('Status “Do Not Contact” blocks marketing', Consent::blocked(Customer::where('first_name', 'Cara')->first()));
        $this->assertSame(0, Segments::audience([], 'all', 'whatsapp')['eligible'], 'email consent is not WhatsApp consent');
    }

    public function test_a_booking_without_the_tick_never_opts_in_and_every_change_is_in_the_history(): void
    {
        $trip = TourDeparture::create(['tour_id' => $this->niagara->id, 'departs_at' => now()->addDays(10), 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $plain = Booking::create(['tour_id' => $this->niagara->id, 'tour_departure_id' => $trip->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'No', 'last_name' => 'Tick', 'email' => 'notick@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '100.00', 'deposit_amount' => '0.00']);
        $this->assertFalse((bool) $plain->customer->marketing_opt_in);
        $ticked = Booking::create(['tour_id' => $this->niagara->id, 'tour_departure_id' => $trip->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'Yes', 'last_name' => 'Tick', 'email' => 'tick@example.com', 'phone' => '2', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '100.00', 'deposit_amount' => '0.00', 'marketing_consent' => true]);
        $this->assertTrue((bool) $ticked->customer->fresh()->marketing_opt_in);
        $this->assertDatabaseHas('marketing_consents', ['customer_id' => $ticked->customer_id, 'channel' => 'email', 'status' => 'granted', 'source' => 'Booking '.$ticked->reference]);

        $c = $plain->customer;
        $this->actingAs($this->admin)->post(route('customers.consent', $c), ['channel' => 'whatsapp', 'granted' => 1])->assertSessionHasErrors('how');
        $this->actingAs($this->admin)->post(route('customers.consent', $c), ['channel' => 'whatsapp', 'granted' => 1, 'how' => 'asked by phone'])->assertRedirect();
        $this->assertTrue((bool) $c->fresh()->whatsapp_opt_in);
        $this->assertSame('Recorded by Jenn Manager: asked by phone', MarketingConsent::where('customer_id', $c->id)->latest('id')->value('source'));
    }

    public function test_the_signed_unsubscribe_link_works_in_one_click_and_cannot_be_forged(): void
    {
        $c = $this->customer('Ana');
        Consent::set($c, 'whatsapp', true, 'Test');
        $url = Consent::unsubscribeUrl($c);

        $this->get($url)->assertOk()->assertSee('Stop promotional emails?');
        $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
        $this->post($url)->assertOk()->assertSee('You are unsubscribed.'); // no CSRF token: mail apps' one-click
        $this->assertFalse((bool) $c->fresh()->marketing_opt_in);
        $this->assertTrue((bool) $c->fresh()->whatsapp_opt_in);
        $this->post($url, ['all' => 1])->assertOk();
        $this->assertFalse((bool) $c->fresh()->whatsapp_opt_in);
        $this->assertSame(['email', 'whatsapp'], MarketingConsent::where('customer_id', $c->id)->where('status', 'withdrawn')->where('source', 'Unsubscribe link')->orderBy('channel')->pluck('channel')->all());
    }

    public function test_pages_preview_and_permissions(): void
    {
        $this->customer('Ana', ['city' => 'Toronto']);
        $this->actingAs($this->admin)->post(route('segments.preview'), ['match' => 'all', 'rules' => [['field' => 'city', 'op' => 'is', 'value' => 'Toronto']]])
            ->assertOk()->assertJson(['total' => 1, 'eligible' => 1])->assertJsonPath('people.0.name', 'Ana L');
        $this->actingAs($this->admin)->post(route('segments.store'), ['name' => 'Toronto', 'match' => 'all', 'rules' => [['field' => 'city', 'op' => 'is', 'value' => 'Toronto']]])->assertRedirect();
        $this->actingAs($this->admin)->get(route('segments.index'))->assertOk()->assertSee('City is Toronto');
        $this->actingAs($this->admin)->get(route('segments.edit', \App\Models\Segment::sole()))->assertOk();
        $this->actingAs($this->admin)->post(route('suppressions.store'), ['values' => "x@example.com, 416-555-0101\nbad", 'reason' => 'asked'])->assertRedirect()->assertSessionHas('message', '2 addresses added to do-not-contact.');
        $this->assertSame(['4165550101', 'x@example.com'], MarketingSuppression::orderBy('value')->pluck('value')->all());
        $this->actingAs($this->admin)->get(route('customers.show', Customer::first()))->assertOk()->assertSee('Record consent');

        foreach (['Tour Leader', 'Content Manager', 'Referral Partner'] as $role) {
            $u = User::factory()->create();
            $u->assignRole($role);
            $this->actingAs($u)->get(route('segments.index'))->assertForbidden();
            $this->actingAs($u)->get(route('suppressions.index'))->assertForbidden();
        }
    }
}
