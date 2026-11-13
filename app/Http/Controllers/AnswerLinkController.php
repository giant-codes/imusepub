<?php

namespace App\Http\Controllers;

use App\Services\ContentAccess;
use App\Support\AnswerPage;
use Illuminate\Http\RedirectResponse;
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
    public function __invoke(Request $request, int $id, ContentAccess $access): RedirectResponse
    {
        $viewer = $access->viewer($request);
        /** @var object{id: int, question_id: int, published_at: string|null}|null $answer */
        $answer = DB::table('answers')->find($id);
        abort_unless($answer && $access->canAnswer($answer, $viewer?->id), 404);

        /** @var object{id: int, imported_author_status: string|null}|null $question */
        $question = DB::table('questions')->find($answer->question_id);
        abort_unless($question !== null, 404);

        $sort = ($question->imported_author_status ?? null) !== null ? 'oldest' : 'newest';
        $page = AnswerPage::forAnswer($access, $question, $answer, $viewer?->id);

        // No answer_sort in the target: the permalink is the default order, and dropping it keeps
        // one cacheable URL per answer instead of one per order. The target does not vary by
        // viewer, so the 301 itself can be cached.
        return redirect($access->questionUrl($question).'?page='.$page.'#answer-'.$id, 301)
            ->header('Cache-Control', 'public, max-age=86400');
    }
}
