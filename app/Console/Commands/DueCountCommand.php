<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Prints the number of due, unpublished scheduled rows. Used by pubtick.sh as a staleness alarm:
 * a deep backlog means ticks cannot keep up, or nothing is driving them at all.
 */
class DueCountCommand extends Command
{
    protected $signature = 'realism:due';

    protected $description = 'Print the due (unpublished, past-due) scheduled row count';

    public function handle(): int
    {
        $this->line((string) DB::table('scheduled_discussions')
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())
            ->count());

        return self::SUCCESS;
    }
}
