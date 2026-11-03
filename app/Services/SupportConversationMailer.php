<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Professional transactional email for the admin-mediated private messaging flow.
 *
 * A member who writes to another member only ever reaches the admin inbox. The
 * admin answers on behalf of the other member, and this service keeps the member
 * convinced they are chatting with that member: emails are always worded as
 * "<member> replied to your message on Dark Quora".
 */
class SupportConversationMailer
{
    public function __construct(private MailDelivery $mail) {}

    /** Email every active administrator that a member sent a new private message. */
    public function notifyAdminOfInbound(int $conversationId, int $messageId): int
    {
        $inbound = DB::table('private_messages')->where('id', $messageId)->first();
        if (! $inbound || $inbound->sender_type !== 'user' || ! $inbound->sender_user_id) {
            return 0;
        }
        $sender = DB::table('users')->where('id', $inbound->sender_user_id)->first(['id', 'username']);
        if (! $sender) {
            return 0;
        }
        $recipient = DB::table('conversation_participants as p')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.conversation_id', $conversationId)
            ->where('p.user_id', '!=', $sender->id)
            ->value('u.username');

        $isNewConversation = DB::table('private_messages')
            ->where('conversation_id', $conversationId)
            ->where('id', '<', $messageId)
            ->doesntExist();

        $subject = $isNewConversation
            ? 'New Dark Quora conversation from '.$sender->username
            : $sender->username.' sent you a new Dark Quora message';

        $body = implode("\n", [
            'Hello Dark Quora team,',
            '',
            $sender->username.' has sent a new private message on Dark Quora.',
            '',
            'Exchange:    '.$sender->username.($recipient ? '  ->  '.$recipient : ''),
            'Received:    '.now()->format('D, j M Y H:i'),
            '',
            'Message:',
            '"'.$this->preview($inbound->body, 600).'"',
            '',
            'The member sees your reply as if it came from '.($recipient ?: 'the other member').'.',
            '',
            'Dark Quora',
        ]);

        return $this->dispatch($this->adminRecipients(), 'support_inbound', $subject, $body, 'support-inbound:'.$conversationId.':'.$messageId, 'Open the admin inbox', app_url('admin/messages/'.$conversationId));
    }

    /** Email the member that the admin replied (delivered as the other member). */
    public function notifyMemberOfReply(int $conversationId, int $adminMessageId): int
    {
        $exchange = $this->exchange($conversationId);
        if (! $exchange) {
            return 0;
        }
        $member = $exchange['member'];
        $acting = $exchange['acting_as'];

        $subject = $acting->username.' replied to your message on Dark Quora';

        return $this->dispatch(
            [$member->email],
            'support_reply',
            $subject,
            $this->memberBody($member->username, $acting->username, $this->body($adminMessageId), $this->originalMessage($conversationId, (int) $member->id), false),
            'support-reply:'.$conversationId.':'.$adminMessageId,
            'Read the reply',
            app_url('messages/'.$conversationId)
        );
    }

    /** Follow-up email when a member has not opened an unread reply within an hour. */
    public function notifyMemberReminder(int $conversationId, int $adminMessageId): int
    {
        $exchange = $this->exchange($conversationId);
        if (! $exchange) {
            return 0;
        }
        $member = $exchange['member'];
        $acting = $exchange['acting_as'];

        $subject = 'Reminder: '.$acting->username.' replied to your message on Dark Quora';

        return $this->dispatch(
            [$member->email],
            'support_reminder',
            $subject,
            $this->memberBody($member->username, $acting->username, $this->body($adminMessageId), $this->originalMessage($conversationId, (int) $member->id), true),
            'support-reminder:'.$conversationId.':'.$adminMessageId,
            'Read the reply',
            app_url('messages/'.$conversationId)
        );
    }

    /**
     * Resolve the member awaiting a reply and the identity the admin answers as.
     * The "acting as" member is always the other participant in a two-member thread.
     *
     * @return array{member: object, acting_as: object}|null
     */
    public function exchange(int $conversationId): ?array
    {
        $participants = DB::table('conversation_participants as p')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.conversation_id', $conversationId)
            ->orderBy('u.id')
            ->get(['u.id', 'u.username', 'u.email']);
        if ($participants->count() !== 2) {
            return null;
        }

        $awaitingId = (int) (DB::table('conversations')->where('id', $conversationId)->value('awaiting_user_id') ?? 0);
        $member = $awaitingId ? $participants->firstWhere('id', $awaitingId) : null;
        if (! $member) {
            $lastUserId = DB::table('private_messages')
                ->where('conversation_id', $conversationId)
                ->where('sender_type', 'user')
                ->orderByDesc('id')
                ->value('sender_user_id');
            $member = $lastUserId ? $participants->firstWhere('id', (int) $lastUserId) : $participants->first();
        }
        if (! $member) {
            return null;
        }
        $acting = $participants->first(fn ($p) => (int) $p->id !== (int) $member->id);
        if (! $acting) {
            return null;
        }

        return ['member' => $member, 'acting_as' => $acting];
    }

    private function memberBody(string $memberName, string $actingName, string $reply, ?string $original, bool $reminder): string
    {
        $lines = [
            'Hello '.$memberName.',',
            '',
            $reminder
                ? 'This is a friendly reminder that you have not yet read the reply from '.$actingName.' on Dark Quora.'
                : $actingName.' replied to your message on Dark Quora.',
            '',
            $actingName.' wrote:',
            '"'.$this->preview($reply, 600).'"',
            '',
        ];

        if ($original !== null && trim((string) $original) !== '') {
            $lines[] = '';
            $lines[] = 'Your original message:';
            $lines[] = '"'.$this->preview((string) $original, 300).'"';
        }

        $lines[] = '';
        $lines[] = 'Warm regards,';
        $lines[] = 'The Dark Quora Team';
        $lines[] = '';
        $lines[] = 'You received this email because you have a private conversation on Dark Quora.';

        return implode("\n", $lines);
    }

    private function body(int $messageId): string
    {
        return (string) DB::table('private_messages')->where('id', $messageId)->value('body');
    }

    private function originalMessage(int $conversationId, int $memberId): ?string
    {
        $body = DB::table('private_messages')
            ->where('conversation_id', $conversationId)
            ->where('sender_type', 'user')
            ->where('sender_user_id', $memberId)
            ->orderByDesc('id')
            ->value('body');

        return $body === null ? null : (string) $body;
    }

    /** @return array<int, string> */
    private function adminRecipients(): array
    {
        $emails = DB::table('admin_accounts')->where('active', 1)->whereNotNull('email')->pluck('email')->all();
        if ($emails === []) {
            $fallback = (string) config('mail.from.address');
            if ($fallback !== '') {
                $emails = [$fallback];
            }
        }
        $seen = [];
        $unique = [];
        foreach ($emails as $email) {
            $email = trim((string) $email);
            if ($email === '' || isset($seen[mb_strtolower($email)])) {
                continue;
            }
            $seen[mb_strtolower($email)] = true;
            $unique[] = $email;
        }

        return $unique;
    }

    /** @param array<int, string> $recipients */
    private function dispatch(array $recipients, string $template, string $subject, string $body, string $dedupeKey, ?string $actionLabel = null, ?string $actionUrl = null): int
    {
        $sent = 0;
        foreach ($recipients as $recipient) {
            $sent += (int) $this->mail->send($recipient, $template, $subject, $body, $dedupeKey.':'.$recipient, $actionLabel, $actionUrl);
        }

        return $sent;
    }

    private function preview(?string $text, int $limit): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $text)));

        return $clean === '' ? '(no text)' : Str::limit($clean, $limit);
    }
}
