<?php

namespace App\Console\Commands;

use App\Support\TripDay;
use Illuminate\Console\Command;

/** Trip-day reminders that are due this minute (CRM §13): before departure and before the bus leaves each stop. */
class SendTripReminders extends Command
{
    protected $signature = 'trip:send-reminders';

    protected $description = 'Queue the trip-day reminders due now (dates with trip alerts on)';

    public function handle(): int
    {
        $n = TripDay::sendDue();
        if ($n) {
            $this->info("$n reminders queued.");
        }

        return self::SUCCESS;
    }
}
