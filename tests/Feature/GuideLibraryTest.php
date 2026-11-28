<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DepartureStaff;
use App\Models\Destination;
use App\Models\Guide;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\Guides;
use App\Support\Messages;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Destination guide library: staff guides for leaders on their trips, published guest guides on the website. */
class GuideLibraryTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;
    private User $leader;
    private Destination $ontario;
    private Destination $niagara;
    private Tour $tour;
    private TourDeparture $trip;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(CmsPermissionSeeder::class);
        $this->editor = User::factory()->create();
        $this->editor->assignRole('Content Manager');
        $this->leader = User::factory()->create();
        $this->leader->assignRole('Tour Leader');
        $this->ontario = Destination::create(['type' => 'region', 'is_active' => 1, 'en' => ['name' => 'Ontario', 'slug' => 'ontario']]);
        $this->niagara = Destination::create(['type' => 'city', 'parent_id' => $this->ontario->id, 'is_active' => 1, 'en' => ['name' => 'Niagara', 'slug' => 'niagara']]);
        $this->tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'destination_id' => $this->niagara->id, 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $this->trip = TourDeparture::create(['tour_id' => $this->tour->id, 'departs_at' => now()->addDays(5), 'price' => 150, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        DepartureStaff::create(['tour_departure_id' => $this->trip->id, 'user_id' => $this->leader->id, 'role' => 'leader']);
    }

    public function test_a_staff_guide_for_a_parent_destination_reaches_the_leader_of_the_trip_only(): void
    {
        $this->actingAs($this->editor)->post(route('guides.store'), [
            'title' => 'Ontario bus parking', 'audience' => 'staff', 'destination_id' => $this->ontario->id,
            'body' => '<p>Bay 3 at Table Rock.</p><script>alert(1)</script><a href="javascript:alert(2)" onclick="x()">x</a>',
            'files' => [UploadedFile::fake()->create('parking-map.pdf', 120, 'application/pdf')],
        ])->assertRedirect();
        $guide = Guide::sole();
        $this->assertSame('<p>Bay 3 at Table Rock.</p><a href="#">x</a>', $guide->body);

        $this->actingAs($this->leader)->get(route('my-trips.show', $this->trip))->assertOk()->assertSee('Ontario bus parking')->assertSee('Bay 3 at Table Rock.')->assertSee('parking-map.pdf');
        $this->actingAs($this->leader)->get(route('guides.file', $guide->files->first()))->assertOk();

        $stranger = User::factory()->create();
        $stranger->assignRole('Tour Leader');
        $this->actingAs($stranger)->get(route('guides.file', $guide->files->first()))->assertForbidden();
        auth()->logout();
        $this->get(route('guides.file', $guide->files->first()))->assertForbidden();
        $this->get(route('front.guides.show', $guide->slug))->assertNotFound();
    }

    public function test_a_published_guest_guide_is_on_the_website_in_the_sitemap_and_in_messages(): void
    {
        $this->actingAs($this->editor)->post(route('guides.store'), ['title' => 'Niagara Falls visitor tips', 'audience' => 'guests', 'is_published' => 1, 'summary' => 'What to bring', 'body' => '<p>Bring a rain poncho.</p>', 'tour_ids' => [$this->tour->id]])->assertRedirect();
        $guide = Guide::sole();
        auth()->logout();
        $this->get('/guides/niagara-falls-visitor-tips')->assertOk()->assertSee('Bring a rain poncho.')->assertSee('What to bring');
        $this->get('/sitemap.xml')->assertSee('/guides/niagara-falls-visitor-tips');

        $booking = Booking::create(['tour_id' => $this->tour->id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'L', 'email' => 'ana@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '150.00', 'deposit_amount' => '0.00']);
        $this->assertSame('Niagara Falls visitor tips: '.url('/guides/niagara-falls-visitor-tips'), Messages::variables($booking)['Trip Guides']);

        $guide->update(['is_published' => false]);
        $this->get('/guides/niagara-falls-visitor-tips')->assertNotFound();
        $this->assertSame('', Messages::variables($booking->fresh())['Trip Guides']);
    }

    public function test_guides_belong_to_tours_by_destination_or_link_and_slugs_stay_unique(): void
    {
        $other = Destination::create(['type' => 'city', 'is_active' => 1, 'en' => ['name' => 'Ottawa', 'slug' => 'ottawa']]);
        Guide::create(['title' => 'Ottawa', 'slug' => Guides::slug('Ottawa'), 'audience' => 'staff', 'destination_id' => $other->id]);
        $linked = Guide::create(['title' => 'Ottawa', 'slug' => Guides::slug('Ottawa'), 'audience' => 'staff', 'destination_id' => $other->id]);
        $linked->tours()->attach($this->tour->id);
        $this->assertSame('ottawa-2', $linked->slug);
        $this->assertSame([$linked->id], Guides::forTour($this->tour)->pluck('id')->all());
    }

    public function test_who_may_manage_guides(): void
    {
        $sales = User::factory()->create();
        $sales->assignRole('Sales Manager');
        $this->actingAs($sales)->get(route('guides.index'))->assertOk();
        $this->actingAs($sales)->get(route('guides.create'))->assertForbidden();
        $this->actingAs($this->leader)->get(route('guides.index'))->assertForbidden();
        $this->actingAs($this->editor)->get(route('guides.create'))->assertOk();
    }
}
