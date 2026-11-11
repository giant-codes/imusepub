<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AdminUnreadMessageCount
{
    /** Count conversations whose latest non-deleted message is from a member. */
    public function count(): int
    {
        $latestMessages = DB::table('private_messages')
            ->whereNull('deleted_at')
            ->selectRaw('conversation_id, MAX(id) as latest_id')
            ->groupBy('conversation_id');

        return (int) DB::query()
            ->fromSub($latestMessages, 'latest_message')
            ->join('private_messages as message', 'message.id', '=', 'latest_message.latest_id')
            ->where('message.sender_type', 'user')
            ->count();
    }
}
