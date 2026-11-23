<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The single read-time definition of a like/vote count.
 *
 * A rendered count is always one number: native rows + historical baseline + admin adjustment.
 * The three shapes (question / answer / comment) were previously spelled out in six places and
 * could drift; every render site now goes through here so the split can never leak to a view.
 *
 * The columns stay exactly as they are: `*_likes` remains the source of truth for real clicks,
 * `historical_*_like_baselines` is the archive floor, `content_like_adjustments` is the moderator
 * delta. Only the read path is unified.
 */
final class LikeCount
{
    /** Collapsed count for a question row aliased `$alias`. */
    public static function questionExpr(string $alias = 'q'): string
    {
        return self::expr('question_likes', 'question_id', 'historical_question_like_baselines', 'question', $alias);
    }

    /** Collapsed count for an answer row aliased `$alias`. */
    public static function answerExpr(string $alias = 'a'): string
    {
        return self::expr('answer_likes', 'answer_id', 'historical_answer_like_baselines', 'answer', $alias);
    }

    /** Collapsed count for a comment row aliased `$alias`. */
    public static function commentExpr(string $alias = 'c'): string
    {
        return self::expr('comment_likes', 'comment_id', 'historical_comment_like_baselines', 'comment', $alias);
    }

    /** Collapsed scalar count for one question id (used where a query builder is not available). */
    public static function question(int $id): int
    {
        return self::scalar('question_likes', 'question_id', 'historical_question_like_baselines', 'question', $id);
    }

    /** Collapsed scalar count for one answer id. */
    public static function answer(int $id): int
    {
        return self::scalar('answer_likes', 'answer_id', 'historical_answer_like_baselines', 'answer', $id);
    }

    /** Collapsed scalar count for one comment id. */
    public static function comment(int $id): int
    {
        return self::scalar('comment_likes', 'comment_id', 'historical_comment_like_baselines', 'comment', $id);
    }

    /** Site-wide total across all three shapes — admin counters only. */
    public static function sumAll(): int
    {
        $total = 0;
        foreach ([['question_likes', 'historical_question_like_baselines'], ['answer_likes', 'historical_answer_like_baselines'], ['comment_likes', 'historical_comment_like_baselines']] as [$native, $baseline]) {
            $total += (int) DB::table($native)->count();
            if (Schema::hasTable($baseline)) {
                $total += (int) DB::table($baseline)->sum('like_count');
            }
        }
        if (Schema::hasTable('content_like_adjustments')) {
            $total += (int) DB::table('content_like_adjustments')->sum('adjustment');
        }

        return $total;
    }

    private static function expr(string $nativeTable, string $fk, string $baselineTable, string $contentType, string $alias): string
    {
        // B5: native only when `realism.archive.likes_native_only` is on (the default), so
        // the rendered count is exactly the native row count and never double-counts the
        // retired baseline / admin adjustment.
        $sql = '(SELECT COUNT(*) FROM '.$nativeTable.' AS n WHERE n.'.$fk.' = '.$alias.'.id)';
        if (config('realism.archive.likes_native_only', true)) {
            return $sql;
        }
        if (Schema::hasTable($baselineTable)) {
            $sql .= ' + (SELECT COALESCE(SUM(b.like_count), 0) FROM '.$baselineTable.' AS b WHERE b.'.$fk.' = '.$alias.'.id)';
        }
        if (Schema::hasTable('content_like_adjustments')) {
            $sql .= " + (SELECT COALESCE(SUM(adj.adjustment), 0) FROM content_like_adjustments AS adj WHERE adj.content_type = '".$contentType."' AND adj.content_id = ".$alias.'.id)';
        }

        return $sql;
    }

    private static function scalar(string $nativeTable, string $fk, string $baselineTable, string $contentType, int $id): int
    {
        $total = (int) DB::table($nativeTable)->where($fk, $id)->count();
        if (config('realism.archive.likes_native_only', true)) {
            return $total;
        }
        if (Schema::hasTable($baselineTable)) {
            $total += (int) DB::table($baselineTable)->where($fk, $id)->sum('like_count');
        }
        if (Schema::hasTable('content_like_adjustments')) {
            $total += (int) DB::table('content_like_adjustments')->where(['content_type' => $contentType, 'content_id' => $id])->sum('adjustment');
        }

        return $total;
    }
}
