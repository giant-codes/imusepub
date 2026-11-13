<?php

namespace App\Support;

use App\Http\Controllers\QuesviController;
use App\Services\ContentAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Where an answer sits in its thread's DEFAULT order.
 *
 * `/answers/{id}` and the JSON-LD's acceptedAnswer both have to name the page an answer is
 * actually rendered on, under the order a visitor gets without asking for one — the lead
 * answer hoisted to the front, then oldest-first for imported threads and newest-first for
 * authored ones. One implementation so the redirect and the structured data cannot disagree.
 */
final class AnswerPage
{
    /**
     * 1-based page the answer renders on. The row objects carry `id`, `published_at` and
     * `imported_author_status`; they are `DB::table()` rows, so they stay untyped here.
     */
    public static function forAnswer(ContentAccess $access, object $question, object $answer, ?int $viewerId): int
    {
        $operator = ($question->imported_author_status ?? null) !== null ? '<' : '>';

        // How many visible answers sit strictly before the given row in sort order.
        $before = static function (object $row) use ($question, $access, $viewerId, $operator): int {
            return $access->scopeAnswers(DB::table('answers as a'), $viewerId)
                ->where('a.question_id', $question->id)
                ->where(fn (Builder $query) => $query->where('a.published_at', $operator, $row->published_at)
                    ->orWhere(fn (Builder $tie) => $tie->where('a.published_at', $row->published_at)->where('a.id', $operator, $row->id)))
                ->count();
        };

        // The lead is whatever the thread hoists: highest score, then lowest id.
        $leadId = (int) $access->scopeAnswers(DB::table('answers as a'), $viewerId)
            ->where('a.question_id', $question->id)
            ->orderByRaw(LikeCount::answerExpr('a').' DESC')->orderBy('a.id')
            ->value('a.id');

        if ((int) $answer->id === $leadId) {
            return 1;
        }

        $rank = $before($answer);
        $leadRow = DB::table('answers')->where('id', $leadId)->first(['id', 'published_at']);

        // The lead is hoisted out of the sorted run, so anything behind it moves up one.
        if (is_object($leadRow) && $before($leadRow) < $rank) {
            $rank--;
        }

        return intdiv($rank + 1, QuesviController::ANSWER_PAGE_SIZE) + 1;
    }
}
