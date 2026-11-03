<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class TelegramService
{
    public const HISTORY_LIMIT = 2097152;

    public function api(string $method, array $parameters = [], bool $cached = false): ?array
    {
        $token = (string) config('services.telegram.bot_token', '');
        if (! preg_match('/^[0-9]{5,15}:[A-Za-z0-9_-]{20,100}$/D', $token)) {
            return null;
        }
        $fetch = function () use ($method, $parameters, $token) {
            try {
                $response = Http::connectTimeout(2)->timeout(5)->withoutRedirecting()->asForm()->post('https://api.telegram.org/bot'.$token.'/'.$method, $parameters);
                if (! $response->successful() || strlen($response->body()) > self::HISTORY_LIMIT || $response->json('ok') !== true) {
                    return null;
                }
                $result = $response->json('result');

                return is_array($result) ? $result : null;
            } catch (Throwable $failure) {
                return null;
            }
        };

        return $cached ? Cache::remember('telegram-api:'.hash('sha256', $token.$method.json_encode($parameters)), 300, $fetch) : $fetch();
    }

    /** Compatibility bridge: connection now requires an exact-channel challenge. */
    public function connect(string $channel, string $owner, int $userId): object
    {
        return (object) app(TelegramProofService::class)->issue($channel, $userId);
    }

    public function databaseTime(int $timestamp): string
    {
        $zone = config('database.connections.'.DB::getDefaultConnection().'.timezone', config('app.timezone'));

        return Carbon::createFromTimestamp($timestamp, 'UTC')->setTimezone($zone)->format('Y-m-d H:i:s');
    }

    public function metadata(object|array $post): array
    {
        $value = (array) $post;
        $value = $value['metadata_json'] ?? [];
        if (is_array($value)) {
            return $value;
        }
        $metadata = is_string($value) ? json_decode($value, true) : null;

        return is_array($metadata) ? $metadata : [];
    }

    public function safeUrl(mixed $url, bool $local = false): string
    {
        if (! is_string($url)) {
            return '';
        }
        $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || preg_match('#(?:api\.telegram\.org/(?:file/)?bot|\bbot\d{5,}:[A-Za-z0-9_-]{15,})#i', $url)) {
            return '';
        }
        $parts = parse_url($url);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }
        if ($local && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return app_media_url($url);
        }
        if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return '';
        }

        return $local ? app_media_url($url) : $url;
    }

    public function escape(mixed $text): string
    {
        $text = preg_replace('#(?:https?://api\.telegram\.org/)?(?:file/)?bot\d{5,}:[A-Za-z0-9_-]{15,}[^\s<]*#i', '[Telegram media]', (string) $text);

        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function linkUrl(mixed $url): string
    {
        if (! is_string($url)) {
            return '';
        }
        $url = trim($url);
        if (preg_match('~^(?:[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?\.)+[A-Za-z]{2,63}(?::[0-9]{1,5})?(?:[/\?#]|$)~D', $url)) {
            $url = 'https://'.$url;
        }

        return $this->safeUrl($url);
    }

    public function caption($text, array $entities = [])
    {
        $text = (string) $text;
        // Equal-length ASCII masking keeps Telegram's entity offsets intact while
        // ensuring a mistakenly stored Bot API token never reaches rendered text.
        $text = preg_replace_callback('/(?:bot)?\d{5,}:[A-Za-z0-9_-]{15,}/', function ($match) {
            return str_repeat('*', strlen($match[0]));
        }, $text);
        $map = [0 => 0];
        $units = 0;
        if (preg_match_all('/./us', $text, $characters, PREG_OFFSET_CAPTURE) === false) {
            return $this->escape($text);
        }
        foreach ($characters[0] as $character) {
            $units += strlen($character[0]) === 4 ? 2 : 1;
            $map[$units] = $character[1] + strlen($character[0]);
        }
        $ranges = [];
        $links = [];
        foreach ($entities as $entity) {
            if (! is_array($entity)) {
                continue;
            }
            $offset = (int) ($entity['offset'] ?? -1);
            $length = (int) ($entity['length'] ?? 0);
            if ($length <= 0 || ! isset($map[$offset], $map[$offset + $length])) {
                continue;
            }
            $start = $map[$offset];
            $end = $map[$offset + $length];
            $type = $entity['type'] ?? '';
            $tags = ['bold' => ['<strong>', '</strong>'], 'italic' => ['<em>', '</em>'], 'underline' => ['<u>', '</u>'], 'strikethrough' => ['<s>', '</s>'], 'code' => ['<code>', '</code>'], 'pre' => ['<pre>', '</pre>'], 'blockquote' => ['<blockquote>', '</blockquote>'], 'expandable_blockquote' => ['<blockquote>', '</blockquote>'], 'spoiler' => ['<span class="telegram-spoiler">', '</span>']];
            $is_link = in_array($type, ['url', 'text_link'], true);
            if ($is_link) {
                $href = $this->linkUrl($type === 'text_link' ? ($entity['url'] ?? '') : substr($text, $start, $end - $start));
                if ($href === '') {
                    continue;
                }
                $overlap = false;
                foreach ($links as $link) {
                    if ($start < $link[1] && $end > $link[0]) {
                        $overlap = true;
                        break;
                    }
                }
                if ($overlap) {
                    continue;
                }
                $open = '<a href="'.e($href).'" target="_blank" rel="noopener noreferrer">';
                $close = '</a>';
                $links[] = [$start, $end];
            } elseif (isset($tags[$type])) {
                [$open, $close] = $tags[$type];
            } else {
                continue;
            }
            $ranges[] = ['start' => $start, 'end' => $end, 'open' => $open, 'close' => $close, 'link' => $is_link];
        }
        if (preg_match_all('#(?:https?://|www\.)[^\s<>"\x27]+#iu', $text, $urls, PREG_OFFSET_CAPTURE)) {
            foreach ($urls[0] as $match) {
                $url = rtrim($match[0], '.,!?;:');
                while (substr($url, -1) === ')' && substr_count($url, ')') > substr_count($url, '(')) {
                    $url = substr($url, 0, -1);
                }
                $start = $match[1];
                $end = $start + strlen($url);
                $overlap = false;
                foreach ($links as $link) {
                    if ($start < $link[1] && $end > $link[0]) {
                        $overlap = true;
                        break;
                    }
                }
                $href = $this->linkUrl($url);
                if ($overlap || $href === '') {
                    continue;
                }
                $ranges[] = ['start' => $start, 'end' => $end, 'open' => '<a href="'.e($href).'" target="_blank" rel="noopener noreferrer">', 'close' => '</a>', 'link' => true];
                $links[] = [$start, $end];
            }
        }
        // A malformed formatting span may cross a URL boundary. Preserve the whole
        // clickable link and ignore that formatting span rather than dropping it.
        $ranges = array_values(array_filter($ranges, function ($range) use ($links) {
            if ($range['link']) {
                return true;
            }
            foreach ($links as $link) {
                $crosses_start = $range['start'] < $link[0] && $range['end'] > $link[0] && $range['end'] < $link[1];
                $crosses_end = $range['start'] > $link[0] && $range['start'] < $link[1] && $range['end'] > $link[1];
                if ($crosses_start || $crosses_end) {
                    return false;
                }
            }

            return true;
        }));
        usort($ranges, function ($a, $b) {
            return ($a['start'] <=> $b['start']) ?: ($b['end'] <=> $a['end']) ?: ((int) $b['link'] <=> (int) $a['link']);
        });
        $valid = [];
        $stack = [];
        foreach ($ranges as $range) {
            while ($stack && $range['start'] >= $stack[count($stack) - 1]['end']) {
                array_pop($stack);
            }
            if ($stack && $range['end'] > $stack[count($stack) - 1]['end']) {
                continue;
            }
            $valid[] = $range;
            $stack[] = $range;
        }
        $opens = [];
        $closes = [];
        $boundaries = [0, strlen($text)];
        foreach ($valid as $range) {
            $opens[$range['start']][] = $range['open'];
            $closes[$range['end']][] = $range['close'];
            $boundaries[] = $range['start'];
            $boundaries[] = $range['end'];
        }
        $boundaries = array_values(array_unique($boundaries));
        sort($boundaries);
        $html = '';
        $previous = 0;
        foreach ($boundaries as $point) {
            $html .= $this->escape(substr($text, $previous, $point - $previous));
            if (isset($closes[$point])) {
                $html .= implode('', array_reverse($closes[$point]));
            }
            if (isset($opens[$point])) {
                $html .= implode('', $opens[$point]);
            }
            $previous = $point;
        }

        return $html;
    }

    public function present(object|array $post): array
    {
        $post = (array) $post;
        $metadata = $this->metadata($post);
        $username = ltrim((string) ($post['telegram_username'] ?? ''), '@');
        $messageId = (int) ($post['telegram_message_id'] ?? 0);
        $source = preg_match('/^[A-Za-z0-9_]{4,64}$/D', $username) && $messageId > 0 ? 'https://t.me/'.$username.'/'.$messageId : '';
        if ($source === '' && is_string($metadata['source_url'] ?? null) && preg_match('#^https://t\.me/[A-Za-z0-9_]{4,64}/[1-9][0-9]*$#D', $metadata['source_url'])) {
            $source = $metadata['source_url'];
        }
        $url = $this->safeUrl($post['media_url'] ?? '', true);
        $kind = (string) ($metadata['kind'] ?? $post['media_type'] ?? '');
        if ($kind === 'voice') {
            $kind = 'audio';
        }
        $name = app(TelegramMediaService::class)->safeName($metadata['name'] ?? '', $kind === 'document' ? 'Attachment' : ucfirst($kind ?: 'Media'));
        $id = (int) ($post['post_id'] ?? $post['id'] ?? 0);
        if (($metadata['storage'] ?? '') === 'private' && ($metadata['status'] ?? '') === 'cached'
            && in_array($kind, ['image', 'video', 'audio'], true) && $id > 0) {
            $url = app_url('telegram_file?id='.$id.'&inline=1');
        }
        $download = ! empty($metadata['storage_key']) || $kind === 'document' ? ($id > 0 ? app_url('telegram_file?id='.$id) : '') : $url;
        $text = (string) ($post['text'] ?? '');
        $legacyRemote = ! $metadata && str_contains($text, '[Attachment is available in the original Telegram post.]');
        $remote = ! empty($metadata['embed']) || ($metadata['status'] ?? '') === 'remote_only' || ($url === '' && $kind !== '') || $legacyRemote;
        $caption = trim($text) !== '' && ! $legacyRemote ? $this->caption($text, is_array($metadata['entities'] ?? null) ? $metadata['entities'] : []) : '';
        $preview = $this->safeUrl($post['preview_image_url'] ?? '', true);
        $previewLink = '';
        if ($preview !== '' && preg_match_all('#https?://[^\s<>"\x27]+#iu', $text, $matches)) {
            foreach ($matches[0] as $match) {
                $previewLink = $this->safeUrl(rtrim($match, '.,!?;:)'));
                if ($previewLink !== '') {
                    break;
                }
            }
        }

        return compact('metadata', 'source', 'url', 'kind', 'name', 'download', 'remote', 'caption', 'preview', 'previewLink');
    }

    public function historyBounds(int $channelId): array
    {
        $post = DB::table('telegram_posts')->where('channel_id', $channelId)->where('telegram_message_id', '>', 0)->orderBy('telegram_message_id')->first();
        $oldest = (int) ($post->telegram_message_id ?? 0);
        $metadata = $post ? $this->metadata($post) : [];

        $exhaustedBefore = (int) DB::table('telegram_channels')->where('id', $channelId)->value('history_exhausted_before');

        return ['oldest' => $oldest, 'has_more' => $exhaustedBefore > 0 && $oldest <= $exhaustedBefore ? false : (($metadata['source'] ?? '') === 'public_history' && is_bool($metadata['history_has_more'] ?? null) ? $metadata['history_has_more'] : $oldest > 1)];
    }

    public function history(object $channel, int $before = 0): array
    {
        $username = $channel->telegram_username;
        if (! is_string($username) || ! preg_match('/^[A-Za-z][A-Za-z0-9_]{4,31}$/D', $username)) {
            return ['available' => false, 'error' => 'A connected public channel was not found.'] + $this->historyBounds($channel->id);
        }
        try {
            return Cache::remember('telegram-history:'.$channel->id.':'.$before, 300, function () use ($channel, $username, $before) {
                $response = Http::connectTimeout(2)->timeout(5)->withoutRedirecting()->withOptions(['stream' => true, 'read_timeout' => 5])->get('https://t.me/s/'.rawurlencode($username), $before > 0 ? ['before' => $before] : []);
                if (! $response->successful()) {
                    throw new RuntimeException('Public history unavailable.');
                }
                $stream = $response->toPsrResponse()->getBody();
                try {
                    $html = '';
                    while (! $stream->eof()) {
                        $chunk = $stream->read(65536);
                        $html .= $chunk;
                        if (strlen($html) > self::HISTORY_LIMIT || $chunk === '' && ! $stream->eof()) {
                            throw new RuntimeException('Public history transfer incomplete.');
                        }
                    }
                } finally {
                    $stream->close();
                }
                $page = $this->parseHistory($html, $username, $before);
                $added = DB::transaction(function () use ($page, $channel, $before) {
                    app(TelegramChangeService::class)->lock();
                    $added = 0;
                    foreach ($page['posts'] as $post) {
                        $inserted = DB::table('telegram_posts')->insertOrIgnore(['telegram_message_id' => $post['id'], 'channel_id' => $channel->id, 'text' => '', 'posted_at' => $post['posted_at'], 'metadata_json' => json_encode($post['metadata'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)]);
                        $added += $inserted;
                        if ($inserted) {
                            $postId = DB::table('telegram_posts')->where('channel_id', $channel->id)->where('telegram_message_id', $post['id'])->value('id');
                            app(TelegramChangeService::class)->record((int) $postId);
                        }
                    }
                    if (! $page['has_more']) {
                        $boundary = $page['oldest'] ?: $before;
                        if ($boundary > 0) {
                            DB::table('telegram_channels')->where('id', $channel->id)->update(['history_exhausted_before' => $boundary]);
                        }
                    }
                    if ($before === 0) {
                        DB::table('telegram_channels')->where('id', $channel->id)->update(['history_checked_at' => now()]);
                    }

                    return $added;
                });

                return ['added' => $added, 'available' => true, 'oldest' => $page['oldest'], 'has_more' => $page['has_more'], 'error' => null];
            });
        } catch (Throwable $failure) {
            return ['available' => false, 'added' => 0, 'error' => 'Public history is temporarily unavailable. Existing posts are still displayed.'] + $this->historyBounds($channel->id);
        }
    }

    public function parseHistory(string $html, string $username, int $before = 0): array
    {
        if (strlen($html) > self::HISTORY_LIMIT || ! preg_match('/^[A-Za-z][A-Za-z0-9_]{4,31}$/D', $username)) {
            throw new RuntimeException('Invalid public history.');
        }
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $loaded) {
            throw new RuntimeException('Unreadable public history.');
        }
        $xpath = new DOMXPath($document);
        $posts = [];
        $nodes = $xpath->query('//*[@data-post]');
        foreach ($nodes as $node) {
            if (! preg_match('#^'.preg_quote($username, '#').'/([1-9][0-9]{0,9})$#iD', $node->getAttribute('data-post'), $match)) {
                continue;
            }
            $id = (int) $match[1];
            if ($id > 2147483647 || ($before > 0 && $id >= $before) || isset($posts[$id])) {
                continue;
            }
            $time = $xpath->query('.//time[@datetime]', $node)->item(0);
            $iso = $time?->getAttribute('datetime') ?? '';
            if (! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]+)?(?:Z|[+-][0-9]{2}:[0-9]{2})$/D', $iso)) {
                continue;
            }
            try {
                $date = new \DateTimeImmutable($iso);
            } catch (Throwable $failure) {
                continue;
            }
            $dateErrors = \DateTimeImmutable::getLastErrors();
            if (is_array($dateErrors) && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0) || $date->getTimestamp() < 1 || $date->getTimestamp() > 2147483647) {
                continue;
            }
            $metadata = ['source' => 'public_history', 'embed' => true, 'source_url' => 'https://t.me/'.$username.'/'.$id, 'status' => 'remote_only'];
            foreach (['image' => 'tgme_widget_message_photo_wrap', 'video' => 'tgme_widget_message_video_player', 'audio' => 'tgme_widget_message_voice_player', 'document' => 'tgme_widget_message_document_wrap'] as $kind => $class) {
                if ($xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")]', $node)->length) {
                    $metadata['kind'] = $kind;
                    break;
                }
            }
            $posts[$id] = ['id' => $id, 'posted_at' => $this->databaseTime($date->getTimestamp()), 'metadata' => $metadata];
            if (count($posts) >= 50) {
                break;
            }
        }
        if (! $posts && (! $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " tgme_channel_history ")]')->length || $nodes->length > 0)) {
            throw new RuntimeException('Public posts are not accessible.');
        }
        ksort($posts, SORT_NUMERIC);
        $oldest = $posts ? (int) array_key_first($posts) : 0;
        $hasMore = false;
        if ($oldest > 1) {
            foreach ($xpath->query('//*[@data-before]') as $link) {
                $cursor = $link->getAttribute('data-before');
                if (ctype_digit($cursor) && (int) $cursor > 0 && (int) $cursor <= $oldest) {
                    $hasMore = true;
                    break;
                }
            }
            if (! $hasMore) {
                foreach ($xpath->query('//a[@href]') as $link) {
                    $parts = parse_url(html_entity_decode($link->getAttribute('href'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if (! is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['host']) && strtolower($parts['host']) !== 't.me' || strcasecmp($parts['path'] ?? '', '/s/'.$username) !== 0) {
                        continue;
                    }
                    parse_str($parts['query'] ?? '', $query);
                    $cursor = $query['before'] ?? null;
                    if (is_string($cursor) && ctype_digit($cursor) && (int) $cursor > 0 && (int) $cursor <= $oldest) {
                        $hasMore = true;
                        break;
                    }
                }
            }
        }
        if ($oldest > 0) {
            $posts[$oldest]['metadata']['history_has_more'] = $hasMore;
        }

        return ['posts' => array_values($posts), 'oldest' => $oldest, 'has_more' => $hasMore];
    }
}
