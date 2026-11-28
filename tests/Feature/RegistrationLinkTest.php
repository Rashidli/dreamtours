<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\PickupPoint;
use App\Models\RegistrationLink;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\RegistrationLinks;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §18 secure registration links; AT-12: expires after 15 minutes, single use, keeps attribution. */
class RegistrationLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Tour $tour;
    private TourDeparture $trip;
    private PickupPoint $stop;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jenn Manager']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now()->addDays(20), 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $this->stop = PickupPoint::create(['address' => '65 Front St W', 'is_active' => true, 'en' => ['name' => 'Union Station']]);
        $this->trip->pickupPoints()->sync([$this->stop->id => ['sort_order' => 1]]);
    }

    /** Staff create a link; returns [link, url, token]. */
    private function link(array $options = []): array
    {
        [$link, $url] = RegistrationLinks::create($options['departure'] ?? $this->trip, $this->admin, $options);

        return [$link, $url, basename(parse_url($url, PHP_URL_PATH))];
    }

    private function form(array $over = []): array
    {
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

    public function test_a_link_opens_the_form_for_its_date_and_the_booking_keeps_the_link_and_source(): void
    {
        $other = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now()->addDays(30), 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        [$link, $url, $token] = $this->link(['source' => 'WhatsApp']);
        $this->assertSame(40, strlen($token));
        $this->assertNotSame($token, $link->token_hash, 'only a hash is searchable');
        $this->assertStringNotContainsString('maria', $url);

        $this->get($url)->assertRedirect(route('front.tours.book', ['niagara-falls', 'departure' => $this->trip->id]));
        $page = $this->get(route('front.tours.book', ['niagara-falls', 'departure' => $this->trip->id]))->assertOk()->assertSee('Private registration link.');
        $this->assertSame([$this->trip->id], collect($page->viewData('departuresPayload'))->pluck('id')->all(), 'only the link date can be chosen');

        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form(['tour_departure_id' => $other->id]))->assertSessionHasErrors('tour_departure_id');
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form())->assertRedirect();

        $booking = Booking::sole();
        $this->assertSame([$link->id, 'WhatsApp'], [$booking->registration_link_id, $booking->source]);
        $link->refresh();
        $this->assertSame([1, $booking->id], [$link->uses, $link->booking_id]);
        $this->assertSame('used', $link->state());
    }

    public function test_a_link_expires_exactly_after_its_lifetime(): void
    {
        [, $url] = $this->link();
        $this->travel(14)->minutes();
        $this->travel(59)->seconds();
        $this->get($url)->assertRedirect(); // 14:59 — still fine

        [, $late] = $this->link();
        $this->travel(15)->minutes();
        $this->travel(1)->seconds();
        $this->get($late)->assertStatus(410)->assertSee('This registration link has expired. Request a new link.');
    }

    public function test_after_opening_the_guest_has_the_grace_period_to_send_the_form_then_it_is_refused(): void
    {
        [$link, $url] = $this->link();
        $this->travel(10)->minutes();
        $this->get($url)->assertRedirect(); // opened at 10 min, inside the 15

        $this->travel(25)->minutes(); // 35 min after creation, 25 after opening: still inside the 30-minute grace
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());

        [, $url2] = $this->link(['single_use' => true]);
        $this->get($url2);
        $this->travel(31)->minutes();
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form(['email' => 'late@example.com']))
            ->assertSessionHasErrors(['registration_link' => RegistrationLinks::EXPIRED_MESSAGE]);
        $this->assertSame(1, Booking::count());
    }

    public function test_a_single_use_link_cannot_be_used_twice(): void
    {
        [, $url] = $this->link();
        $this->get($url);
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form())->assertRedirect();
        $this->get($url)->assertStatus(410)->assertSee(RegistrationLinks::EXPIRED_MESSAGE);
    }

    public function test_revoked_unknown_and_regenerated_links(): void
    {
        [$link, $url] = $this->link();
        $this->actingAs($this->admin)->post(route('registration-links.revoke', $link))->assertRedirect();
        auth()->logout();
        $this->get($url)->assertStatus(410)->assertSee(RegistrationLinks::EXPIRED_MESSAGE);
        $this->get(route('front.registration-link', str_repeat('a', 40)))->assertNotFound()->assertSee('This registration link is not valid');

        [$old, $oldUrl] = $this->link(['source' => 'Instagram']);
        $this->actingAs($this->admin)->post(route('registration-links.regenerate', $old))->assertRedirect()->assertSessionHas('new_link');
        auth()->logout();
        $new = RegistrationLink::latest('id')->first();
        $this->assertSame([$new->id, 'Instagram'], [$old->fresh()->replaced_by, $new->source]);
        $this->get($oldUrl)->assertStatus(410);
        $this->get(session('new_link')['url'] ?? RegistrationLinks::urlFor($new))->assertRedirect();
    }

    public function test_the_same_email_cannot_book_the_date_twice_through_a_link(): void
    {
        Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'Maria', 'last_name' => 'Lopez', 'email' => 'maria@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '150.00', 'deposit_amount' => '0.00']);
        [, $url] = $this->link(['single_use' => false]);
        $this->get($url);
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form())->assertSessionHasErrors('email');
    }

    public function test_a_private_tour_can_be_booked_only_through_a_link(): void
    {
        $this->tour->forceFill(['is_private' => true])->save();
        $this->get(route('front.tours.book', 'niagara-falls'))->assertRedirect(route('front.tours.show', 'niagara-falls'));
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form())->assertNotFound();

        [, $url] = $this->link();
        $this->get($url);
        $this->get(route('front.tours.book', ['niagara-falls', 'departure' => $this->trip->id]))->assertOk();
        $this->post(route('front.tours.book.store', 'niagara-falls'), $this->form())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());
    }

    public function test_a_known_customer_is_prefilled_from_the_server_not_the_url(): void
    {
        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => 'Alvarez', 'email' => 'ana@example.com']);
        $this->actingAs($this->admin)->post(route('registration-links.store'), ['tour_departure_id' => $this->trip->id, 'customer_email' => 'ana@example.com', 'source' => 'Phone call', 'single_use' => 1])
            ->assertRedirect()->assertSessionHas('new_link');
        $url = session('new_link')['url'];
        $this->assertStringNotContainsString('ana', strtolower($url));
        auth()->logout();
        $this->get($url);
        $this->get(route('front.tours.book', ['niagara-falls', 'departure' => $this->trip->id]))->assertOk()->assertSee('ana@example.com', false);
        $this->assertSame($customer->id, RegistrationLink::sole()->customer_id);
    }

    public function test_staff_pages_and_permissions(): void
    {
        [$link] = $this->link(['source' => 'WhatsApp']);
        $this->actingAs($this->admin)->get(route('registration-links.index', ['departure' => $this->trip->id]))->assertOk()->assertSee('WhatsApp')->assertSee('Copy')->assertSee('left to open');
        $this->actingAs($this->admin)->post(route('registration-links.settings'), ['minutes' => 20, 'grace' => 45])->assertRedirect();
        $this->assertSame(20, RegistrationLinks::minutes());

        $leader = User::factory()->create();
        $leader->assignRole('Tour Leader');
        $this->actingAs($leader)->get(route('registration-links.index'))->assertForbidden();
        $this->actingAs($leader)->post(route('registration-links.store'), ['tour_departure_id' => $this->trip->id])->assertForbidden();
    }
}
