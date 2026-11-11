<?php

namespace App\Http\Controllers;

use App\Services\AdminAudit;
use App\Services\AdminUnreadMessageCount;
use App\Services\SupportConversationMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminOperationsController extends Controller
{
    public function search(Request $request)
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:120']]);
        $term = trim($data['q']);
        $users = DB::table('users')->where(fn ($q) => $q->where('username', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%')->orWhere('id', ctype_digit($term) ? (int) $term : -1))->orderByDesc('id')->limit(15)->get(['id', 'username', 'email']);
        $questions = DB::table('questions')->where(fn ($q) => $q->where('title', 'like', '%'.$term.'%')->orWhere('id', ctype_digit($term) ? (int) $term : -1))->orderByDesc('id')->limit(15)->get(['id', 'title', 'published_at', 'hidden_at']);
        $answers = DB::table('answers')->where('body', 'like', '%'.$term.'%')->orWhere('id', ctype_digit($term) ? (int) $term : -1)->orderByDesc('id')->limit(15)->get(['id', 'question_id', 'body']);
        $replies = DB::table('answer_comments')->where('body', 'like', '%'.$term.'%')->orWhere('id', ctype_digit($term) ? (int) $term : -1)->orderByDesc('id')->limit(15)->get(['id', 'answer_id', 'body']);
        $topics = DB::table('topics')->where('name', 'like', '%'.$term.'%')->limit(15)->get(['id', 'name', 'slug']);

        return view('admin.search', compact('term', 'users', 'questions', 'answers', 'replies', 'topics'));
    }

    public function audit(Request $request)
    {
        $rows = DB::table('admin_audit_logs as a')->leftJoin('admin_accounts as u', 'u.id', '=', 'a.admin_id')->select('a.*', 'u.email')->orderByDesc('a.id')->paginate(50)->withQueryString();
        return view('admin.audit', compact('rows'));
    }

    public function contentReports(Request $request)
    {
        $state = $request->validate(['state' => ['nullable', 'in:open,resolved']])['state'] ?? 'open';
        $rows = DB::table('content_reports as r')->leftJoin('users as u', 'u.id', '=', 'r.reporter_id')->select('r.*', 'u.username as reporter')->orderByDesc('r.id')->where('r.state', $state)->paginate(30)->withQueryString();
        foreach ($rows as $row) {
            $table = match ($row->target_type) { 'question' => 'questions', 'answer' => 'answers', default => 'answer_comments' };
            $row->target = DB::table($table)->where('id', $row->target_id)->first();
        }
        return view('admin.reports', compact('rows', 'state'));
    }

    public function resolveContentReport(Request $request, int $report, AdminAudit $audit)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $item = DB::table('content_reports')->where('id', $report)->where('state', 'open')->first();
        abort_unless($item, 404);
        DB::table('content_reports')->where('id', $report)->update(['state' => 'resolved', 'resolved_by' => null, 'resolved_at' => now()]);
        $audit->record((int) Auth::guard('admin')->id(), 'content.report_resolved', $item->target_type, $item->target_id, ['report_id' => $report, 'state' => 'open'], ['state' => 'resolved'], $data['reason']);
        return back()->with('status', 'Content report marked resolved.');
    }

    public function messages(Request $request)
    {
        $pageNumber = max(1, min(10000, (int) $request->query('page', 1)));
        $perPage = $pageNumber === 1 ? 15 : 10;
        $offset = $pageNumber === 1 ? 0 : 15 + (($pageNumber - 2) * 10);
        // Label each conversation by the member who wrote to us (the sender),
        // not by the participant pair.
        $query = DB::table('conversations as c')
            ->select('c.id', 'c.updated_at')
            ->selectRaw('(SELECT COUNT(*) FROM conversation_participants cp WHERE cp.conversation_id = c.id) as participant_count')
            ->selectRaw("COALESCE((SELECT u.username FROM users u WHERE u.id = c.awaiting_user_id),(SELECT u.username FROM private_messages m INNER JOIN users u ON u.id = m.sender_user_id WHERE m.conversation_id = c.id AND m.deleted_at IS NULL AND m.sender_type = 'user' ORDER BY m.id DESC LIMIT 1),'Member') as sender_name")
            ->selectRaw('(SELECT body FROM private_messages m WHERE m.conversation_id = c.id AND m.deleted_at IS NULL ORDER BY m.id DESC LIMIT 1) as last_message');
        $totalRows = DB::table('conversations')->count('id');
        $rows = (clone $query)->orderByDesc('c.updated_at')->orderByDesc('c.id')->offset($offset)->limit($perPage)->get();
        $hasMoreConversations = $offset + $rows->count() < $totalRows;
        $reports = DB::table('message_reports as r')->join('private_messages as m', 'm.id', '=', 'r.message_id')->leftJoin('users as u', 'u.id', '=', 'r.reporter_id')->select('r.*', 'm.body', 'u.username as reporter')->where('r.state', 'open')->orderByDesc('r.id')->paginate(20, ['*'], 'reports_page');
        return view('admin.messages', compact('rows', 'reports', 'hasMoreConversations', 'pageNumber'));
    }

    public function unreadMessageCount(AdminUnreadMessageCount $unreadMessages)
    {
        return response()->json(['count' => $unreadMessages->count()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function showConversation(int $conversation)
    {
        $participants = DB::table('conversation_participants as p')->join('users as u', 'u.id', '=', 'p.user_id')->where('p.conversation_id', $conversation)->get(['u.id', 'u.username']);
        abort_unless($participants->count() === 2, 404);
        $messages = DB::table('private_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.sender_user_id')->where('m.conversation_id', $conversation)->orderBy('m.id')->paginate(100);
        // The sender is the member whose message is awaiting a reply.
        $awaitingId = (int) (DB::table('conversations')->where('id', $conversation)->value('awaiting_user_id') ?? 0);
        $lastUserId = DB::table('private_messages')->where('conversation_id', $conversation)->where('sender_type', 'user')->orderByDesc('id')->value('sender_user_id');
        $sender = $participants->firstWhere('id', $awaitingId) ?? ($lastUserId ? $participants->firstWhere('id', (int) $lastUserId) : null);
        $senderName = $sender->username ?? 'Member';
        $senderLastActive = $sender ? DB::table('user_sessions')->where('user_id', $sender->id)->max('last_active') : null;
        $senderLastSeen = $this->relativeLastSeen($senderLastActive);
        // The identity the admin's replies are delivered as (the other member).
        $acting = $participants->first(fn ($p) => (int) $p->id !== (int) ($sender->id ?? 0));
        $actingName = $acting->username ?? $senderName;

        return view('admin.messages-show', compact('conversation', 'participants', 'messages', 'senderName', 'senderLastSeen', 'actingName'));
    }

    private function relativeLastSeen(?string $lastActive): string
    {
        if (! $lastActive) {
            return 'Unknown';
        }

        $seconds = max(0, (int) now()->diffInSeconds(\Illuminate\Support\Carbon::parse($lastActive), true));
        if ($seconds < 60) {
            return '1 min ago';
        }
        if ($seconds < 3600) {
            $minutes = max(1, (int) floor($seconds / 60));
            return $minutes.' '.($minutes === 1 ? 'min' : 'mins').' ago';
        }
        if ($seconds < 86400) {
            $hours = max(1, (int) floor($seconds / 3600));
            return $hours.' '.($hours === 1 ? 'hr' : 'hrs').' ago';
        }
        if ($seconds < 604800) {
            $days = max(1, (int) floor($seconds / 86400));
            return $days.' '.($days === 1 ? 'day' : 'days').' ago';
        }

        $weeks = max(1, (int) floor($seconds / 604800));
        return $weeks.' '.($weeks === 1 ? 'week' : 'weeks').' ago';
    }

    public function reply(Request $request, int $conversation, AdminAudit $audit)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:3000'], 'reason' => ['nullable', 'string', 'max:500']]);
        $auditReason = trim((string) ($data['reason'] ?? '')) ?: 'Support reply sent from the admin inbox.';
        $now = now();
        $id = DB::table('private_messages')->insertGetId(['conversation_id' => $conversation, 'sender_type' => 'admin', 'sender_user_id' => null, 'sender_admin_id' => Auth::guard('admin')->id(), 'body' => trim(strip_tags($data['body'])), 'created_at' => $now]);
        // Clear the inbound flag so the next member message emails the admin again, and
        // re-anchor the reminder clock to this reply.
        DB::table('conversations')->where('id', $conversation)->update(['updated_at' => $now, 'admin_notified_at' => null, 'admin_replied_at' => $now, 'member_reminded_at' => null]);

        $mailer = app(SupportConversationMailer::class);
        $exchange = $mailer->exchange($conversation);
        if ($exchange) {
            $member = $exchange['member'];
            DB::table('notifications')->insert(['user_id' => $member->id, 'title' => $exchange['acting_as']->username.' replied to your message', 'body' => 'You received a reply on Dark Quora.', 'link' => app_url('messages/'.$conversation), 'target_type' => 'message', 'target_id' => $id, 'is_read' => 0, 'created_at' => $now]);
        }
        $mailer->notifyMemberOfReply($conversation, (int) $id);

        $audit->record((int) Auth::guard('admin')->id(), 'message.support_reply', 'conversation', $conversation, null, ['message_id' => $id, 'sender_label' => $exchange['acting_as']->username ?? 'Dark Quora Support'], $auditReason);

        return back()->with('status', $exchange ? 'Reply delivered to '.$exchange['member']->username.' as '.$exchange['acting_as']->username.'.' : 'Reply sent as Dark Quora Support.');
    }

    public function resolveReport(Request $request, int $report, AdminAudit $audit)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $before = DB::table('message_reports')->where('id', $report)->where('state', 'open')->first();
        abort_unless($before, 404);
        DB::table('message_reports')->where('id', $report)->update(['state' => 'resolved', 'resolved_by' => Auth::guard('admin')->id(), 'resolved_at' => now()]);
        $audit->record((int) Auth::guard('admin')->id(), 'message.report_resolved', 'message_report', $report, ['state' => 'open'], ['state' => 'resolved'], $data['reason']);
        return back()->with('status', 'Message report marked resolved.');
    }
}
