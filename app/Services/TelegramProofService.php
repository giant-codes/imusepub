<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TelegramProofService
{
    public const PREFIX = 'Quesvi connect ';

    public function issue(string $username, int $userId): array
    {
        $telegram = app(TelegramService::class);
        $chat = $telegram->api('getChat', ['chat_id' => '@'.$username], true);
        $admins = $telegram->api('getChatAdministrators', ['chat_id' => '@'.$username], true);
        if (! is_array($chat) || ($chat['type'] ?? '') !== 'channel'
            || ! preg_match('/^-?[0-9]{1,19}$/D', (string) ($chat['id'] ?? ''))
            || ! is_array($admins)) {
            throw ValidationException::withMessages(['channel' => 'The public channel could not be checked. Add the configured bot as an administrator, then try again.']);
        }
        $bot = ltrim((string) config('services.telegram.bot_username'), '@');
        $botPresent = collect($admins)->contains(fn ($admin) => is_array($admin)
            && strcasecmp((string) ($admin['user']['username'] ?? ''), $bot) === 0
            && in_array($admin['status'] ?? '', ['creator', 'administrator'], true));
        if ($bot === '' || ! $botPresent) {
            throw ValidationException::withMessages(['channel' => 'The configured bot must be a channel administrator before you can prove control.']);
        }
        if (DB::table('telegram_channels')->where('telegram_channel_id', (string) $chat['id'])->exists()) {
            throw ValidationException::withMessages(['channel' => 'This channel is already connected. Existing ownership has not been changed.']);
        }
        $token = bin2hex(random_bytes(32));
        $expires = now()->addMinutes(10);
        $id = DB::transaction(function () use ($userId, $chat, $username, $token, $expires) {
            // A new challenge invalidates this requester's older unconsumed challenges.
            DB::table('telegram_connection_proofs')->where('user_id', $userId)->whereNull('consumed_at')->update(['expires_at' => now()]);

            return DB::table('telegram_connection_proofs')->insertGetId([
                'user_id' => $userId, 'telegram_channel_id' => (string) $chat['id'],
                'telegram_username' => $chat['username'] ?? $username,
                'title' => mb_substr((string) ($chat['title'] ?? $username), 0, 180),
                'description' => $chat['description'] ?? null,
                'token_hash' => hash('sha256', $token), 'created_at' => now(),
                'expires_at' => $expires,
            ]);
        });

        return ['id' => $id, 'message' => self::PREFIX.$token, 'channel' => $chat['username'] ?? $username, 'expires_at' => $expires->toIso8601String()];
    }

    public function consume(array $message, bool $edited): ?array
    {
        $text = $message['text'] ?? '';
        if (! is_string($text) || ! preg_match('/^'.preg_quote(self::PREFIX, '/').'([a-f0-9]{64})$/D', $text, $match)) {
            return null;
        }
        // Only an original channel_post can prove control. Forwarded copies, edits,
        // captions, and messages from another chat cannot substitute for it.
        if ($edited || ($message['chat']['type'] ?? '') !== 'channel' || isset($message['forward_origin']) || isset($message['forward_from_chat'])) {
            return ['ok' => true, 'proof' => 'rejected'];
        }

        return DB::transaction(function () use ($message, $match) {
            $proof = DB::table('telegram_connection_proofs')->where('token_hash', hash('sha256', $match[1]))->lockForUpdate()->first();
            if (! $proof || $proof->consumed_at || Carbon::parse($proof->expires_at)->lte(now())
                || (string) $proof->telegram_channel_id !== (string) $message['chat']['id']
                || (int) $message['date'] < Carbon::parse($proof->created_at)->timestamp
                || (int) $message['date'] > now()->addMinute()->timestamp) {
                return ['ok' => true, 'proof' => 'rejected'];
            }
            // Never change historical ownership, even when the same challenge is
            // delivered concurrently with another successful connection.
            $channel = DB::table('telegram_channels')->where('telegram_channel_id', $proof->telegram_channel_id)->lockForUpdate()->first();
            if (! $channel) {
                $id = DB::table('telegram_channels')->insertGetId([
                    'telegram_channel_id' => $proof->telegram_channel_id,
                    'telegram_username' => $proof->telegram_username, 'title' => $proof->title,
                    'description' => $proof->description, 'owner_user_id' => $proof->user_id,
                    'created_at' => now(),
                ]);
            } else {
                DB::table('telegram_connection_proofs')->where('id', $proof->id)->update(['consumed_at' => now(), 'expires_at' => now()]);
                return ['ok' => true, 'proof' => 'already_connected'];
            }
            DB::table('telegram_connection_proofs')->where('id', $proof->id)->update(['consumed_at' => now(), 'connected_channel_id' => $id]);

            return ['ok' => true, 'proof' => 'connected'];
        });
    }

    public function status(int $proofId, int $userId): array
    {
        $proof = DB::table('telegram_connection_proofs')->where('id', $proofId)->where('user_id', $userId)->first();
        abort_unless($proof, 404);
        if ($proof->connected_channel_id) {
            return ['state' => 'connected', 'url' => app_url('dashboard?section=channel&channel_id='.$proof->connected_channel_id)];
        }
        if ($proof->consumed_at) {
            return ['state' => 'unavailable'];
        }

        return ['state' => Carbon::parse($proof->expires_at)->lte(now()) ? 'expired' : 'pending'];
    }
}
