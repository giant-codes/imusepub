<?php

namespace App\Http\Controllers;

use App\Services\ContentAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommentLinkController extends Controller
{
    public function __invoke(Request $request, int $id, ContentAccess $access)
    {
        $viewer = $access->viewer($request);
        $comment = DB::table('answer_comments')->find($id);
        abort_unless($comment && $access->canComment($comment, $viewer?->id), 404);
        $siblings = $access->scopeComments(DB::table('answer_comments as c'), $viewer?->id)->where('c.answer_id', $comment->answer_id);
        $comment->parent_id ? $siblings->where('c.parent_id', $comment->parent_id) : $siblings->whereNull('c.parent_id');
        $before = $siblings->where(fn (Builder $query) => $query->where('c.created_at', '<', $comment->created_at)
            ->orWhere(fn (Builder $query) => $query->where('c.created_at', $comment->created_at)->where('c.id', '<', $id)))->count();
        $query = ['page' => intdiv($before, QaInteractionController::REPLY_PAGE_SIZE) + 1];
        if ($comment->parent_id) {
            $query['parent'] = $comment->parent_id;
        }

        return redirect(app_url('answers/'.$comment->answer_id.'/comments?'.http_build_query($query)).'#comment-'.$id, 301)->header('Cache-Control', 'private, no-store');
    }
}
