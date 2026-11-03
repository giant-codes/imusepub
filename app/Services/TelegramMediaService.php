<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class TelegramMediaService
{
    public const LIMIT = 20971520;

    public function disk(string $storage)
    {
        $root = $storage === 'private'
            ? config('services.telegram.private_media_root', storage_path('app/private/telegram'))
            : config('services.telegram.public_media_root', public_path('assets/uploads/telegram'));

        return Storage::build(['driver' => 'local', 'root' => $root, 'throw' => true]);
    }

    public function safeName(mixed $value, string $fallback = 'telegram-file'): string
    {
        $value = is_string($value) ? basename(str_replace('\\', '/', $value)) : '';
        $value = trim(preg_replace('/[\x00-\x1f\x7f]/u', '', $value) ?? '', ". \t\n\r\0\x0B");

        return $value !== '' ? mb_substr($value, 0, 120) : $fallback;
    }

    public function validKey(mixed $key, int $channelId, int $messageId): bool
    {
        return is_string($key) && preg_match('/^tg_([1-9][0-9]*)_([1-9][0-9]*)_[0-9a-f]{20}_[0-9a-f]{24}\.[a-z0-9]{1,5}$/D', $key, $matches) && (int) $matches[1] === $channelId && (int) $matches[2] === $messageId;
    }

    public function cachedPath(array $metadata, int $channelId, int $messageId): ?string
    {
        $key = $metadata['storage_key'] ?? null;
        if (($metadata['status'] ?? '') !== 'cached' || ! $this->validKey($key, $channelId, $messageId) || ! in_array($metadata['storage'] ?? '', ['private', 'public'], true)) {
            return null;
        }
        $path = $this->disk($metadata['storage'])->path($key);

        return is_file($path) && ! is_link($path) && is_readable($path) ? $path : null;
    }

    public function specification(array $message): ?array
    {
        $file = null;
        $kind = '';
        $field = '';
        if (! empty($message['photo']) && is_array($message['photo'])) {
            $photos = array_values(array_filter($message['photo'], fn ($photo) => is_array($photo) && is_string($photo['file_id'] ?? null)));
            usort($photos, fn ($a, $b) => (min(100000, (int) ($b['width'] ?? 1)) * min(100000, (int) ($b['height'] ?? 1))) <=> (min(100000, (int) ($a['width'] ?? 1)) * min(100000, (int) ($a['height'] ?? 1))));
            foreach ($photos as $photo) {
                if ((int) ($photo['file_size'] ?? 0) <= self::LIMIT) {
                    $file = $photo;
                    break;
                }
            }
            $file ??= $photos[0] ?? null;
            $kind = 'image';
            $field = 'photo';
        } else {
            foreach (['video' => 'video', 'animation' => 'video', 'video_note' => 'video', 'audio' => 'audio', 'voice' => 'audio', 'document' => 'document', 'sticker' => 'image'] as $candidate => $candidateKind) {
                if (isset($message[$candidate]) && is_array($message[$candidate])) {
                    $file = $message[$candidate];
                    $kind = $candidateKind;
                    $field = $candidate;
                    break;
                }
            }
        }
        if ($file === null) {
            return null;
        }
        if (! is_string($file['file_id'] ?? null) || $file['file_id'] === '' || strlen($file['file_id']) > 1024 || ! is_string($file['file_unique_id'] ?? $file['file_id']) || strlen($file['file_unique_id'] ?? $file['file_id']) > 1024) {
            throw new \InvalidArgumentException('Invalid Telegram attachment.');
        }
        if ($field === 'sticker' && (! empty($file['is_animated']) || ! empty($file['is_video']))) {
            $kind = ! empty($file['is_video']) ? 'video' : 'document';
        }

        return ['file_id' => $file['file_id'], 'file_unique_id' => $file['file_unique_id'] ?? $file['file_id'], 'kind' => $kind, 'telegram_type' => $field, 'name' => $this->safeName($file['file_name'] ?? '', str_replace('_', '-', $field)), 'mime' => is_string($file['mime_type'] ?? null) ? mb_substr($file['mime_type'], 0, 120) : null, 'size' => isset($file['file_size']) ? max(0, (int) $file['file_size']) : null, 'duration' => isset($file['duration']) ? max(0, (int) $file['duration']) : null];
    }

    private function format(string $mime, string $kind): array
    {
        $public = ['image/jpeg' => ['jpg', 'image'], 'image/png' => ['png', 'image'], 'image/gif' => ['gif', 'image'], 'image/webp' => ['webp', 'image'], 'video/mp4' => ['mp4', 'video'], 'video/webm' => ['webm', 'video'], 'video/ogg' => ['ogv', 'video'], 'video/quicktime' => ['mov', 'video'], 'video/x-msvideo' => ['avi', 'video'], 'video/3gpp' => ['3gp', 'video'], 'audio/mpeg' => ['mp3', 'audio'], 'audio/mp3' => ['mp3', 'audio'], 'audio/ogg' => ['ogg', 'audio'], 'audio/opus' => ['opus', 'audio'], 'application/ogg' => ['ogg', 'audio'], 'audio/mp4' => ['m4a', 'audio'], 'audio/x-m4a' => ['m4a', 'audio'], 'audio/aac' => ['aac', 'audio'], 'audio/flac' => ['flac', 'audio'], 'audio/x-flac' => ['flac', 'audio'], 'audio/wav' => ['wav', 'audio'], 'audio/x-wav' => ['wav', 'audio'], 'audio/webm' => ['webm', 'audio']];
        if ($kind !== 'document' && isset($public[$mime])) {
            if ($kind === 'image' && $public[$mime][1] !== 'image') {
                throw new RuntimeException('Telegram image rejected.');
            }

            return ['ext' => $public[$mime][0], 'kind' => $public[$mime][1], 'storage' => 'public'];
        }
        if ($kind === 'image') {
            throw new RuntimeException('Telegram image rejected.');
        }
        $documents = ['application/pdf' => 'pdf', 'text/plain' => 'txt', 'application/zip' => 'zip', 'application/gzip' => 'gz', 'application/x-7z-compressed' => '7z', 'application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/vnd.ms-excel' => 'xls', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

        return ['ext' => $documents[$mime] ?? 'bin', 'kind' => 'document', 'storage' => 'private'];
    }

    public function store(array $spec, int $channelId, int $messageId, array $oldMetadata, array &$newFiles, bool $forcePrivate = false): array
    {
        $remote = ['status' => 'remote_only', 'kind' => $spec['kind'], 'size' => $spec['size']];
        if ($spec['size'] !== null && $spec['size'] > self::LIMIT) {
            return $remote;
        }
        $prefix = 'tg_'.$channelId.'_'.$messageId.'_'.substr(hash('sha256', $spec['file_unique_id']), 0, 20).'_';
        $oldPath = $this->cachedPath($oldMetadata, $channelId, $messageId);
        if ($oldPath && str_starts_with($oldMetadata['storage_key'], $prefix) && (! $forcePrivate || $oldMetadata['storage'] === 'private')) {
            return array_intersect_key($oldMetadata, array_flip(['status', 'kind', 'storage', 'storage_key', 'mime', 'size'])) + ['url' => $oldMetadata['storage'] === 'public' ? app_url('assets/uploads/telegram/'.$oldMetadata['storage_key']) : null];
        }
        $file = app(TelegramService::class)->api('getFile', ['file_id' => $spec['file_id']]);
        if (! $file || ! is_string($file['file_path'] ?? null)) {
            throw new RuntimeException('Telegram file metadata unavailable.');
        }
        if ((int) ($file['file_size'] ?? 0) > self::LIMIT) {
            return $remote;
        }
        $filePath = $file['file_path'];
        if (! preg_match('#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_.-]+)+$#D', $filePath) || preg_match('#(?:^|/)\.{1,2}(?:/|$)#', $filePath)) {
            throw new RuntimeException('Invalid Telegram file path.');
        }
        $token = (string) config('services.telegram.bot_token', '');
        $response = Http::connectTimeout(2)->timeout(5)->withoutRedirecting()->withOptions(['stream' => true, 'read_timeout' => 5])->get('https://api.telegram.org/file/bot'.$token.'/'.$filePath);
        if (! $response->successful()) {
            throw new RuntimeException('Telegram attachment unavailable.');
        }
        $body = $response->toPsrResponse()->getBody();
        $temporary = fopen('php://temp/maxmemory:2097152', 'w+b');
        if (! $temporary) {
            $body->close();
            throw new RuntimeException('Attachment staging unavailable.');
        }
        try {
            $size = 0;
            while (! $body->eof()) {
                $chunk = $body->read(65536);
                $size += strlen($chunk);
                if ($size > self::LIMIT) {
                    return $remote;
                }
                if ($chunk === '' && ! $body->eof()) {
                    throw new RuntimeException('Attachment transfer incomplete.');
                }
                if (fwrite($temporary, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Attachment staging failed.');
                }
            }
            if ($size < 1) {
                throw new RuntimeException('Empty Telegram attachment.');
            }
            rewind($temporary);
            $bytes = stream_get_contents($temporary);
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            $format = $this->format($mime, $spec['kind']);
            if ($forcePrivate) {
                $format['storage'] = 'private';
            }
            if ($format['kind'] === 'image' && ! @getimagesizefromstring($bytes)) {
                throw new RuntimeException('Invalid Telegram image.');
            }
            unset($bytes);
            rewind($temporary);
            $key = $prefix.bin2hex(random_bytes(12)).'.'.$format['ext'];
            $this->disk($format['storage'])->put($key, $temporary);
            $newFiles[] = ['storage' => $format['storage'], 'key' => $key];

            return ['status' => 'cached', 'kind' => $format['kind'], 'storage' => $format['storage'], 'storage_key' => $key, 'url' => $format['storage'] === 'private' ? null : app_url('assets/uploads/telegram/'.$key), 'mime' => $mime, 'size' => $size];
        } finally {
            fclose($temporary);
            $body->close();
        }
    }

    public function rollback(array $files): void
    {
        foreach ($files as $file) {
            $this->disk($file['storage'])->delete($file['key']);
        }
    }
}
