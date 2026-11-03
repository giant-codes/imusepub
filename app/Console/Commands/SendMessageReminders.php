<?php

namespace App\Console\Commands;

use App\Services\SupportConversationMailer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reminder sweep for the admin-mediated inbox.
 *
 * When an admin replies as the member the sender messaged, the sender is emailed
 * once. If they still have not opened the conversation an hour later they get a
 * second, identical-in-tone reminder so the thread stays believable.
 *
 * Safe to run on a schedule: the mail log dedupes on the admin message id and the
 * conversation records when it was last reminded.
 */
class SendMessageReminders extends Command
{
    protected $signature = 'messages:remind {--minutes=60}';

    protected $description = 'Email members who left an unread admin reply for more than an hour';

    public function handle(SupportConversationMailer $mailer): int
    {
        if (! Schema::hasColumn('conversations', 'member_reminded_at')) {
            $this->warn('conversations.member_reminded_at is missing - run migrations.');

            return self::SUCCESS;
        }

        $cutoff = now()->subMinutes(max(1, (int) $this->option('minutes')));
        $candidates = DB::table('conversations')
            ->whereNotNull('awaiting_user_id')
            ->whereNotNull('admin_replied_at')
            ->where('admin_replied_at', '<=', $cutoff)
            ->where(fn ($query) => $query->whereNull('member_reminded_at')->orWhereColumn('member_reminded_at', '<', 'admin_replied_at'))
            ->orderBy('admin_replied_at')
            ->limit(500)
            ->get(['id', 'awaiting_user_id', 'admin_replied_at']);

        $sent = 0;
        $unread = 0;
        foreach ($candidates as $conversation) {
            $last = DB::table('private_messages')
                ->where('conversation_id', $conversation->id)
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->first(['id', 'sender_type', 'created_at']);
            if (! $last || $last->sender_type !== 'admin') {
                continue;
            }
            $readAt = DB::table('conversation_participants')
                ->where('conversation_id', $conversation->id)
                ->where('user_id', $conversation->awaiting_user_id)
                ->value('last_read_at');
            if ($readAt !== null && $readAt >= $last->created_at) {
                continue;
            }

            $unread++;
            $sent += $mailer->notifyMemberReminder((int) $conversation->id, (int) $last->id);
            DB::table('conversations')->where('id', $conversation->id)->update(['member_reminded_at' => now()]);
        }

        $this->info(sprintf('%d reminder email(s) sent for %d unread conversation(s).', $sent, $unread));

        return self::SUCCESS;
    }
}
