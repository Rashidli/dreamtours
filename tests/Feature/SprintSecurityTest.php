<?php

namespace Tests\Feature;

use App\Http\Middleware\FormGuard;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Destination;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Sprint notes 43–44 (spam protection), 46 (restore deleted records), 47 (regional managers). */
class SprintSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
    }

    protected function tearDown(): void
    {
        FormGuard::$requireStamp = null;
        parent::tearDown();
    }

    public function test_public_forms_refuse_bots_and_repeats_and_log_them(): void
    {
        FormGuard::$requireStamp = true;
        $form = fn (array $extra = []) => $this->from('/')->post(route('front.newsletter.store'), $extra + ['newsletter_email' => 'ana@example.com']);

        $form()->assertSessionHasErrors('form');                                                     // no page stamp
        $form(['_ft' => FormGuard::token()])->assertSessionHasErrors('form');                         // sent at once
        $form(['_ft' => 'forged'])->assertSessionHasErrors('form');
        $this->assertSame(0, Customer::count());

        $old = Crypt::encryptString((string) (time() - 30));
        $form(['_ft' => $old])->assertSessionHasNoErrors();
        $this->assertSame(1, Customer::count());
        $form(['_ft' => $old])->assertSessionHasErrors(['form' => 'We already received this — there is no need to send it again.']);
        $this->postJson('/visa-enquiries', ['full_name' => 'x'], ['X-Form-Ts' => FormGuard::token()])->assertStatus(422)->assertJsonPath('errors.form.0', 'That was very fast — please check the form and send it again.');

        $this->assertSame(['duplicate', 'no_token', 'too_fast'], DB::table('abuse_events')->distinct()->orderBy('reason')->pluck('reason')->all());
        $this->actingAs($this->admin)->get(route('abuse.index'))->assertOk()->assertSee('Sent too fast')->assertSee('127.0.0.1');
        $this->post(route('abuse.block'), ['ip' => '10.0.0.9', 'action' => 'block'])->assertRedirect();
        $this->assertSame(['10.0.0.9'], FormGuard::blocked());
        auth()->logout();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->from('/')->post(route('front.newsletter.store'), ['newsletter_email' => 'z@example.com', '_ft' => $old])->assertSessionHasErrors('form');
        $this->assertDatabaseHas('abuse_events', ['reason' => 'blocked_ip', 'ip' => '10.0.0.9']);
    }

    public function test_a_form_with_a_mistake_can_be_corrected_and_sent_again(): void
    {
        $this->from('/')->post(route('front.newsletter.store'), ['newsletter_email' => 'not-an-email'])->assertSessionHasErrors('newsletter_email');
        $this->from('/')->post(route('front.newsletter.store'), ['newsletter_email' => 'not-an-email'])->assertSessionHasErrors('newsletter_email')->assertSessionDoesntHaveErrors('form');
    }

    public function test_deleted_records_can_be_restored_by_an_admin(): void
    {
        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@example.com']);
        $lead = Lead::create(['lead_stage_id' => LeadStage::byKey('new')->id, 'customer_id' => $customer->id, 'type' => 'booking', 'first_name' => 'Ana', 'email' => 'ana@example.com', 'source' => 'website']);
        $lead->delete();
        $this->actingAs($this->admin)->get(route('trash.index'))->assertOk()->assertSee('Ana');
        $this->post(route('trash.restore', ['leads', $lead->id]))->assertRedirect();
        $this->assertFalse($lead->fresh()->trashed());
        $this->assertDatabaseHas('activity_logs', ['action' => 'restored']);

        $staff = User::factory()->create();
        $staff->givePermissionTo('list-leads');
        $this->actingAs($staff)->get(route('trash.index'))->assertForbidden();
    }

    public function test_a_regional_manager_only_sees_their_destinations_and_tours(): void
    {
        $north = Destination::create(['type' => 'city', 'is_active' => true, 'en' => ['name' => 'North', 'slug' => 'north']]);
        $south = Destination::create(['type' => 'city', 'is_active' => true, 'en' => ['name' => 'South', 'slug' => 'south']]);
        $mine = Tour::create(['destination_id' => $north->id, 'duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Northqx Trip', 'slug' => 'north-trip']]);
        $other = Tour::create(['destination_id' => $south->id, 'duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Southqx Trip', 'slug' => 'south-trip']]);
        $mk = fn (Tour $t, string $email) => tap(Booking::create(['tour_id' => $t->id, 'tour_departure_id' => TourDeparture::create(['tour_id' => $t->id, 'departs_at' => now()->addDays(9), 'price' => 50, 'currency' => 'CAD', 'capacity' => 20, 'reserved_seats' => 0, 'status' => 'available'])->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'G', 'last_name' => 'H', 'email' => $email, 'phone' => '1', 'participant_count' => 1, 'currency' => 'CAD', 'total_amount' => 50, 'deposit_amount' => 0]), fn ($b) => $b->forceFill(['customer_id' => Customer::create(['first_name' => ucfirst(strtok($email, '@')), 'last_name' => 'X', 'email' => $email])->id])->saveQuietly());
        $myBooking = $mk($mine, 'northguest@example.com');
        $otherBooking = $mk($other, 'southguest@example.com');

        $role = Role::where('name', 'Regional Manager')->firstOrFail();
        $role->givePermissionTo(['list-bookings', 'list-customers', 'list-tours', 'list-leads']); // the seeder creates these after the migration in tests
        $this->actingAs($this->admin)->post(route('users.store'), ['name' => 'Rita Region', 'email' => 'rita@example.com', 'password' => 'secret1234', 'role' => $role->name, 'destination_ids' => [$north->id]])->assertRedirect();
        $rita = User::where('email', 'rita@example.com')->sole();
        $this->assertSame([$north->id], DB::table('user_destinations')->where('user_id', $rita->id)->pluck('destination_id')->all());

        $this->actingAs($rita);
        $this->get(route('bookings.index'))->assertOk()->assertSee($myBooking->reference)->assertDontSee($otherBooking->reference);
        $this->get(route('bookings.show', $otherBooking))->assertNotFound();
        $this->get(route('customers.index'))->assertOk()->assertSee('Northguest')->assertDontSee('Southguest');
        $this->get(route('tours.index'))->assertOk()->assertSee('Northqx Trip')->assertDontSee('Southqx Trip');

        $this->actingAs($this->admin)->get(route('bookings.index'))->assertSee($otherBooking->reference);
    }
}
