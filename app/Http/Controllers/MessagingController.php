<?php

namespace App\Http\Controllers;

use App\Support\CountryCatalog;
use App\Services\SupportConversationMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class MessagingController extends Controller
{
    public function index(Request $request)
    {
        $userId = (int) $request->user()->id;
        $pageNumber = max(1, min(10000, (int) $request->query('page', 1)));
        $perPage = $pageNumber === 1 ? 15 : 10;
        $offset = $pageNumber === 1 ? 0 : 15 + (($pageNumber - 2) * 10);
        $query = DB::table('conversation_participants as mine')->join('conversations as c', 'c.id', '=', 'mine.conversation_id')->where('mine.user_id', $userId)->where('mine.hidden_for_user', false);
        $totalRows = (clone $query)->count('c.id');
        $rows = (clone $query)->orderByDesc('c.updated_at')->orderByDesc('c.id')->offset($offset)->limit($perPage)->get(['c.id as conversation_id', 'c.updated_at', 'mine.last_read_at']);
        $hasMoreConversations = $offset + $rows->count() < $totalRows;
        foreach ($rows as $row) {
            $other = DB::table('conversation_participants as cp')->join('users as u', 'u.id', '=', 'cp.user_id')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')->where('cp.conversation_id', $row->conversation_id)->where('cp.user_id', '!=', $userId)->select('u.id', 'u.username', 'p.country_code')->first();
            $row->other = $other;
            $row->latest = DB::table('private_messages')->where('conversation_id', $row->conversation_id)->whereNull('deleted_at')->orderByDesc('id')->value('body');
            $row->unread = DB::table('private_messages')->where('conversation_id', $row->conversation_id)->whereNull('deleted_at')->where('created_at', '>', $row->last_read_at ?? '1970-01-01')->where(function ($q) use ($userId) { $q->whereNull('sender_user_id')->orWhere('sender_user_id', '!=', $userId); })->count();
        }

        return view('messages.index', compact('rows', 'hasMoreConversations', 'pageNumber'));
    }

    public function startForm(Request $request)
    {
        $users = DB::table('users as u')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')->where('u.id', '!=', $request->user()->id)->whereNotIn('u.id', function ($query) use ($request) { $query->select('blocked_user_id')->from('user_blocks')->where('user_id', $request->user()->id); })->select('u.id', 'u.username', 'p.country_code')->orderBy('u.username')->limit(1000)->get();
        $selectedUserId = (int) $request->query('user_id', 0);
        if ($selectedUserId > 0 && $selectedUserId !== (int) $request->user()->id && ! $users->contains(fn ($user) => (int) $user->id === $selectedUserId)) {
            $selectedUser = DB::table('users as u')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
                ->where('u.id', $selectedUserId)->where('u.id', '!=', $request->user()->id)
                ->whereNotIn('u.id', function ($query) use ($request) { $query->select('blocked_user_id')->from('user_blocks')->where('user_id', $request->user()->id); })
                ->select('u.id', 'u.username', 'p.country_code')->first();
            if ($selectedUser) {
                $users->prepend($selectedUser);
            }
        }

        return view('messages.start', compact('users', 'selectedUserId'));
    }

    public function start(Request $request)
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $otherId = (int) $data['user_id'];
        $current = (int) $request->user()->id;
        abort_if($otherId === $current, 422, 'You cannot message yourself.');
        abort_if(DB::table('user_blocks')->where(['user_id' => $current, 'blocked_user_id' => $otherId])->orWhere(['user_id' => $otherId, 'blocked_user_id' => $current])->exists(), 403, 'Messaging is unavailable between these accounts.');
        $conversationId = DB::transaction(function () use ($current, $otherId) {
            $existing = DB::table('conversation_participants as a')->join('conversation_participants as b', 'b.conversation_id', '=', 'a.conversation_id')->where('a.user_id', $current)->where('b.user_id', $otherId)->where('a.hidden_for_user', false)->where('b.hidden_for_user', false)->whereRaw('(SELECT COUNT(*) FROM conversation_participants cp WHERE cp.conversation_id=a.conversation_id)=2')->value('a.conversation_id');
            if ($existing) {
                return (int) $existing;
            }
            $id = DB::table('conversations')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
            DB::table('conversation_participants')->insert([['conversation_id' => $id, 'user_id' => $current, 'last_read_at' => now(), 'created_at' => now()], ['conversation_id' => $id, 'user_id' => $otherId, 'last_read_at' => null, 'created_at' => now()]]);

            return (int) $id;
        });

        return redirect(app_url('messages/'.$conversationId));
    }

    public function show(Request $request, int $conversation)
    {
        $userId = (int) $request->user()->id;
        $participant = DB::table('conversation_participants')->where(['conversation_id' => $conversation, 'user_id' => $userId])->first();
        abort_unless($participant, 404);
        DB::table('conversation_participants')->where(['conversation_id' => $conversation, 'user_id' => $userId])->update(['last_read_at' => now(), 'hidden_for_user' => false]);
        $other = DB::table('conversation_participants as cp')->join('users as u', 'u.id', '=', 'cp.user_id')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')->where('cp.conversation_id', $conversation)->where('cp.user_id', '!=', $userId)->select('u.id', 'u.username', 'p.country_code')->first();
        abort_unless($other, 404);
        $page = DB::table('private_messages')->where('conversation_id', $conversation)->whereNull('deleted_at')->orderByDesc('id')->paginate(50)->withQueryString();
        $messages = $page->getCollection()->reverse()->values();
        $page->setCollection($messages);
        $lastSeen = $this->lastSeen((int) $other->id);
        $blocked = DB::table('user_blocks')->where(['user_id' => $userId, 'blocked_user_id' => $other->id])->exists();
        $muted = (bool) $participant->muted;

        return response()->view('messages.show', compact('conversation', 'participant', 'other', 'page', 'lastSeen', 'blocked', 'muted'))->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function send(Request $request, int $conversation)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:3000']]);
        $userId = (int) $request->user()->id;
        $key = 'message:'.$userId;
        abort_if(RateLimiter::tooManyAttempts($key, 30), 429, 'Please wait before sending another message.');
        $participants = DB::table('conversation_participants')->where('conversation_id', $conversation)->orderBy('user_id')->get();
        abort_unless($participants->contains('user_id', $userId) && $participants->count() === 2, 404);
        $other = (int) $participants->firstWhere('user_id', '!=', $userId)->user_id;
        abort_if(DB::table('user_blocks')->where(['user_id' => $userId, 'blocked_user_id' => $other])->orWhere(['user_id' => $other, 'blocked_user_id' => $userId])->exists(), 403, 'Messaging is unavailable between these accounts.');
        $body = trim(strip_tags($data['body']));
        abort_if($body === '', 422, 'Enter a message.');
        $previous = DB::table('private_messages')->where('conversation_id', $conversation)->whereNull('deleted_at')->orderByDesc('id')->first(['id', 'sender_type']);
        $id = DB::table('private_messages')->insertGetId(['conversation_id' => $conversation, 'sender_type' => 'user', 'sender_user_id' => $userId, 'body' => $body, 'created_at' => now()]);

        // The member only ever talks to the admin inbox, so the admin is emailed
        // instead of the other member. One email per pending inbound burst.
        $alreadyNotified = DB::table('conversations')->where('id', $conversation)->value('admin_notified_at');
        $notifyAdmin = $previous === null || $previous->sender_type !== 'user' || $alreadyNotified === null;
        $updates = ['updated_at' => now(), 'awaiting_user_id' => $userId, 'member_reminded_at' => null];
        if ($notifyAdmin) {
            $updates['admin_notified_at'] = now();
        }
        DB::table('conversations')->where('id', $conversation)->update($updates);
        if ($notifyAdmin) {
            app(SupportConversationMailer::class)->notifyAdminOfInbound($conversation, (int) $id);
        }
        RateLimiter::hit($key, 60);

        return redirect(app_url('messages/'.$conversation));
    }

    public function block(Request $request, int $conversation, int $user)
    {
        $current = (int) $request->user()->id;
        abort_unless(DB::table('conversation_participants')->where(['conversation_id' => $conversation, 'user_id' => $current])->exists(), 404);
        abort_unless(DB::table('conversation_participants')->where(['conversation_id' => $conversation, 'user_id' => $user])->exists(), 404);
        DB::table('user_blocks')->insertOrIgnore(['user_id' => $current, 'blocked_user_id' => $user, 'created_at' => now()]);

        return redirect(app_url('messages'))->with('status', 'User blocked. This conversation cannot receive new messages.');
    }

    public function mute(Request $request, int $conversation)
    {
        $current = (int) $request->user()->id;
        $row = DB::table('conversation_participants')->where(['conversation_id' => $conversation, 'user_id' => $current])->first();
        abort_unless($row, 404);
        DB::table('conversation_participants')->where(['conversation_id' => $conversation, 'user_id' => $current])->update(['muted' => ! $row->muted]);

        return back()->with('status', $row->muted ? 'Conversation unmuted.' : 'Conversation muted.');
    }

    public function hide(Request $request, int $conversation)
    {
        $current = (int) $request->user()->id;
        abort_unless(DB::table('conversation_participants')->where(['conversation_id' => $conversation, 'user_id' => $current])->exists(), 404);
        DB::table('conversation_participants')->where(['conversation_id' => $conversation, 'user_id' => $current])->update(['hidden_for_user' => true]);

        return redirect(app_url('messages'))->with('status', 'Conversation hidden from your inbox.');
    }

    public function report(Request $request, int $conversation)
    {
        $data = $request->validate(['message_id' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'in:spam,harassment,scam,illegal,hate,privacy,other'], 'note' => ['nullable', 'string', 'max:1000']]);
        $current = (int) $request->user()->id;
        abort_unless(DB::table('conversation_participants')->where(['conversation_id' => $conversation, 'user_id' => $current])->exists(), 404);
        abort_unless(DB::table('private_messages')->where(['id' => $data['message_id'], 'conversation_id' => $conversation])->exists(), 404);
        DB::table('message_reports')->insert(['message_id' => $data['message_id'], 'reporter_id' => $current, 'reason' => $data['reason'], 'note' => $data['note'] ?? null, 'state' => 'open', 'created_at' => now()]);

        return back()->with('status', 'Message report submitted privately to Dark Quora moderators.');
    }

    private function lastSeen(int $userId): string
    {
        $active = DB::table('user_sessions')->where('user_id', $userId)->max('last_active');
        if (! $active || now()->diffInMinutes($active, true) > 20) {
            return 'recently';
        }
        $minutes = max(0, (int) now()->diffInMinutes($active, true));

        return $minutes < 2 ? 'Online' : ($minutes >= 60 ? '1 hr ago' : $minutes.' min ago');
    }
}
