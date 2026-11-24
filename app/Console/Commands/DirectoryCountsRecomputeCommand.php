<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Materialise users.question_count / answer_count for the /people directory sort. */
class DirectoryCountsRecomputeCommand extends Command
{
    protected $signature = 'directory:recompute {--chunk=500}';

    protected $description = 'Recompute the denormalised directory counts on users';

    public function handle(): int
    {
        $chunk = max(50, (int) $this->option('chunk'));
        $max = (int) DB::table('users')->max('id');
        $done = 0;

        for ($after = 0; $after <= $max; $after += $chunk) {
            $ids = DB::table('users')->where('id', '>', $after)->orderBy('id')->limit($chunk)->pluck('id');
            if ($ids->isEmpty()) {
                continue;
            }
            $in = implode(',', $ids->map(fn ($i) => (int) $i)->all());
            DB::update('UPDATE users u SET
                u.question_count = (SELECT COUNT(*) FROM questions q
                    WHERE q.user_id = u.id AND q.published_at IS NOT NULL AND q.published_at <= NOW() AND q.hidden_at IS NULL),
                u.answer_count = (SELECT COUNT(*) FROM answers a
                    JOIN questions q2 ON q2.id = a.question_id
                    WHERE a.user_id = u.id AND a.published_at IS NOT NULL AND a.published_at <= NOW()
                      AND a.hidden_at IS NULL AND a.removed_at IS NULL
                      AND q2.published_at IS NOT NULL AND q2.published_at <= NOW() AND q2.hidden_at IS NULL)
                WHERE u.id IN ('.$in.')');

            $done += $ids->count();
        }

        $this->line('recomputed='.$done);

        return self::SUCCESS;
    }
}
