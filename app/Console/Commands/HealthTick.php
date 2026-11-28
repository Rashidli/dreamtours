<?php

namespace App\Console\Commands;

use App\Jobs\QueuePing;
use App\Support\SystemHealth;
use Illuminate\Console\Command;

/** Every minute: the scheduler is alive; every 5 minutes: ask the queue worker to check in. */
class HealthTick extends Command
{
    protected $signature = 'health:tick';

    protected $description = 'Record that the scheduler runs, and ping the queue worker';

    public function handle(): int
    {
        SystemHealth::beat('scheduler');
        if ((int) now()->format('i') % 5 === 0) {
            QueuePing::dispatch();
        }

        return self::SUCCESS;
    }
}
