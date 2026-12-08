<?php

namespace App\Console\Commands;

use App\Support\AutoDraft;
use Illuminate\Console\Command;

class AutoDraftTours extends Command
{
    protected $signature = 'tours:auto-draft';

    protected $description = 'Move finished tours with "Move to Draft when finished" to Draft';

    public function handle(): int
    {
        foreach (AutoDraft::run() as $name) {
            $this->line("Moved to Draft: $name");
        }

        return self::SUCCESS;
    }
}
