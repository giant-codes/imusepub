<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use App\Services\ContentAccess;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        if ($request->isMethod('post')) {
            if ($request->input('action') === 'react') {
                return app(TelegramController::class)->react($request);
            }
            if ($request->query('section') === 'settings') {
                return app(SettingsController::class)->update($request, app(\App\Services\MediaService::class));
            }
            if ($request->query('section') === 'connect-telegram') {
                return app(TelegramController::class)->connect($request);
            }
            abort(405);
        }
        return match ((string) $request->query('section', 'feed')) {
            'feed' => $this->feed($request),
            'channel' => app(TelegramController::class)->channel($request),
            'connect-telegram' => app(TelegramController::class)->connect($request),
            'questions' => app(QuestionController::class)->index($request),
            'question' => app(QuestionController::class)->show($request),
            'question-edit' => app(QuestionController::class)->edit($request),
            'answer-edit' => app(QuestionController::class)->answerEdit($request),
            'ideas' => app(IdeaController::class)->index($request),
            'idea' => app(IdeaController::class)->show($request),
            'idea-edit' => app(IdeaController::class)->edit($request),
            'idea-comment-edit' => app(IdeaController::class)->commentEdit($request),
            'settings' => app(SettingsController::class)->index($request),
            default => abort(404),
        };
    }

    public function feed(Request $request)
    {
        $userId = (int) $request->user()->id;
        $access = app(ContentAccess::class);
        $feedInput = $request->validate([
            'tab' => ['nullable', 'in:for-you,following,latest,trending'],
            'feed_seed' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ]);
        $tab = $feedInput['tab'] ?? 'for-you';
        $feedSeed = (int) ($feedInput['feed_seed'] ?? random_int(1, 2147483647));
        [$questions, $feedNotice] = app(QuesviController::class)->dashboardQuestions($request, $tab, $feedSeed);
        if ($tab === 'for-you') {
            // Keep one shuffled order while paging, but omit the seed from the base dashboard
            // URL so a normal refresh starts a fresh set of recommendations.
            $questions->appends(['feed_seed' => $feedSeed]);
        }
        $memberFeedAdOffset = max(0, ((int) $questions->currentPage() - 1) * (int) $questions->perPage());
        $memberFeedAdInsertions = app(\App\Services\MarketplaceAdService::class)
            ->feedInsertions('member_feed', 0, $questions->count());

        if ($request->boolean('feed_fragment')) {
            return response()->view('dashboard.feed-fragment', compact('questions', 'feedNotice', 'memberFeedAdOffset', 'memberFeedAdInsertions') + [
                'dashboardTab' => $tab,
                'viewer' => $access->viewer($request),
            ])->header('Cache-Control', 'private, no-store');
        }

        $profile = DB::table('user_profile_details')->where('user_id', $userId)->first();
        $stats = [
            'questions' => $access->scopeQuestions(DB::table('questions as q'), $userId)->where('q.user_id', $userId)->count(),
            'answers' => $access->scopeAnswers(DB::table('answers as a'), $userId)->where('a.user_id', $userId)->count(),
            'followers' => DB::table('user_followers')->where('user_id', $userId)->count(),
            'following' => DB::table('user_followers')->where('follower_user_id', $userId)->count(),
        ];

        $topicCounts = $access->scopeQuestions(DB::table('questions as q'), null)
            ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')
            ->select('qt.topic_id')->selectRaw('COUNT(DISTINCT q.id) AS question_count')->groupBy('qt.topic_id')->pluck('question_count', 'topic_id');
        $dashboardTopics = DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')
            ->where(fn ($query) => $query->whereNull('m.hidden')->orWhere('m.hidden', false))
            ->select('t.id', 't.name', 't.slug')->get()
            ->map(function ($topic) use ($topicCounts) { $topic->question_count = (int) $topicCounts->get($topic->id, 0); return $topic; })
            ->sortByDesc('question_count')->values();
        $trendingTopics = $dashboardTopics->filter(fn ($topic) => $topic->question_count > 0)->take(5)->values();
        $dashboardTopics = $dashboardTopics->take(10)->values();

        $recentMessages = DB::table('conversation_participants as mine')->join('conversations as c', 'c.id', '=', 'mine.conversation_id')
            ->where('mine.user_id', $userId)->where('mine.hidden_for_user', false)->orderByDesc('c.updated_at')
            ->limit(3)->select('mine.conversation_id', 'mine.last_read_at', 'c.updated_at')->get();
        foreach ($recentMessages as $message) {
            $message->other = DB::table('conversation_participants as cp')->join('users as u', 'u.id', '=', 'cp.user_id')
                ->where('cp.conversation_id', $message->conversation_id)->where('cp.user_id', '!=', $userId)
                ->select('u.id', 'u.username', 'u.profile_image')->first();
            $latest = DB::table('private_messages')->where('conversation_id', $message->conversation_id)->whereNull('deleted_at')->orderByDesc('id')->first(['body', 'created_at']);
            $message->latest_body = $latest?->body;
            $message->latest_at = $latest?->created_at;
            $message->unread = DB::table('private_messages')->where('conversation_id', $message->conversation_id)->whereNull('deleted_at')
                ->where('created_at', '>', $message->last_read_at ?? '1970-01-01')
                ->where(fn ($query) => $query->whereNull('sender_user_id')->orWhere('sender_user_id', '!=', $userId))->count();
        }
        $unreadMessages = DB::table('conversation_participants as mine')->join('private_messages as m', 'm.conversation_id', '=', 'mine.conversation_id')
            ->where('mine.user_id', $userId)->where('mine.hidden_for_user', false)->whereNull('m.deleted_at')
            ->whereRaw("m.created_at > COALESCE(mine.last_read_at, '1970-01-01 00:00:00')")
            ->where(fn ($query) => $query->whereNull('m.sender_user_id')->orWhere('m.sender_user_id', '!=', $userId))->count();

        return response()->view('dashboard.feed', [
            'section' => 'feed',
            'questions' => $questions,
            'memberFeedAdOffset' => $memberFeedAdOffset,
            'memberFeedAdInsertions' => $memberFeedAdInsertions,
            'viewer' => $access->viewer($request),
            'dashboardTab' => $tab,
            'feedNotice' => $feedNotice,
            'stats' => $stats,
            'profile' => $profile,
            'dashboardTopics' => $dashboardTopics,
            'trendingTopics' => $trendingTopics,
            'recentMessages' => $recentMessages,
            'unreadMessages' => $unreadMessages,
        ])->header('Cache-Control', 'private, no-cache, must-revalidate');
    }

    public function poll(Request $request): JsonResponse
    {
        return response()->json([
            'telegram_html' => view('dashboard._telegram_posts', ['posts' => $this->followedPosts((int) $request->user()->id)])->render(),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function followedPosts(int $userId)
    {
        return DB::table('telegram_posts as p')
            ->join('telegram_channels as c', 'c.id', '=', 'p.channel_id')
            ->join('channel_followers as f', function ($join) use ($userId) {
                $join->on('f.channel_id', '=', 'p.channel_id')->where('f.user_id', $userId);
            })
            ->select('p.*', 'p.id as post_id', 'c.title', 'c.telegram_username')
            ->selectSub(DB::table('post_likes as l')->selectRaw('COUNT(*)')->whereColumn('l.post_id', 'p.id')->where('l.type', 'like'), 'like_count')
            ->selectSub(DB::table('post_likes as l')->select('l.type')->whereColumn('l.post_id', 'p.id')->where('l.user_id', $userId)->limit(1), 'user_reaction')
            ->orderByDesc('p.posted_at')->orderByDesc('p.id')->limit(20)->get();
    }
}
