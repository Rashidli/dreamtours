<?php

namespace App\Console\Commands;

use App\Support\DashboardStudio\AlertEngine;
use Illuminate\Console\Command;

class EvaluateDashboardAlerts extends Command
{
    protected $signature = 'dashboard:alerts {--no-email : Check the rules without sending notification emails}';
    protected $description = 'Check the dashboard alert rules: open new alerts, resolve the ones whose condition cleared, email recipients';

    public function handle(): int
    {
        $r = AlertEngine::evaluate(!$this->option('no-email'));
        $this->info("Dashboard alerts checked: {$r['opened']} opened, {$r['resolved']} resolved, {$r['active']} active.");

        return self::SUCCESS;
    }
}
