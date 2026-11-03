<?php

namespace App\Http\Controllers;

use App\Services\ContentAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnswerLinkController extends Controller
{
    public function __invoke(Request $request, int $id, ContentAccess $access)
    {
        $viewer = $access->viewer($request);
        $answer = DB::table('answers')->find($id);
        abort_unless($answer && $access->canAnswer($answer, $viewer?->id), 404);
        $question = DB::table('questions')->find($answer->question_id);
        $sort = ($question->imported_author_status ?? null) !== null ? 'oldest' : 'newest';
        $operator = $sort === 'oldest' ? '<' : '>';
        $before = $access->scopeAnswers(DB::table('answers as a'), $viewer?->id)->where('a.question_id', $question->id)->where(fn (Builder $q) => $q->where('a.published_at', $operator, $answer->published_at)->orWhere(fn (Builder $q) => $q->where('a.published_at', $answer->published_at)->where('a.id', $operator, $id)))->count();

        return redirect($access->questionUrl($question).'?answer_sort='.$sort.'&page='.(intdiv($before, 15) + 1).'#answer-'.$id, 301)->header('Cache-Control', 'private, no-store');
    }
}
