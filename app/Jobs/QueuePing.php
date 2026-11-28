<?php

namespace App\Jobs;

use App\Support\SystemHealth;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Proves the queue worker is alive: queued every 5 minutes by health:tick, it records a heartbeat when run. */
class QueuePing implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        SystemHealth::beat('queue');
    }
}
