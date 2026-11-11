<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class UnreadMessageCount
{
    public function forUser(int $userId): int
    {
        return (int) DB::table('conversation_participants as mine')
            ->join('private_messages as m', 'm.conversation_id', '=', 'mine.conversation_id')
            ->where('mine.user_id', $userId)
            ->where('mine.hidden_for_user', false)
            ->whereNull('m.deleted_at')
            ->whereRaw("m.created_at > COALESCE(mine.last_read_at, '1970-01-01 00:00:00')")
            ->where(fn ($query) => $query->whereNull('m.sender_user_id')->orWhere('m.sender_user_id', '!=', $userId))
            ->count();
    }
}
