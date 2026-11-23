<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Populates answers.body_hash / answer_comments.body_hash in resumable id batches.
 * Server-side MD5 so no row travels to PHP.
 */
class RealismArchiveHashCommand extends Command
{
    protected $signature = 'realism:archive:hash {--chunk=20000} {--table=both : answers|comments|both}';

    protected $description = 'Backfill body_hash columns for duplicate detection';

    public function handle(): int
    {
        $tables = match ((string) $this->option('table')) {
            'answers' => ['answers'],
            'comments' => ['answer_comments'],
            default => ['answers', 'answer_comments'],
        };

        foreach ($tables as $table) {
            $max = (int) DB::table($table)->max('id');
            $after = 0;
            $done = 0;
            $chunk = max(1000, (int) $this->option('chunk'));

            while ($after < $max) {
                $to = $after + $chunk;
                $n = DB::update(
                    "UPDATE $table SET body_hash = MD5(LOWER(TRIM(body))) WHERE id > ? AND id <= ? AND (body_hash IS NULL OR body_hash = '')",
                    [$after, $to]
                );
                $done += $n;
                $after = $to;
                if ($after % ($chunk * 10) === 0) {
                    $this->line("  $table: hashed to id $after ($done rows)");
                }
            }
            $this->info("$table: $done row(s) hashed (max id $max).");
        }

        return self::SUCCESS;
    }
}
