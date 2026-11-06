<?php

namespace App\Http\Controllers;

use App\Services\TelegramChangeService;
use App\Services\TelegramMediaService;
use App\Services\TelegramProofService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;
use Throwable;

class TelegramController extends Controller
{
    public function __construct(private TelegramService $telegram, private TelegramMediaService $media, private TelegramChangeService $changes, private TelegramProofService $proofs) {}

    public function connect(Request $request)
    {
        if ($request->isMethod('post')) {
            foreach (['channel', 'owner'] as $field) {
                if (is_string($request->input($field))) {
                    $request->merge([$field => ltrim(trim($request->input($field)), '@')]);
                }
            }
            $data = $request->validate(['channel' => ['required', 'string', 'regex:/^[A-Za-z][A-Za-z0-9_]{4,31}$/D']]);
            $challenge = $this->proofs->issue($data['channel'], $request->user()->id);
            $request->session()->put('telegram_connection_challenge', $challenge);

            return redirect(app_url('communities/connect_telegram'))->with('status', 'Challenge created. Post the exact verification message in your channel within ten minutes.');
        }

        $challenge = $request->session()->get('telegram_connection_challenge');
        $proofState = is_array($challenge) ? $this->proofs->status((int) $challenge['id'], $request->user()->id) : null;

        return view('communities.connect', ['botUsername' => ltrim((string) config('services.telegram.bot_username', ''), '@'), 'challenge' => $challenge, 'proofState' => $proofState]);
    }

    public function connectionStatus(Request $request)
    {
        $data = $request->validate(['proof_id' => 'required|integer|min:1']);

        return response()->json($this->proofs->status((int) $data['proof_id'], $request->user()->id))->header('Cache-Control', 'private, no-store');
    }

    private function channelFor(Request $request, bool $idOnly = false): object
    {
        $query = DB::table('telegram_channels');
        if ($request->filled('channel_id')) {
            $data = $request->validate(['channel_id' => 'required|integer|min:1|max:2147483647']);
            $query->where('id', $data['channel_id']);
        } elseif (! $idOnly) {
            $data = $request->validate(['channel' => ['required', 'string', 'regex:/^@?[A-Za-z][A-Za-z0-9_]{4,31}$/D']]);
            $query->where('telegram_username', ltrim($data['channel'], '@'));
        } else {
            abort(404, 'Channel not found.');
        }
        $channel = $query->first();
        abort_unless($channel, 404, 'Channel not found.');
        if (! $channel->telegram_username) {
            abort_unless((int) $channel->owner_user_id === (int) $request->user()->id || DB::table('channel_followers')->where('channel_id', $channel->id)->where('user_id', $request->user()->id)->exists(), 403);
        }

        return $channel;
    }

    private function postsQuery(int $channelId, int $userId)
    {
        return DB::table('telegram_posts as tp')->where('tp.channel_id', $channelId)->select('tp.*')
            ->selectSub(DB::table('post_likes as pl')->selectRaw('COUNT(*)')->whereColumn('pl.post_id', 'tp.id')->where('pl.type', 'like'), 'like_count')
            ->selectSub(DB::table('post_likes as pl')->select('type')->whereColumn('pl.post_id', 'tp.id')->where('pl.user_id', $userId)->limit(1), 'user_reaction');
    }

    public function channel(Request $request)
    {
        $data = $request->validate(['before' => 'nullable|integer|min:1|max:2147483647']);
        $changeCursor = $this->changes->snapshot();
        $channel = $this->channelFor($request);
        $following = DB::table('channel_followers')->where('channel_id', $channel->id)->where('user_id', $request->user()->id)->exists();
        $subscriberCount = DB::table('channel_followers')->where('channel_id', $channel->id)->count();
        $query = $this->postsQuery($channel->id, $request->user()->id);
        if (isset($data['before'])) {
            $query->where('tp.telegram_message_id', '<', $data['before']);
        }
        $posts = $query->orderByDesc('tp.posted_at')->orderByDesc('tp.telegram_message_id')->limit(100)->get()->reverse()->values();
        foreach ($posts as $post) {
            $post->telegram_username = $channel->telegram_username;
        }
        $bounds = $this->telegram->historyBounds($channel->id);
        $oldestShown = (int) $posts->min('telegram_message_id');
        $olderStored = $oldestShown > 0 && DB::table('telegram_posts')->where('channel_id', $channel->id)->where('telegram_message_id', '<', $oldestShown)->exists();

        return view('communities.channel', compact('channel', 'following', 'subscriberCount', 'posts', 'bounds', 'oldestShown', 'olderStored', 'changeCursor'));
    }

    public function follow(Request $request)
    {
        return $this->subscription($request, true);
    }

    public function unfollow(Request $request)
    {
        return $this->subscription($request, false);
    }

    private function subscription(Request $request, bool $following)
    {
        $channel = $this->channelFor($request, true);
        $key = ['channel_id' => $channel->id, 'user_id' => $request->user()->id];
        if ($following) {
            DB::table('channel_followers')->insertOrIgnore($key + ['followed_at' => now()]);
        } else {
            DB::table('channel_followers')->where($key)->delete();
        }
        $followers = DB::table('channel_followers')->where('channel_id', $channel->id)->count();
        if ($request->expectsJson()) {
            return response()->json(['followers' => $followers, 'followers_display' => format_compact_count($followers), 'following' => $following, 'telegram_subscriber_estimate' => $channel->subscriber_count]);
        }

        return redirect(app_url('dashboard?section=channel&channel='.rawurlencode($channel->telegram_username ?? '').'&channel_id='.$channel->id));
    }

    public function react(Request $request)
    {
        $data = $request->validate(['post_id' => 'required|integer|min:1', 'type' => 'nullable|in:like,dislike', 'channel' => 'nullable|string|max:120']);
        $post = DB::table('telegram_posts as tp')->join('telegram_channels as tc', 'tc.id', '=', 'tp.channel_id')->where('tp.id', $data['post_id'])->select('tp.id', 'tc.id as channel_id', 'tc.telegram_username', 'tc.owner_user_id')->first();
        abort_unless($post, 404, 'Post not found.');
        if (! $post->telegram_username) {
            abort_unless((int) $post->owner_user_id === (int) $request->user()->id || DB::table('channel_followers')->where('channel_id', $post->channel_id)->where('user_id', $request->user()->id)->exists(), 403);
        }
        DB::table('post_likes')->updateOrInsert(['post_id' => $post->id, 'user_id' => $request->user()->id], ['type' => $data['type'] ?? 'like', 'created_at' => now()]);
        if ($request->expectsJson()) {
            return response()->json(['liked' => ($data['type'] ?? 'like') === 'like', 'likes' => DB::table('post_likes')->where('post_id', $post->id)->where('type', 'like')->count()]);
        }

        return redirect(app_url($request->filled('channel') ? 'dashboard?section=channel&channel='.rawurlencode($post->telegram_username ?? '').'&channel_id='.$post->channel_id : 'dashboard?section=feed'));
    }

    public function history(Request $request)
    {
        $data = $request->validate(['before' => 'nullable|integer|min:0|max:2147483647']);
        $channel = $this->channelFor($request, true);
        $result = $this->telegram->history($channel, (int) ($data['before'] ?? 0));
        if ($request->expectsJson()) {
            return response()->json($result)->header('Cache-Control', 'private, no-store');
        }
        $cursor = ! empty($result['available']) && (int) ($data['before'] ?? 0) > 0 ? '&before='.(int) $data['before'] : '';

        return redirect(app_url('dashboard?section=channel&channel='.rawurlencode($channel->telegram_username ?? '').'&channel_id='.$channel->id.$cursor))->with($result['available'] ? 'status' : 'error', $result['available'] ? 'Public history refreshed.' : $result['error']);
    }

    public function poll(Request $request)
    {
        $data = $request->validate(['after' => 'nullable|integer|min:0|max:2147483647', 'since' => 'nullable|integer|min:0|max:9007199254740991']);
        $channel = $this->channelFor($request, true);
        $after = (int) ($data['after'] ?? 0);
        $since = (int) ($data['since'] ?? 0);
        $query = $this->postsQuery($channel->id, $request->user()->id);
        $rows = isset($data['since'])
            ? $query->where('tp.change_version', '>', $since)->orderBy('tp.change_version')->orderBy('tp.id')->limit(21)->get()
            : $query->where('tp.id', '>', $after)->orderBy('tp.id')->limit(21)->get();
        $hasMore = $rows->count() > 20;
        $posts = [];
        foreach ($rows->take(20) as $row) {
            $row->telegram_username = $channel->telegram_username;
            $posts[] = ['id' => $row->id, 'html' => view('communities.post', ['post' => $row, 'channel' => $channel])->render()];
            $after = max($after, (int) $row->id);
            $since = max($since, (int) $row->change_version);
        }

        return response()->json(['posts' => $posts, 'count' => count($posts), 'has_more' => $hasMore, 'next_after' => $after, 'next_cursor' => $since])->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer|min:1']);
        $post = DB::table('telegram_posts as tp')->join('telegram_channels as tc', 'tc.id', '=', 'tp.channel_id')->where('tp.id', $data['id'])->select('tp.*', 'tc.telegram_username', 'tc.owner_user_id')->first();
        abort_unless($post, 404, 'File not found.');
        if (! $post->telegram_username) {
            abort_unless((int) $post->owner_user_id === (int) $request->user()->id || DB::table('channel_followers')->where('channel_id', $post->channel_id)->where('user_id', $request->user()->id)->exists(), 403);
        }
        $metadata = $this->telegram->metadata($post);
        $path = $this->media->cachedPath($metadata, $post->channel_id, (int) $post->telegram_message_id);
        abort_unless($path, 404, 'File is currently unavailable. Open the original Telegram post to try again.');

        $name = $this->media->safeName($metadata['name'] ?? '', 'telegram-file.'.pathinfo($path, PATHINFO_EXTENSION));
        $inline = $request->query('inline') === '1' && ($metadata['storage'] ?? '') === 'private'
            && in_array($metadata['kind'] ?? '', ['image', 'video', 'audio'], true);
        // Inline playback still needs the media bytes; only explicit attachment downloads are denied.
        abort_if(! $inline && app(\App\Services\AdminSettings::class)->contentProtectionEnabled(), 403, 'Attachment downloads are disabled.');
        $headers = ['Content-Type' => $inline ? (new \finfo(FILEINFO_MIME_TYPE))->file($path) : 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'"];

        return $inline ? response()->file($path, $headers) : response()->download($path, $name, $headers);
    }

    public function webhook(Request $request)
    {
        $secret = config('services.telegram.webhook_secret', '');
        if (! is_string($secret) || $secret === '') {
            return response()->json(['ok' => false, 'error' => 'Webhook is not configured'], 503);
        }
        $provided = $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        if (! is_string($provided) || ! hash_equals($secret, $provided)) {
            return response()->json(['ok' => false, 'error' => 'Unauthorized webhook'], 403);
        }
        if ((int) $request->header('Content-Length', 0) > 1048576 || strlen($request->getContent()) > 1048576) {
            return response()->json(['ok' => false, 'error' => 'Payload is too large'], 413);
        }
        $newFiles = [];
        try {
            $update = json_decode($request->getContent(), true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if (! is_array($update) || ! (is_int($update['update_id'] ?? null) || is_string($update['update_id'] ?? null)) || ! preg_match('/^[0-9]{1,19}$/D', (string) $update['update_id'])) {
                throw new InvalidArgumentException('Invalid update.');
            }
            $message = $update['edited_channel_post'] ?? $update['channel_post'] ?? null;
            if ($message === null && ! array_key_exists('channel_post', $update) && ! array_key_exists('edited_channel_post', $update)) {
                return response()->json(['ok' => true, 'ignored' => true]);
            }
            if (! is_array($message) || ! is_array($message['chat'] ?? null) || ! (is_int($message['chat']['id'] ?? null) || is_string($message['chat']['id'] ?? null)) || ! preg_match('/^-?[0-9]{1,19}$/D', (string) $message['chat']['id']) || ! is_int($message['message_id'] ?? null) || $message['message_id'] < 1 || ! is_int($message['date'] ?? null) || $message['date'] < 1 || $message['date'] > 2147483647) {
                throw new InvalidArgumentException('Invalid message.');
            }
            $text = $message['caption'] ?? $message['text'] ?? '';
            if (! is_string($text) || strlen($text) > 60000) {
                throw new InvalidArgumentException('Invalid message text.');
            }
            $proofResult = $this->proofs->consume($message, isset($update['edited_channel_post']));
            if ($proofResult !== null) {
                return response()->json($proofResult);
            }
            $spec = $this->media->specification($message);
            $result = DB::transaction(function () use ($update, $message, $text, $spec, &$newFiles) {
                $this->changes->lock();
                $channel = DB::table('telegram_channels')->where('telegram_channel_id', (string) $message['chat']['id'])->lockForUpdate()->first();
                if (! $channel) {
                    return ['ok' => true, 'ignored' => true];
                }
                $post = DB::table('telegram_posts')->where('channel_id', $channel->id)->where('telegram_message_id', $message['message_id'])->lockForUpdate()->first();
                $oldMetadata = $post ? $this->telegram->metadata($post) : [];
                $hydrate = $post && ($oldMetadata['source'] ?? '') === 'public_history';
                if ($post && ! isset($update['edited_channel_post']) && ! $hydrate) {
                    return ['ok' => true, 'duplicate' => true];
                }
                $source = is_string($channel->telegram_username) && preg_match('/^[A-Za-z][A-Za-z0-9_]{4,31}$/D', $channel->telegram_username) ? 'https://t.me/'.$channel->telegram_username.'/'.$message['message_id'] : null;
                $entities = $message['caption_entities'] ?? $message['entities'] ?? [];
                $entities = is_array($entities) ? array_values(array_filter(array_slice($entities, 0, 100), function ($entity) {
                    return is_array($entity) && is_string($entity['type'] ?? null) && preg_match('/^[a-z_]{1,40}$/D', $entity['type']) && is_int($entity['offset'] ?? null) && $entity['offset'] >= 0 && is_int($entity['length'] ?? null) && $entity['length'] > 0;
                })) : [];
                $metadata = ['source' => 'bot_api', 'source_url' => $source, 'entities' => $entities, 'status' => 'none', 'embed' => false];
                $mediaUrl = null;
                $mediaType = null;
                if ($spec) {
                    $stored = $this->media->store($spec, $channel->id, $message['message_id'], $oldMetadata, $newFiles, ! $channel->telegram_username);
                    $metadata = array_merge($metadata, $spec, $stored, ['original_kind' => $spec['kind'], 'embed' => $stored['status'] !== 'cached' && $source !== null]);
                    $metadata['name'] = $this->media->safeName($spec['name']);
                    if (pathinfo($metadata['name'], PATHINFO_EXTENSION) === '' && ! empty($stored['storage_key'])) {
                        $metadata['name'] .= '.'.pathinfo($stored['storage_key'], PATHINFO_EXTENSION);
                    }
                    $mediaUrl = $stored['url'] ?? null;
                    $mediaType = $stored['kind'];
                }
                $values = ['text' => $text, 'media_url' => $mediaUrl, 'media_type' => $mediaType, 'preview_image_url' => null, 'posted_at' => $this->telegram->databaseTime($message['date']), 'metadata_json' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)];
                if ($post) {
                    DB::table('telegram_posts')->where('id', $post->id)->update($values);
                    $id = $post->id;
                } else {
                    $id = DB::table('telegram_posts')->insertGetId($values + ['channel_id' => $channel->id, 'telegram_message_id' => $message['message_id']]);
                }
                if (($metadata['storage'] ?? '') === 'private') {
                    DB::table('telegram_posts')->where('id', $id)->update(['media_url' => app_url('telegram_file?id='.$id)]);
                }
                $this->changes->record((int) $id);
                if (! $post) {
                    $emailNotifications = app(\App\Services\QuesviEmailNotifications::class);
                    $followers = DB::table('channel_followers')->where('channel_id', $channel->id)->pluck('user_id');
                    foreach ($followers as $followerId) {
                        $emailNotifications->recordNotification(['user_id' => $followerId, 'title' => 'New channel post', 'body' => 'A new post is available in '.($channel->title ?: 'your community').'.', 'link' => app_url('dashboard?section=channel&channel='.rawurlencode($channel->telegram_username ?? '').'&channel_id='.$channel->id), 'is_read' => 0, 'created_at' => now()]);
                    }
                }

                return ['ok' => true, 'edited' => (bool) $post, 'hydrated' => (bool) $hydrate];
            });

            return response()->json($result);
        } catch (JsonException|InvalidArgumentException $failure) {
            $this->media->rollback($newFiles);

            return response()->json(['ok' => false, 'error' => 'Invalid update payload'], 400);
        } catch (Throwable $failure) {
            $this->media->rollback($newFiles);
            Log::warning('Telegram webhook retry required.', ['failure' => get_class($failure)]);

            return response()->json(['ok' => false, 'error' => 'Update could not be saved; retry required'], 503)->header('Retry-After', '10');
        }
    }
}
