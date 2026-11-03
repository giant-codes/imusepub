<?php

namespace App\Console\Commands;

use App\Support\RankScore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Backfills questions.rank_score = reply_count*3 + answer_count*2 + like_count.
 *
 * Chunked by id range so it can run on a live table. Run after the migration, and again
 * if you ever batch-import content.
 */
class BackfillRankScore extends Command
{
    protected $signature = 'seo:rank-backfill {--chunk=500}';

    protected $description = 'Recompute questions.rank_score for hub ordering';

    public function handle(): int
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $total = DB::table('questions')->count();
        $max = (int) DB::table('questions')->max('id');

        $this->line("questions: {$total}, chunk size: {$chunk}");

        $started = microtime(true);
        $updated = 0;
        $chunks = 0;

        for ($from = 1; $from <= $max; $from += $chunk) {
            $to = $from + $chunk - 1;
            $updated += DB::update($this->sql().' WHERE q.id BETWEEN ? AND ?', [$from, $to]);
            $chunks++;
        }

        $elapsed = microtime(true) - $started;
        $this->info(sprintf('%d rows across %d chunks in %.1fs', $updated, $chunks, $elapsed));

        return self::SUCCESS;
    }

    private function sql(): string
    {
        return 'UPDATE questions AS q SET q.rank_score = '.RankScore::expression();
    }
}
