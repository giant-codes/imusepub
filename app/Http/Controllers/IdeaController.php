<?php

namespace App\Http\Controllers;

use App\Services\MediaService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class IdeaController extends Controller
{
    public function __construct(private readonly MediaService $media) {}

    private function query(int $userId): Builder
    {
        return DB::table('trading_ideas as i')->join('users as u', 'u.id', '=', 'i.user_id')->select('i.*', 'u.username', 'u.profile_image')
            ->selectSub(DB::table('trading_idea_likes as likes')->selectRaw('COUNT(*)')->whereColumn('likes.idea_id', 'i.id'), 'like_count')
            ->selectSub(DB::table('trading_idea_comments as comments')->selectRaw('COUNT(*)')->whereColumn('comments.idea_id', 'i.id'), 'comment_count')
            ->selectSub(DB::table('user_followers as followers')->selectRaw('COUNT(*)')->whereColumn('followers.user_id', 'i.user_id'), 'follower_count')
            ->selectSub(DB::table('trading_idea_likes as mine')->selectRaw('COUNT(*)')->whereColumn('mine.idea_id', 'i.id')->where('mine.user_id', $userId), 'user_liked')
            ->selectSub(DB::table('user_followers as following')->selectRaw('COUNT(*)')->whereColumn('following.user_id', 'i.user_id')->where('following.follower_user_id', $userId), 'is_following');
    }

    private function listing(Request $request, int $perPage = 6)
    {
        $filter = $request->query('filter') === 'liked' ? 'liked' : 'recent';
        $query = $this->query((int) $request->user()->id);
        if ($filter === 'liked') { $query->orderByDesc('like_count'); }
        return $query->orderByDesc('i.created_at')->orderByDesc('i.id')->paginate($perPage)->withQueryString();
    }

    public function index(Request $request): View
    {
        return view('ideas.index', ['ideas' => $this->listing($request), 'filter' => $request->query('filter') === 'liked' ? 'liked' : 'recent', 'user' => $request->user(), 'section' => 'ideas']);
    }

    public function show(Request $request): View
    {
        $idea = $this->query((int) $request->user()->id)->where('i.id', $request->integer('id'))->first();
        abort_unless($idea, 404, 'Trading idea not found.');
        $comments = $this->commentsQuery((int) $idea->id)->get();
        $recommended = $this->query((int) $request->user()->id)->where('i.id', '<>', $idea->id)->inRandomOrder()->limit(3)->get();
        return view('ideas.show', ['idea' => $idea, 'comments' => $comments, 'recommended' => $recommended, 'user' => $request->user(), 'section' => 'ideas']);
    }

    public function edit(Request $request): View
    {
        $idea = DB::table('trading_ideas')->where('id', $request->integer('id'))->first();
        $this->authorizeEdit($idea, (int) $request->user()->id);
        return view('ideas.edit', ['idea' => $idea, 'user' => $request->user(), 'section' => 'ideas']);
    }

    public function commentEdit(Request $request): View
    {
        $comment = DB::table('trading_idea_comments')->where('id', $request->integer('id'))->first();
        $this->authorizeEdit($comment, (int) $request->user()->id);
        return view('ideas.comment-edit', ['comment' => $comment, 'user' => $request->user(), 'section' => 'ideas']);
    }

    private function authorizeEdit(?object $record, int $userId): void
    {
        abort_unless($record, 404, 'This post is no longer available.');
        abort_unless((int) $record->user_id === $userId, 403, 'You can edit only your own posts.');
        abort_if((int) $record->edited_once === 1, 403, 'You have already edited this post.');
    }

    private function validateIdea(Request $request, bool $editing = false): array
    {
        $rules = ['title' => ['required', 'string', 'max:180'], 'content' => ['required', 'string', 'max:15000'], 'media' => ['nullable', 'array', 'max:8'], 'media.*' => ['file', 'mimetypes:image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/ogg', 'max:51200']];
        if ($editing) { $rules['idea_id'] = ['required', 'integer', 'min:1']; }
        $data = $request->validate($rules);
        $data['content'] = $this->media->sanitizeHtml($data['content']);
        if (strlen($data['content']) > 65535) { throw ValidationException::withMessages(['content' => 'Your description is too long after formatting. Please shorten it.']); }
        if (! $this->media->hasContent($data['content'])) { throw ValidationException::withMessages(['content' => 'Please describe your trading idea.']); }
        return $data;
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateIdea($request);
        $saved = $this->media->uploadMany($request->file('media', []), 'trading_ideas', (int) $request->user()->id);
        try {
            $id = DB::transaction(fn () => DB::table('trading_ideas')->insertGetId(['user_id' => $request->user()->id, 'title' => trim($data['title']), 'content' => $data['content'], 'media_json' => $this->media->encode($saved), 'edited_once' => 0, 'created_at' => now()]));
        } catch (Throwable $error) { $this->media->rollback($saved); throw $error; }
        return redirect(app_url('dashboard?section=idea&id='.$id))->with('status', 'Your trading idea has been posted.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $this->validateIdea($request, true);
        $saved = [];
        try {
            DB::transaction(function () use ($request, $data, &$saved) {
                $idea = DB::table('trading_ideas')->where('id', $data['idea_id'])->lockForUpdate()->first();
                $this->authorizeEdit($idea, (int) $request->user()->id);
                $saved = $this->media->uploadMany($request->file('media', []), 'trading_ideas', (int) $request->user()->id);
                DB::table('trading_ideas')->where('id', $idea->id)->update(['title' => trim($data['title']), 'content' => $data['content'], 'media_json' => $saved ? $this->media->encode($saved) : $idea->media_json, 'edited_once' => 1]);
            });
        } catch (Throwable $error) { $this->media->rollback($saved); throw $error; }
        return redirect(app_url('dashboard?section=idea&id='.$data['idea_id']))->with('status', 'Your trading idea has been updated.');
    }

    public function follow(Request $request): RedirectResponse { return $this->setFollowing($request, true); }
    public function unfollow(Request $request): RedirectResponse { return $this->setFollowing($request, false); }

    private function setFollowing(Request $request, bool $following): RedirectResponse
    {
        $data = $request->validate(['idea_id' => ['required', 'integer', 'exists:trading_ideas,id'], 'user_id' => ['nullable', 'integer']]);
        $idea = DB::table('trading_ideas')->where('id', $data['idea_id'])->first();
        abort_unless($idea, 404);
        if (isset($data['user_id'])) { abort_unless((int) $data['user_id'] === (int) $idea->user_id, 422); }
        abort_if((int) $idea->user_id === (int) $request->user()->id, 403, 'You cannot follow yourself.');
        $where = ['user_id' => $idea->user_id, 'follower_user_id' => $request->user()->id];
        if ($following) { DB::table('user_followers')->insertOrIgnore($where + ['created_at' => now()]); }
        else { DB::table('user_followers')->where($where)->delete(); }
        return redirect(app_url('dashboard?section=idea&id='.$idea->id));
    }

    public function like(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['idea_id' => ['required', 'integer', 'min:1']]);
        $result = DB::transaction(function () use ($request, $data) {
            $idea = DB::table('trading_ideas')->where('id', $data['idea_id'])->lockForUpdate()->first();
            abort_unless($idea, 404, 'Trading idea not found.');
            $likes = DB::table('trading_idea_likes')->where('idea_id', $idea->id)->where('user_id', $request->user()->id);
            $liked = ! $likes->exists();
            if ($liked) { DB::table('trading_idea_likes')->insert(['idea_id' => $idea->id, 'user_id' => $request->user()->id, 'created_at' => now()]); }
            else { $likes->delete(); }
            return ['liked' => $liked, 'likes' => DB::table('trading_idea_likes')->where('idea_id', $idea->id)->count()];
        });
        return $request->expectsJson() ? response()->json($result) : redirect(app_url('dashboard?section=idea&id='.$data['idea_id']));
    }

    private function commentsQuery(int $ideaId): Builder
    {
        return DB::table('trading_idea_comments as c')->join('users as u', 'u.id', '=', 'c.user_id')->select('c.*', 'u.username')->where('c.idea_id', $ideaId)->orderBy('c.created_at')->orderBy('c.id');
    }

    public function comment(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['idea_id' => ['required', 'integer', 'min:1'], 'comment_text' => ['required', 'string', 'max:15000']]);
        $id = DB::transaction(function () use ($request, $data) {
            $idea = DB::table('trading_ideas')->where('id', $data['idea_id'])->lockForUpdate()->first();
            abort_unless($idea, 404, 'Trading idea not found.');
            $commentId = DB::table('trading_idea_comments')->insertGetId(['idea_id' => $idea->id, 'user_id' => $request->user()->id, 'comment_text' => trim($data['comment_text']), 'edited_once' => 0, 'created_at' => now()]);
            if ((int) $idea->user_id !== (int) $request->user()->id) {
                app(\App\Services\QuesviEmailNotifications::class)->recordNotification(['user_id' => $idea->user_id, 'title' => 'New comment on your idea', 'body' => 'Someone commented on your idea: '.$idea->title, 'link' => app_url('dashboard?section=idea&id='.$idea->id), 'is_read' => 0, 'created_at' => now()]);
            }
            return $commentId;
        });
        if ($request->expectsJson()) {
            $comments = $this->commentsQuery((int) $data['idea_id'])->where('c.id', $id)->get();
            return response()->json(['comments' => DB::table('trading_idea_comments')->where('idea_id', $data['idea_id'])->count(), 'html' => view('ideas._comments', ['comments' => $comments, 'user' => $request->user()])->render()]);
        }
        return redirect(app_url('dashboard?section=idea&id='.$data['idea_id']))->with('status', 'Your comment has been posted.');
    }

    public function updateComment(Request $request): RedirectResponse
    {
        $data = $request->validate(['comment_id' => ['required', 'integer', 'min:1'], 'idea_id' => ['nullable', 'integer', 'min:1'], 'comment_text' => ['required', 'string', 'max:15000']]);
        $ideaId = DB::transaction(function () use ($request, $data) {
            $comment = DB::table('trading_idea_comments')->where('id', $data['comment_id'])->lockForUpdate()->first();
            $this->authorizeEdit($comment, (int) $request->user()->id);
            if (isset($data['idea_id'])) { abort_unless((int) $comment->idea_id === (int) $data['idea_id'], 422); }
            DB::table('trading_idea_comments')->where('id', $comment->id)->update(['comment_text' => trim($data['comment_text']), 'edited_once' => 1]);
            return $comment->idea_id;
        });
        return redirect(app_url('dashboard?section=idea&id='.$ideaId))->with('status', 'Your comment has been updated.');
    }

    public function comments(Request $request): Response
    {
        $data = $request->validate(['idea_id' => ['required', 'integer', 'exists:trading_ideas,id']]);
        return response(view('ideas._comments', ['comments' => $this->commentsQuery((int) $data['idea_id'])->get(), 'user' => $request->user()])->render())->header('Cache-Control', 'no-store, private');
    }

    public function feed(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'filter' => ['nullable', 'in:recent,liked']]);
        $ideas = $this->listing($request);
        return response()->json([
            'html' => view('ideas._cards', ['ideas' => $ideas, 'user' => $request->user()])->render(),
            'has_more' => $ideas->hasMorePages(),
            'current_page' => $ideas->currentPage(),
            'next_page' => $ideas->hasMorePages() ? $ideas->currentPage() + 1 : null,
            'next_url' => $ideas->nextPageUrl(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/ogg', 'max:51200']]);
        $item = $this->media->upload($request->file('file'), 'trading_ideas', (int) $request->user()->id);
        return response()->json(['location' => $item['url']]);
    }
}
