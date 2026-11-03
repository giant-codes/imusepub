<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminDashboardController extends Controller
{
    public function index(Request $request)
    {
        $stats = [
            'users' => DB::table('users')->count(),
            'verified_users' => DB::table('users')->whereNotNull('email_verified_at')->count(),
            'users_today' => DB::table('users')->whereDate('created_at', today())->count(),
            'users_week' => DB::table('users')->where('created_at', '>=', now()->startOfWeek())->count(),
            'users_month' => DB::table('users')->where('created_at', '>=', now()->startOfMonth())->count(),
            'unverified_users' => DB::table('users')->whereNull('email_verified_at')->count(),
            'suspended_users' => DB::table('user_profile_details')->whereIn('account_status', ['suspended', 'banned'])->count(),
            'questions' => DB::table('questions')->count(),
            'published_questions' => DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count(),
            'answers' => DB::table('answers')->count(),
            'replies' => DB::table('answer_comments')->count(),
            'topics' => DB::table('topics')->count(),
            'pending' => DB::table('moderation_submissions')->where('status', 'pending_review')->count(),
            'reports' => DB::table('content_reports')->where('state', 'open')->count(),
            'messages' => Schema::hasTable('private_messages') ? DB::table('private_messages')->count() : 0,
            'conversations' => Schema::hasTable('conversations') ? DB::table('conversations')->count() : 0,
            'followers' => DB::table('question_followers')->count() + DB::table('user_followers')->count() + DB::table('topic_follows')->count(),
            'likes' => DB::table('question_likes')->count() + DB::table('answer_likes')->count() + DB::table('comment_likes')->count()
                + (Schema::hasTable('historical_question_like_baselines') ? (int) DB::table('historical_question_like_baselines')->sum('like_count') : 0)
                + (Schema::hasTable('historical_answer_like_baselines') ? (int) DB::table('historical_answer_like_baselines')->sum('like_count') : 0)
                + (Schema::hasTable('historical_comment_like_baselines') ? (int) DB::table('historical_comment_like_baselines')->sum('like_count') : 0)
                + (int) DB::table('content_like_adjustments')->sum('adjustment'),
            'mail_failures' => DB::table('mail_delivery_logs')->where('status', 'failed')->count(),
            'hidden' => DB::table('questions')->whereNotNull('hidden_at')->count() + DB::table('answers')->whereNotNull('hidden_at')->count() + DB::table('answer_comments')->whereNotNull('hidden_at')->count(),
            'rejected' => DB::table('moderation_submissions')->where('status', 'rejected')->count(),
            'pending_questions' => DB::table('moderation_submissions')->where('status', 'pending_review')->where('kind', 'question')->count(),
            'pending_answers' => DB::table('moderation_submissions')->where('status', 'pending_review')->where('kind', 'answer')->count(),
            'pending_replies' => DB::table('moderation_submissions')->where('status', 'pending_review')->where('kind', 'comment')->count(),
        ];
        $trending = DB::table('questions as q')
            ->leftJoin('question_followers as f', 'f.question_id', '=', 'q.id')
            ->leftJoin('question_likes as l', 'l.question_id', '=', 'q.id')
            ->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->groupBy('q.id', 'q.title', 'q.created_at', 'q.published_at')
            ->select('q.id', 'q.title', 'q.created_at', DB::raw('COUNT(DISTINCT f.user_id) AS follower_count'), DB::raw('COUNT(DISTINCT l.user_id) AS native_likes'))
            ->orderByDesc('follower_count')->orderByDesc('native_likes')->orderByDesc('q.published_at')->limit(10)->get();
        $recent = DB::table('admin_audit_logs as a')->leftJoin('admin_accounts as u', 'u.id', '=', 'a.admin_id')->select('a.*', 'u.email')->orderByDesc('a.id')->limit(12)->get();

        return view('admin.dashboard', compact('stats', 'trending', 'recent'));
    }
}
