<?php

namespace App\Console\Commands;

use App\Support\Campaigns;
use Illuminate\Console\Command;

/** Starts scheduled campaigns whose time has come (CRM §19). */
class DispatchCampaigns extends Command
{
    protected $signature = 'campaigns:dispatch-due';

    protected $description = 'Start scheduled email campaigns that are due';

    public function handle(): int
    {
        $n = Campaigns::dispatchDue();
        if ($n) {
            $this->info("$n campaign emails queued.");
        }

        return self::SUCCESS;
    }
}
