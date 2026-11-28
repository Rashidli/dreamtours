<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SystemHealth;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §25: error reporting, scheduled-job health, queue health. */
class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    private function check(string $label): array
    {
        return collect(SystemHealth::checks())->firstWhere('label', $label);
    }

    public function test_reported_errors_are_grouped_counted_alerted_and_come_back_after_being_fixed(): void
    {
        $this->seed(CmsPermissionSeeder::class);
        $boom = fn () => report(new \RuntimeException('Payment total mismatch'));
        $boom();
        $boom();
        $row = DB::table('system_errors')->sole();
        $this->assertSame([2, 'Payment total mismatch'], [(int) $row->count, $row->message]);
        $this->assertSame(1, DB::table('staff_alerts')->where('type', 'system_error')->count(), 'one alert, not one per occurrence');

        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->actingAs($admin)->get(route('system-health.index'))->assertOk()->assertSee('RuntimeException')->assertSee('× 2', false);
        $this->post(route('system-health.resolve', $row->id))->assertRedirect();
        $this->get(route('system-health.index'))->assertSee('No open errors.');

        $boom();
        $this->assertNull(DB::table('system_errors')->value('resolved_at'), 'it came back');
        $this->assertSame(2, DB::table('staff_alerts')->where('type', 'system_error')->count());

        $leader = User::factory()->create();
        $leader->assignRole('Tour Leader');
        $this->actingAs($leader)->get(route('system-health.index'))->assertForbidden();
    }

    public function test_scheduler_jobs_and_queue_report_their_state(): void
    {
        $this->assertSame('fail', $this->check('Scheduler (cron)')['state']);
        $this->assertStringContainsString('cron entry', $this->check('Scheduler (cron)')['detail']);

        $this->artisan('health:tick')->assertSuccessful();
        $this->assertSame('ok', $this->check('Scheduler (cron)')['state']);

        $task = app(Schedule::class)->command('trip:send-reminders');
        $task->exitCode = 0;
        event(new ScheduledTaskFinished($task, 0.2));
        $this->assertSame('ok', $this->check('Trip-day reminders')['state']);

        $this->travel(2)->seconds();
        event(new ScheduledTaskFailed($task, new \RuntimeException('SMTP down')));
        $this->assertSame('fail', $this->check('Trip-day reminders')['state']);
        $this->assertStringContainsString('SMTP down', $this->check('Trip-day reminders')['detail']);

        (new \App\Jobs\QueuePing())->handle();
        $this->assertSame('ok', $this->check('Queue worker (emails)')['state']);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(30)->timestamp, 'created_at' => now()->subMinutes(30)->timestamp]);
        $this->assertSame('fail', $this->check('Queue worker (emails)')['state'], 'a job waiting 30 minutes means the worker is down');

        $this->assertSame('warn', $this->check('Email sending')['state']); // tests use the array/log mailer
    }
}
