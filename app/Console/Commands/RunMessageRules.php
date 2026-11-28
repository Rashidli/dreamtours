<?php

namespace App\Console\Commands;

use App\Models\MessageRule;
use App\Support\Messages;
use Illuminate\Console\Command;

/**
 * Sends today's automatic reminders (CRM §14). Safe to run more than once a day: each reminder has a
 * dedupe key (rule, booking, days before, trip date), so a guest never gets the same one twice.
 */
class RunMessageRules extends Command
{
    protected $signature = 'messages:run-rules {--rule= : Only this rule key}';

    protected $description = 'Queue the reminder messages that are due today (balance reminders …)';

    public function handle(): int
    {
        $rules = MessageRule::with('template')->where('is_active', true)->when($this->option('rule'), fn ($q, $key) => $q->where('key', $key))->get();
        foreach ($rules as $rule) {
            $s = Messages::runRule($rule);
            $this->info("{$rule->name}: {$s['queued']} queued, {$s['skipped']} skipped (not eligible or already sent).");
        }
        if ($rules->isEmpty()) {
            $this->line('No active reminder rules.');
        }

        return self::SUCCESS;
    }
}
