<?php

namespace App\Console\Commands;

use App\Services\Realism\RealismState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * §2: recompute the materialised engagement_score.
 *
 * Definition is identical to the old derived column: 2 × distinct answerers + total answer
 * likes. Batched and resumable; the landing feed orders on the column so it must stay fresh.
 */
class EngagementScoreRecomputeCommand extends Command
{
    protected $signature = 'engagement:recompute {--chunk=500} {--resume} {--limit=0} {--prod} {--force}';

    protected $description = 'Recompute questions.engagement_score (batched, resumable)';

    public function handle(RealismState $state): int
    {
        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');

            return self::FAILURE;
        }

        $chunk = max(50, (int) $this->option('chunk'));

        // lead_rank: the slug -> size map lives in config, so it can be stored rather than
        // recomputed as a correlated subquery on every feed request.
        $topics = (array) config('quesvi.feed.lead_topics', []);
        $case = 'CASE lt.slug';
        foreach ($topics as $slug => $size) {
            $case .= " WHEN '".addslashes((string) $slug)."' THEN ".max(1, (int) $size);
        }
        $case .= ' ELSE NULL END';
        $rankSql = '(SELECT MIN('.$case.') FROM question_topics lqt JOIN topics lt ON lt.id = lqt.topic_id WHERE lqt.question_id = q.id)';
        $limit = max(0, (int) $this->option('limit'));
        $after = $this->option('resume') ? (int) ($state->get('engagement_last_id') ?: 0) : 0;
        $max = (int) DB::table('questions')->max('id');
        $done = 0;

        for ($cursor = $after; $cursor <= $max; $cursor += $chunk) {
            $ids = DB::table('questions')->where('id', '>', $cursor)->orderBy('id')->limit($chunk)->pluck('id');
            if ($ids->isEmpty()) {
                continue;
            }
            $in = implode(',', $ids->map(fn ($i) => (int) $i)->all());
            DB::update('UPDATE questions q SET
                    q.engagement_score = COALESCE((
                        SELECT 2 * COUNT(DISTINCT a.user_id) + COUNT(al.answer_id)
                        FROM answers a
                        LEFT JOIN answer_likes al ON al.answer_id = a.id
                        WHERE a.question_id = q.id AND a.published_at IS NOT NULL
                          AND a.published_at <= NOW() AND a.hidden_at IS NULL AND a.removed_at IS NULL
                    ), 0),
                    q.lead_rank = '.$rankSql.'
                WHERE q.id IN ('.$in.')');

            $done += $ids->count();
            $state->set('engagement_last_id', (int) $ids->last());
            if ($done % 2000 === 0) {
                $this->line('  …'.$done);
            }
            if ($limit > 0 && $done >= $limit) {
                break;
            }
        }

        $this->line('recomputed='.$done);
        if ($after > 0 && $done === 0) {
            $state->set('engagement_last_id', 0);
            $this->info('cursor completed — reset for the next sweep');
        }

        return self::SUCCESS;
    }
}
