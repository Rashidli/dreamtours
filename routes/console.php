<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Seat numbers go out 1–2 days before departure. Requires the standard
// `* * * * * php artisan schedule:run` cron entry on the server.
Illuminate\Support\Facades\Schedule::command('bookings:send-seat-notices --days=2')->dailyAt('09:00')->timezone('America/Toronto');
// Balance and other reminder rules (Messages › Reminder rules), once a day in the morning, Toronto time.
Illuminate\Support\Facades\Schedule::command('messages:run-rules')->dailyAt('09:00')->timezone('America/Toronto');
// Trip-day reminders (Day plan › trip alerts): checked every minute; each one only in its own 5-minute window.
Illuminate\Support\Facades\Schedule::command('trip:send-reminders')->everyMinute()->withoutOverlapping();
// Scheduled marketing campaigns (Marketing › Campaigns).
Illuminate\Support\Facades\Schedule::command('campaigns:dispatch-due')->everyMinute()->withoutOverlapping();
// System health (Admin › System health): scheduler heartbeat + queue worker ping, and a daily database dump.
Illuminate\Support\Facades\Schedule::command('health:tick')->everyMinute();
Illuminate\Support\Facades\Schedule::command('backup:database')->dailyAt('03:30')->timezone('America/Toronto')->withoutOverlapping();
// Finished tours with "Move to Draft when finished" (tour editor › Publish) go to Draft after their last date.
Illuminate\Support\Facades\Schedule::command('tours:auto-draft')->dailyAt('00:15')->timezone('America/Toronto');
// Seat holds past their deadline (without a payment screenshot) release their seats (Admin › Seat holds).
Illuminate\Support\Facades\Schedule::call(fn () => App\Support\SeatHolds::expireDue())->name('seat-holds:expire')->everyMinute()->withoutOverlapping();
// Spam-protection log (Admin › Spam protection) keeps 180 days.
Illuminate\Support\Facades\Schedule::call(fn () => Illuminate\Support\Facades\DB::table('abuse_events')->where('created_at', '<', now()->subDays(180))->delete())->name('abuse-events:prune')->daily();
// Dashboard alert rules (Dashboard Settings › Alerts): open / resolve alerts and email their recipients. Without the cron
// they are checked at most every 5 minutes when staff open the dashboard.
Illuminate\Support\Facades\Schedule::command('dashboard:alerts')->everyFiveMinutes()->withoutOverlapping();
