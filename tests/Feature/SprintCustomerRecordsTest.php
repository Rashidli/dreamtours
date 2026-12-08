<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Partner;
use App\Models\RegistrationLink;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\ContactFileConverter;
use App\Support\CustomerMerge;
use App\Support\Customers;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Sprint 1–2: repeat requests and returning customers (11, 12, 16, 34), imports (28), responsible people (25), partners (40). */
class SprintCustomerRecordsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private TourDeparture $trip;
    private TourDeparture $trip2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jenn']);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-falls']]);
        $tour2 = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Elora', 'slug' => 'elora']]);
        $this->trip = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now()->addDays(20), 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
        $this->trip2 = TourDeparture::create(['tour_id' => $tour2->id, 'departs_at' => now()->addDays(30), 'price' => 100, 'currency' => 'CAD', 'capacity' => 50, 'reserved_seats' => 0, 'status' => 'available']);
    }

    private function lead(Customer $c, TourDeparture $d, array $extra = []): Lead
    {
        return Lead::create($extra + ['lead_stage_id' => LeadStage::byKey('new')->id, 'customer_id' => $c->id, 'type' => 'booking', 'tour_id' => $d->tour_id, 'tour_departure_id' => $d->id, 'first_name' => $c->first_name, 'email' => $c->email, 'source' => 'website']);
    }

    public function test_a_repeat_request_and_a_returning_customer_are_flagged_on_the_lead(): void
    {
        $ana = Customer::create(['first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com']);
        $first = $this->lead($ana, $this->trip);
        $repeat = $this->lead($ana, $this->trip)->fresh();
        $this->assertSame([$first->id, false], [$repeat->duplicate_of_id, $repeat->returning_customer]);

        Booking::create(['customer_id' => $ana->id, 'tour_id' => $this->trip->tour_id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'confirmed', 'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '100.00', 'deposit_amount' => '0.00']);
        $other = $this->lead($ana, $this->trip2)->fresh();
        $this->assertSame([null, true], [$other->duplicate_of_id, $other->returning_customer], 'a second trip is a returning customer, not a new person');
        $this->assertSame(1, Customer::count());

        $this->actingAs($this->admin)->get(route('leads.show', $repeat))->assertOk()->assertSee('Repeat request — same trip as '.$first->reference);
        $this->get(route('leads.index', ['view' => 'list']))->assertOk()->assertSee('Returning')->assertSee('Repeat request');
    }

    public function test_a_different_name_on_a_known_email_is_kept_apart_and_offered_for_review(): void
    {
        $ana = Customers::match(['first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'family@example.com', 'phone' => '416-555-0101'], 'website');
        $same = Customers::match(['first_name' => 'ana', 'last_name' => 'Lopes', 'email' => 'family@example.com'], 'website');
        $this->assertSame($ana->id, $same->id, 'same first name: the same person');
        $leo = Customers::match(['first_name' => 'Leo', 'last_name' => 'Garcia', 'email' => 'family@example.com'], 'website');
        $this->assertNotSame($ana->id, $leo->id);
        $this->assertSame(['Ana', 'Lopez'], [$ana->fresh()->first_name, $ana->fresh()->last_name], 'the first customer is unchanged');

        $pair = CustomerMerge::suggestions()->first(fn ($p) => in_array('Same email', $p['reasons'], true));
        $this->assertNotNull($pair);
        $this->actingAs($this->admin)->get(route('customers.show', $ana))->assertOk()->assertSee('Possible same person')->assertSee('Leo Garcia');
        CustomerMerge::dismiss($ana, $leo, $this->admin->id);
        $this->get(route('customers.show', $ana))->assertDontSee('Possible same person');
    }

    public function test_contacts_import_from_vcard_and_word(): void
    {
        $vcf = "BEGIN:VCARD\r\nVERSION:3.0\r\nN:Lopez;Ana;;;\r\nFN:Ana Lopez\r\nTEL;TYPE=CELL:+1 416-555-0101\r\nEND:VCARD\r\nBEGIN:VCARD\r\nVERSION:2.1\r\nFN:Leo Garcia\r\nEMAIL:leo@example.com\r\nEND:VCARD\r\n";
        $this->assertSame([['Ana', 'Lopez', '', '+1 416-555-0101'], ['Leo', 'Garcia', 'leo@example.com', '']], ContactFileConverter::fromVcard($vcf));
        $this->assertSame([['Mia', 'Chen', 'mia@example.com', '647-555-0102']], ContactFileConverter::fromLines(['Customer list', 'Mia Chen – mia@example.com – 647-555-0102']));

        Storage::fake('local');
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="w"><w:body><w:p><w:r><w:t>Mia Chen, mia@example.com, 647-555-0102</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $this->actingAs($this->admin)->post(route('customer-imports.store'), ['file' => new UploadedFile($path, 'list.docx', null, null, true)])->assertRedirect();
        $import = \App\Models\CustomerImport::latest('id')->first();
        $this->assertSame(ContactFileConverter::HEADER, $import->columns);
        $this->post(route('customer-imports.store'), ['file' => UploadedFile::fake()->createWithContent('contacts.vcf', $vcf)])->assertRedirect();
        $this->assertSame(2, \App\Models\CustomerImport::count());
    }

    public function test_partners_are_found_by_search_and_a_partner_login_only_sees_its_own_records(): void
    {
        $a = Partner::create(['code' => 'ALPHA1', 'name' => 'Alpha Travel', 'status' => 'active']);
        $b = Partner::create(['code' => 'BETA22', 'name' => 'Beta Tours', 'status' => 'active']);
        $this->actingAs($this->admin)->get(route('admin.search', ['q' => 'alpha']))->assertOk()->assertSee('Alpha Travel');

        $mine = tap(Customer::create(['first_name' => 'Minnaqx', 'last_name' => 'A', 'email' => 'mine@example.com']))->forceFill(['partner_id' => $a->id])->save() ? Customer::where('email', 'mine@example.com')->first() : null;
        $theirs = Customer::create(['first_name' => 'Theirqx', 'last_name' => 'B', 'email' => 'theirs@example.com']);
        $theirs->forceFill(['partner_id' => $b->id])->save();
        $ours = Customer::create(['first_name' => 'Ourqx', 'last_name' => 'DT', 'email' => 'ours@example.com']);
        $myLead = $this->lead($mine, $this->trip);
        $myLead->forceFill(['partner_id' => $a->id])->saveQuietly();
        $otherLead = $this->lead($ours, $this->trip);

        $user = User::factory()->create(['partner_id' => $a->id]);
        $user->givePermissionTo(['list-leads', 'list-customers', 'manage-registration-links']);
        $this->actingAs($user);
        $this->get(route('customers.index'))->assertOk()->assertSee('Minnaqx')->assertDontSee('Theirqx')->assertDontSee('Ourqx');
        $this->get(route('customers.show', $theirs))->assertNotFound();
        $this->get(route('leads.show', $myLead))->assertOk();
        $this->get(route('leads.show', $otherLead))->assertNotFound();

        $this->post(route('registration-links.store'), ['tour_departure_id' => $this->trip->id])->assertRedirect();
        $this->assertSame($a->id, RegistrationLink::withoutGlobalScopes()->latest('id')->value('partner_id'), 'a link the partner creates is theirs');
    }

    public function test_the_booking_records_who_sold_and_who_approved_it(): void
    {
        $seller = User::factory()->create(['name' => 'Sam Seller']);
        $booking = Booking::create(['tour_id' => $this->trip->tour_id, 'tour_departure_id' => $this->trip->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com', 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => '100.00', 'deposit_amount' => '0.00']);
        $this->assertNull($booking->sold_by, 'a website booking has no seller');
        $this->actingAs($this->admin)->put(route('bookings.update', $booking), ['status' => 'confirmed', 'sold_by' => $seller->id, 'capacity_override' => 1])->assertRedirect();
        $booking->refresh();
        $this->assertSame([$seller->id, $this->admin->id], [$booking->sold_by, $booking->approved_by]);
        $this->assertNotNull($booking->approved_at);
        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('Approved by <strong>Jenn</strong>', false);
    }
}
