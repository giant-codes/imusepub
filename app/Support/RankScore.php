<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps `questions.rank_score` in sync with reply/answer/like create and delete.
 *
 * The Q&A layer writes through the query builder rather than Eloquent (only User and
 * AdminAccount are models), so an Eloquent model observer would never fire. These are the
 * equivalent hooks, called from the write sites; `seo:rank-backfill` shares the same
 * expression so the two can never drift.
 *
 * Score = reply_count x3 + answer_count x2 + like_count, matching `rankHub()`.
 */
final class RankScore
{
    /** Correlated expression producing the score for the row aliased `q`. */
    public static function expression(): string
    {
        $replies = '(SELECT COUNT(*) FROM answer_comments AS c JOIN answers AS a ON a.id = c.answer_id WHERE a.question_id = q.id AND a.hidden_at IS NULL AND c.hidden_at IS NULL)';
        $answers = '(SELECT COUNT(*) FROM answers AS a2 WHERE a2.question_id = q.id AND a2.published_at IS NOT NULL AND a2.hidden_at IS NULL)';

        $likes = '(SELECT COUNT(*) FROM question_likes AS ql WHERE ql.question_id = q.id)';
        if (Schema::hasTable('historical_question_like_baselines')) {
            $likes .= ' + COALESCE((SELECT qb.like_count FROM historical_question_like_baselines AS qb WHERE qb.question_id = q.id), 0)';
        }
        if (Schema::hasTable('content_like_adjustments')) {
            $likes .= " + COALESCE((SELECT SUM(adj.adjustment) FROM content_like_adjustments AS adj WHERE adj.content_type = 'question' AND adj.content_id = q.id), 0)";
        }

        return $replies.' * 3 + '.$answers.' * 2 + ('.$likes.')';
    }

    /** Recompute one question. Cheap enough to run inline on a write. */
    public static function recompute(?int $questionId): void
    {
        if (! $questionId || $questionId <= 0 || ! Schema::hasColumn('questions', 'rank_score')) {
            return;
        }

        DB::update('UPDATE questions AS q SET q.rank_score = '.self::expression().' WHERE q.id = ?', [$questionId]);
    }

    /** Recompute from an answer id (used after a reply or answer changes). */
    public static function forAnswer(?int $answerId): void
    {
        if (! $answerId || $answerId <= 0) {
            return;
        }

        self::recompute((int) DB::table('answers')->where('id', $answerId)->value('question_id'));
    }

    /** Recompute from a reply id. */
    public static function forComment(?int $commentId): void
    {
        if (! $commentId || $commentId <= 0) {
            return;
        }

        self::forAnswer((int) DB::table('answer_comments')->where('id', $commentId)->value('answer_id'));
    }
}
