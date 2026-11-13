<?php

namespace App\Http\Controllers;

use App\Services\ContentAccess;
use App\Support\LikeCount;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnswerLinkController extends Controller
{
    /**
     * `/answers/{id}` is the permalink every card's timestamp points at, and the URL the
     * JSON-LD's acceptedAnswer carries. It must land on the page that actually contains the
     * answer, so it has to rank the answer in the same order the thread renders: the accepted
     * answer hoisted to the front, then the visitor's sort, in pages of ANSWER_PAGE_SIZE.
     */
    public function __invoke(Request $request, int $id, ContentAccess $access)
    {
        $viewer = $access->viewer($request);
        $answer = DB::table('answers')->find($id);
        abort_unless($answer && $access->canAnswer($answer, $viewer?->id), 404);
        $question = DB::table('questions')->find($answer->question_id);
        $sort = ($question->imported_author_status ?? null) !== null ? 'oldest' : 'newest';
        $operator = $sort === 'oldest' ? '<' : '>';
        $size = QuesviController::ANSWER_PAGE_SIZE;

        // How many visible answers sit strictly before the given row in sort order.
        $before = function (object $row) use ($question, $access, $viewer, $operator): int {
            return $access->scopeAnswers(DB::table('answers as a'), $viewer?->id)
                ->where('a.question_id', $question->id)
                ->where(fn (Builder $q) => $q->where('a.published_at', $operator, $row->published_at)
                    ->orWhere(fn (Builder $q) => $q->where('a.published_at', $row->published_at)->where('a.id', $operator, $row->id)))
                ->count();
        };

        // The accepted answer is whatever the thread hoists: highest score, then lowest id.
        $leadId = (int) $access->scopeAnswers(DB::table('answers as a'), $viewer?->id)
            ->where('a.question_id', $question->id)
            ->orderByRaw(LikeCount::answerExpr('a').' DESC')->orderBy('a.id')
            ->value('a.id');

        $rank = $before($answer);

        if ((int) $id !== $leadId) {
            // The lead is hoisted out of the sorted run, so anything behind it moves up one.
            $leadRow = DB::table('answers')->where('id', $leadId)->first(['id', 'published_at']);
            if ($leadRow && $before($leadRow) < $rank) {
                $rank--;
            }
            $rank++;
        } else {
            $rank = 0;
        }

        // No answer_sort in the target: the permalink is the default order, and dropping it keeps
        // one cacheable URL per answer instead of one per order. The target does not vary by
        // viewer, so the 301 itself can be cached.
        return redirect($access->questionUrl($question).'?page='.(intdiv($rank, $size) + 1).'#answer-'.$id, 301)
            ->header('Cache-Control', 'public, max-age=86400');
    }
}
