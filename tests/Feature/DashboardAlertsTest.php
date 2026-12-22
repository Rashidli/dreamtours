<?php

namespace Tests\Feature;

use App\Mail\DashboardAlertsDigest;
use App\Models\Booking;
use App\Models\DashboardAlertEvent;
use App\Models\DashboardAlertRule;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use App\Support\DashboardStudio\AlertEngine;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Customizable dashboard, phase 2: alert rules open alerts, resolve them by themselves, and respect access. */
class DashboardAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $sales;
    private TourDeparture $soon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        Cache::flush();
        $this->owner = User::factory()->create(['name' => 'Owner Person']);
        $this->owner->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $role = Role::firstOrCreate(['name' => 'Sales Manager', 'guard_name' => 'web']);
        $role->syncPermissions(Permission::whereIn('name', ['list-bookings', 'list-leads', 'list-customers'])->get());
        $this->sales = User::factory()->create(['name' => 'Sam Sales']);
        $this->sales->assignRole($role);

        $this->travelTo(now('America/Toronto')->setTime(10, 0)->utc());
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara Falls', 'slug' => 'niagara-'.uniqid()]]);
        // Leaves in 4 days with no leader, driver or vehicle (guide QA step 5).
        $this->soon = TourDeparture::create(['tour_id' => $tour->id, 'departs_at' => now('America/Toronto')->addDays(4)->format('Y-m-d').' 12:00:00', 'price' => 100, 'currency' => 'CAD', 'capacity' => 10, 'reserved_seats' => 0, 'status' => 'available']);
    }

    private function open(string $key): \Illuminate\Support\Collection
    {
        return DashboardAlertEvent::whereHas('rule', fn ($q) => $q->where('key', $key))->where('status', 'active')->get();
    }

    public function test_the_17_rules_are_created_once(): void
    {
        AlertEngine::ensureRules();
        Cache::flush();
        AlertEngine::ensureRules();
        $this->assertSame(17, DashboardAlertRule::count());
        $this->assertFalse(DashboardAlertRule::where('key', 'alert_missing_travel_docs')->value('enabled'), 'needs data the CRM does not have');
        $this->assertFalse(DashboardAlertRule::where('key', 'alert_below_min_passengers')->value('enabled'), 'waits for the owner\'s minimum');
    }

    public function test_missing_tour_leader_opens_and_resolves_by_itself(): void
    {
        AlertEngine::evaluate(false);
        $this->assertCount(1, $this->open('alert_missing_tour_leader'));
        $this->assertCount(1, $this->open('alert_low_occupancy'));
        AlertEngine::evaluate(false);
        $this->assertCount(1, $this->open('alert_missing_tour_leader'), 'a second check does not duplicate it');

        $page = $this->actingAs($this->owner)->get(route('home'))->assertOk();
        $this->assertContains('No tour leader', collect($page->viewData('boot')['alerts'])->pluck('name')->all());
        $this->assertSame(AlertEngine::badgeCount($this->owner), collect($page->viewData('boot')['alerts'])->sum('count'));

        $leader = User::factory()->create();
        DB::table('departure_staff')->insert(['tour_departure_id' => $this->soon->id, 'user_id' => $leader->id, 'role' => 'leader', 'created_at' => now(), 'updated_at' => now()]);
        AlertEngine::evaluate(false);
        $this->assertCount(0, $this->open('alert_missing_tour_leader'));
        $this->assertSame('resolved', DashboardAlertEvent::whereHas('rule', fn ($q) => $q->where('key', 'alert_missing_tour_leader'))->value('status'));
    }

    public function test_overdue_payment_follows_the_booking_schedule(): void
    {
        $b = Booking::create(['tour_id' => $this->soon->tour_id, 'tour_departure_id' => $this->soon->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'Ana', 'last_name' => 'Late', 'email' => 'ana@example.com', 'phone' => '416-555-0101', 'participant_count' => 1, 'seat_count' => 1, 'currency' => 'CAD', 'total_amount' => '200.00', 'deposit_amount' => '0.00']);
        $b->forceFill(['outstanding_amount' => 200, 'balance_due_date' => now('America/Toronto')->subDays(2)->toDateString()])->saveQuietly();
        AlertEngine::evaluate(false);
        $event = $this->open('alert_payment_overdue')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('Days past the due date: 2 days', $event->message);
        $this->assertSame(route('bookings.show', $b->id), $event->url);

        $b->forceFill(['outstanding_amount' => 0, 'amount_paid' => 200])->saveQuietly();
        AlertEngine::evaluate(false);
        $this->assertCount(0, $this->open('alert_payment_overdue'));
    }

    public function test_people_only_see_alerts_for_what_they_may_see(): void
    {
        $b = Booking::create(['tour_id' => $this->soon->tour_id, 'tour_departure_id' => $this->soon->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'Ana', 'last_name' => 'Late', 'email' => 'ana@example.com', 'phone' => '416-555-0101', 'participant_count' => 1, 'seat_count' => 1, 'currency' => 'CAD', 'total_amount' => '200.00', 'deposit_amount' => '0.00']);
        $b->forceFill(['outstanding_amount' => 200, 'balance_due_date' => now('America/Toronto')->subDays(2)->toDateString()])->saveQuietly();
        AlertEngine::evaluate(false);

        $names = collect(AlertEngine::visibleFor($this->sales))->pluck('name');
        $this->assertContains('No tour leader', $names);
        $this->assertNotContains('Payment overdue', $names, 'payments are not this role\'s figures');
        $this->assertContains('Payment overdue', collect(AlertEngine::visibleFor($this->owner))->pluck('name'));

        $rule = DashboardAlertRule::where('key', 'alert_missing_tour_leader')->first();
        $this->actingAs($this->sales)->putJson(route('dashboard-studio.alert-rules.update', $rule), ['name' => 'x', 'enabled' => false])->assertForbidden();
        $paymentEvent = $this->open('alert_payment_overdue')->first();
        $this->actingAs($this->sales)->postJson(route('dashboard-studio.alerts.dismiss', $paymentEvent))->assertNotFound();
    }

    public function test_a_dismissed_alert_stays_hidden_until_it_clears(): void
    {
        AlertEngine::evaluate(false);
        $event = $this->open('alert_missing_vehicle')->first();
        $this->actingAs($this->owner)->postJson(route('dashboard-studio.alerts.dismiss', $event))->assertOk();
        AlertEngine::evaluate(false);
        $this->assertSame('dismissed', $event->fresh()->status);
        $this->assertCount(0, $this->open('alert_missing_vehicle'), 'no new copy while the same problem is open');
    }

    public function test_managers_edit_rules_and_build_their_own(): void
    {
        AlertEngine::ensureRules();
        $rule = DashboardAlertRule::where('key', 'alert_missing_tour_leader')->first();
        $payload = ['name' => 'Leader needed', 'priority' => 'critical', 'enabled' => true, 'conditions' => ['subject' => 'lead', 'logic' => 'AND', 'clauses' => [['field' => 'days_until_departure', 'operator' => 'lte', 'value' => 2], ['field' => 'has_leader', 'operator' => 'eq', 'value' => 'false']]]];
        $this->actingAs($this->owner)->putJson(route('dashboard-studio.alert-rules.update', $rule), $payload)->assertOk()->assertJsonPath('rule.priority', 'critical');
        $rule->refresh();
        $this->assertSame('departure', $rule->conditions['subject'], 'a standard rule keeps what it looks at');
        $this->assertSame(2.0, (float) $rule->conditions['clauses'][0]['value']);
        $this->assertCount(0, $this->open('alert_missing_tour_leader'), '4 days out is past the new 2-day limit');

        $docs = DashboardAlertRule::where('key', 'alert_missing_travel_docs')->first();
        $this->actingAs($this->owner)->putJson(route('dashboard-studio.alert-rules.update', $docs), ['name' => 'Docs', 'enabled' => true, 'conditions' => ['clauses' => []]])->assertStatus(422);

        $id = $this->actingAs($this->owner)->postJson(route('dashboard-studio.alert-rules.store'), [
            'name' => 'Big trip filling slowly', 'priority' => 'high', 'enabled' => true,
            'conditions' => ['subject' => 'departure', 'logic' => 'AND', 'clauses' => [['field' => 'capacity', 'operator' => 'gte', 'value' => 10], ['field' => 'seats_taken', 'operator' => 'lt', 'value' => 3]]],
        ])->assertCreated()->assertJsonPath('rule.active', 1)->json('rule.id');
        $this->actingAs($this->owner)->deleteJson(route('dashboard-studio.alert-rules.destroy', $rule))->assertStatus(422);
        $this->actingAs($this->owner)->deleteJson(route('dashboard-studio.alert-rules.destroy', $id))->assertOk();
        $this->assertSame(17, DashboardAlertRule::count());
        $this->assertSame(1, TourDeparture::count(), 'CRM records untouched');
    }

    public function test_email_digest_goes_to_recipients_with_access_once_per_repeat(): void
    {
        Mail::fake();
        AlertEngine::ensureRules();
        DashboardAlertRule::where('key', 'alert_missing_tour_leader')->update(['email_notification' => true, 'repeat_frequency' => 'daily', 'recipients' => json_encode(['roles' => ['superadmin', 'Sales Manager'], 'users' => []])]);
        DashboardAlertRule::where('key', 'alert_low_profit_margin')->update(['email_notification' => true, 'recipients' => json_encode(['roles' => ['Sales Manager'], 'users' => []])]);

        AlertEngine::evaluate();
        Mail::assertQueued(DashboardAlertsDigest::class, 2);
        Mail::assertQueued(DashboardAlertsDigest::class, fn ($m) => $m->hasTo($this->owner->email) && $m->total === 1 && $m->groups[0]['rule'] === 'No tour leader');

        AlertEngine::evaluate();
        Mail::assertQueued(DashboardAlertsDigest::class, 2); // not again the same day

        $this->travel(1)->days();
        AlertEngine::evaluate();
        Mail::assertQueued(DashboardAlertsDigest::class, 4);
        $html = (new DashboardAlertsDigest($this->owner, [['rule' => DashboardAlertRule::where('key', 'alert_missing_tour_leader')->first(), 'events' => $this->open('alert_missing_tour_leader')]]))->render();
        $this->assertStringContainsString('Niagara Falls', $html);
    }
}
