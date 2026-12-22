<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Tour;
use App\Models\User;
use App\Support\Charts;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Sprint notes 27–28: dashboard trends and the Charts page. */
class SprintChartsTest extends TestCase
{
    use RefreshDatabase;

    public function test_figures_are_bucketed_in_toronto_time_and_shown_as_chart_table_and_csv(): void
    {
        $this->seed(CmsPermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $tour = Tour::create(['duration_days' => 1, 'duration_nights' => 0, 'status' => 'published', 'en' => ['name' => 'Niagara', 'slug' => 'niagara']]);
        $book = function (string $utc, int $people) use ($tour) {
            $b = Booking::create(['tour_id' => $tour->id, 'type' => 'tour', 'status' => 'new', 'first_name' => 'A', 'last_name' => 'B', 'email' => uniqid().'@example.com', 'phone' => '1', 'participant_count' => $people, 'currency' => 'CAD', 'total_amount' => 100 * $people, 'deposit_amount' => 0]);
            $b->forceFill(['created_at' => Carbon::parse($utc, 'UTC')])->saveQuietly();
        };
        $book('2026-11-02 03:00:00', 2); // Nov 1, 10 PM in Toronto
        $book('2026-11-02 15:00:00', 3);
        $series = Charts::series('passengers', Carbon::parse('2026-11-01', 'America/Toronto'), Carbon::parse('2026-11-02', 'America/Toronto'), 'day');
        $this->assertSame([['key' => '2026-11-01', 'label' => 'Nov 1', 'value' => 2.0], ['key' => '2026-11-02', 'label' => 'Nov 2', 'value' => 3.0]], $series);

        Lead::create(['lead_stage_id' => LeadStage::byKey('new')->id, 'type' => 'booking', 'first_name' => 'L', 'email' => 'l@example.com', 'source' => 'instagram']);
        $this->assertSame([['label' => 'Instagram', 'value' => 1]], Charts::leadSources());

        $this->actingAs($admin)->get(route('charts.index', ['metric' => 'booked_revenue', 'group' => 'month', 'from' => '2026-10-01', 'to' => '2026-12-31']))
            ->assertOk()->assertSee('Booked revenue per month')->assertSee('CA$500', false)->assertSee('dtBarChart', false);
        $csv = $this->get(route('charts.index', ['metric' => 'passengers', 'group' => 'month', 'from' => '2026-11-01', 'to' => '2026-11-30', 'export' => 'csv']))->streamedContent();
        $this->assertStringContainsString("\"Nov 2026\",5", $csv);
        $this->get(route('home.classic'))->assertOk()->assertSee('Bookings per week')->assertSee('Where leads came from');

        $staff = User::factory()->create();
        $staff->givePermissionTo('list-leads');
        $this->actingAs($staff)->get(route('charts.index', ['metric' => 'booked_revenue']))->assertSessionHasErrors('metric');
        $this->get(route('charts.index'))->assertOk()->assertSee('New leads per week');
    }
}
