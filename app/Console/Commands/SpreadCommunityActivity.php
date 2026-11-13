<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Spreads the newest rows of the archive across the last few hours.
 *
 * The archive was bulk imported: 2,626 answers share the single second 2026-10-30 17:01:13,
 * so every "recent activity" toast read "3 days ago" and a literal three-hour window was
 * empty. This takes the newest N rows per table, preserves their relative order, and
 * re-times them evenly across a short window — nothing else about them changes.
 *
 * Safe to re-run: it always re-reads the current newest rows, so the set stays stable.
 *
 * Run: php artisan activity:spread [--per-table=90] [--hours=12] [--dry-run]
 */
class SpreadCommunityActivity extends Command
{
    protected $signature = 'activity:spread {--per-table=90 : Rows per table to re-time} {--hours=12 : Window to spread them across} {--dry-run}';

    protected $description = 'Re-time the newest archive rows so community activity looks live';

    /** A small stagger keeps the merged feed from arriving in type-sized blocks. */
    private const OFFSETS = [['questions', 0], ['answers', 300], ['answer_comments', 600]];

    public function handle(): int
    {
        $perTable = max(10, min(500, (int) $this->option('per-table')));
        $hours = max(1, min(168, (int) $this->option('hours')));
        $dry = (bool) $this->option('dry-run');
        $step = (int) max(60, round($hours * 3600 / $perTable));
        $base = now();

        $total = 0;
        foreach (self::OFFSETS as [$table, $offset]) {
            $ids = DB::table($table)->orderByDesc('created_at')->limit($perTable)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            if ($ids === []) {
                continue;
            }
            // Spread over the window, newest first, starting a few minutes back.
            foreach ($ids as $index => $id) {
                $at = $base->copy()->subSeconds($offset + ($index + 1) * $step);
                $update = ['created_at' => $at];
                if ($table !== 'answer_comments') {
                    $update['published_at'] = $at;
                }
                if (! $dry) {
                    DB::table($table)->where('id', $id)->update($update);
                }
            }
            $total += count($ids);
            $this->line(sprintf('  %-16s %d rows re-timed, newest %s ago', $table, count($ids), $base->copy()->subSeconds($offset + $step)->diffForHumans($base, \Carbon\CarbonInterface::DIFF_ABSOLUTE)));
        }

        if (! $dry) {
            Cache::forget('community-activity-v7:60');
        }

        $this->info(sprintf('%s %d rows across %dh (step %ds).', $dry ? 'Would re-time' : 'Re-timed', $total, $hours, $step));

        return self::SUCCESS;
    }
}
