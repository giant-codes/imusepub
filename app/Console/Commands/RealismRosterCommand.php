<?php

namespace App\Console\Commands;

use App\Services\Realism\RosterService;
use Illuminate\Console\Command;
use Throwable;

class RealismRosterCommand extends Command
{
    protected $signature = 'realism:roster {--limit= : Max new roster rows} {--backfill : Give thin authors a prior-answer trail} {--backfill-limit= : Max authors to backfill}';

    protected $description = 'Build the realism author roster from eligible real users';

    public function handle(RosterService $roster): int
    {
        try {
            $result = $roster->ensureRoster($this->option('limit') ? (int) $this->option('limit') : null);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Roster: {$result['total']} authors ({$result['added']} added). Eligible pool: {$result['eligible']}.");

        if ($this->option('backfill')) {
            $backfill = $roster->backfill($this->option('backfill-limit') ? (int) $this->option('backfill-limit') : null);
            $this->info("Backfill: {$backfill['answers']} answers across {$backfill['users']} author(s).");
        }

        return self::SUCCESS;
    }
}
