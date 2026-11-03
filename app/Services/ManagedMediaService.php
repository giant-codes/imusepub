<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** New Q&A bytes stay private; historical MediaService/URLs are intentionally untouched. */
class ManagedMediaService
{
    private const TYPES = ['image/jpeg' => ['image', 'jpg'], 'image/png' => ['image', 'png'], 'image/gif' => ['image', 'gif'], 'image/webp' => ['image', 'webp'], 'video/mp4' => ['video', 'mp4'], 'video/webm' => ['video', 'webm'], 'video/ogg' => ['video', 'ogg']];

    public function root(): string
    {
        return storage_path('app/private/qa-media');
    }

    public function uploadMany(array $files, int $owner, string $kind, ?string $draftId, ?string $targetType, ?int $targetId, array &$newPaths): array
    {
        Validator::make(['media' => $files], ['media' => ['array', 'max:8']])->validate();
        $items = [];
        foreach ($files as $file) {
            $allowed = $kind === 'answer' ? array_slice(self::TYPES, 0, 4, true) : self::TYPES;
            Validator::make(['media' => $file], ['media' => ['required', 'file', 'mimetypes:'.implode(',', array_keys($allowed)), 'max:51200']])->validate();
            $mime = (string) $file->getMimeType();
            [$type,$extension] = $allowed[$mime];
            if ($type === 'image' && ($file->getSize() > 10 * 1024 * 1024 || @getimagesize($file->getRealPath()) === false)) {
                throw ValidationException::withMessages(['media' => 'Select valid images up to 10 MB.']);
            }
            $id = (string) Str::uuid();
            $name = $id.'.'.$extension;
            $root = $this->root();
            if (! is_dir($root) && ! mkdir($root, 0700, true) && ! is_dir($root)) {
                throw new \RuntimeException('Media storage unavailable.');
            }
            $file->move($root, $name);
            $newPaths[] = $root.DIRECTORY_SEPARATOR.$name;
            $row = ['id' => $id, 'user_id' => $owner, 'draft_id' => $draftId, 'content_type' => $targetType, 'content_id' => $targetId, 'storage_name' => $name, 'mime' => $mime, 'original_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 250), 'bytes' => filesize($root.DIRECTORY_SEPARATOR.$name), 'media_type' => $type, 'created_at' => now()];
            DB::table('qa_attachments')->insert($row);
            $items[] = $this->item((object) $row);
        }

return $items;
    }

    public function item(object $attachment): array
    {
        return ['id' => $attachment->id, 'type' => $attachment->media_type, 'url' => app_url('attachments/'.$attachment->id), 'name' => $attachment->original_name];
    }

    public function draftItems(object $draft): array
    {
        $payload = json_decode($draft->payload, true) ?? [];
        $positions = array_flip($payload['attachment_ids'] ?? []);

        return DB::table('qa_attachments')->where('draft_id', $draft->id)->where('user_id', $draft->user_id)->orderBy('created_at')->orderBy('id')->get()->sortBy(fn ($a) => $positions[$a->id] ?? PHP_INT_MAX)->values()->map(fn ($a) => $this->item($a))->all();
    }

    public function claim(array $ids, object $draft, string $kind, int $target): array
    {
        if (count($ids) > 8) {
            throw ValidationException::withMessages(['attachment_ids' => 'Select at most eight attachments.']);
        }$items = [];
        foreach (array_values(array_unique($ids)) as $id) {
            $row = DB::table('qa_attachments')->where('id', $id)->where('draft_id', $draft->id)->where('user_id', $draft->user_id)->whereNull('content_type')->lockForUpdate()->first();
            abort_unless($row, 403, 'This attachment does not belong to your draft.');
            DB::table('qa_attachments')->where('id', $id)->update(['draft_id' => null, 'content_type' => $kind, 'content_id' => $target]);
            $items[] = $this->item($row);
        }

return $items;
    }

    public function rollback(array $paths): void
    {
        $root = realpath($this->root());
        if (! $root) {
            return;
        }$prefix = strtolower(str_replace('\\', '/', rtrim($root, '/\\'))).'/';
        foreach ($paths as $path) {
            $actual = realpath($path);
            if ($actual && str_starts_with(strtolower(str_replace('\\', '/', $actual)), $prefix) && is_file($actual) && ! is_link($actual)) {
                if (! unlink($actual)) {
                    logger()->warning('Managed upload rollback could not remove a file.');
                }
            }
        }
    }

    /** Only unclaimed files exclusive to this draft are eligible, never historical/static media. */
    public function discardUnclaimed(object $draft): void
    {
        $files = DB::table('qa_attachments')->where('draft_id', $draft->id)->where('user_id', $draft->user_id)->whereNull('content_type')->get();
        DB::table('qa_attachments')->whereIn('id', $files->pluck('id'))->delete();
        $paths = $files->map(fn ($a) => $this->root().DIRECTORY_SEPARATOR.$a->storage_name)->all();
        DB::afterCommit(function () use ($paths) {
            try {
                $this->rollback($paths);
            } catch (\Throwable) {/* Unclaimed bytes remain private and unaddressable; never undo committed publication. */
            }
        });
    }

    public function publishedGallery(?string $current, array $remove = []): array
    {
        $items = app(MediaService::class)->decode($current);
        if (! $remove) {
            return $items;
        }

        return array_values(array_filter($items, fn ($item) => ! in_array($item['url'], $remove, true)));
    }

    public function validateReferences(string $html, int $owner, string $audience, ?string $draftId = null, array $selected = []): void
    {
        if (! preg_match_all('/(?:src|href)="([^"]+)"/i', $html, $matches)) {
            return;
        }$access = app(ContentAccess::class);
        $host = parse_url(config('app.url'), PHP_URL_HOST);
        $currentHost = app()->runningInConsole() ? null : request()->getHost();
        $base = rtrim((string) parse_url(config('app.url'), PHP_URL_PATH), '/');
        foreach ($matches[1] as $url) {
            $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $parts = parse_url($url);
            if (isset($parts['host']) && ! in_array(strtolower($parts['host']), array_filter([strtolower((string) $host), strtolower((string) $currentHost)]), true)) {
                continue;
            }$path = rawurldecode($parts['path'] ?? '');
            if (! preg_match('~^'.preg_quote($base, '~').'/attachments/([a-f0-9-]{36})$~iD', $path, $match)) {
                continue;
            }$row = DB::table('qa_attachments')->find($match[1]);
            $allowed = false;
            if ($row && $row->draft_id) {
                $allowed = $draftId && $row->draft_id === $draftId && (int) $row->user_id === $owner && in_array($row->id, $selected, true);
            } elseif ($row && in_array($row->content_type, ['question', 'answer'], true)) {
                $target = DB::table($row->content_type === 'question' ? 'questions' : 'answers')->find($row->content_id);
                $viewer = $audience === 'public' ? null : $owner;
                $allowed = $target && ($row->content_type === 'question' ? $access->canQuestion($target,$viewer) : $access->canAnswer($target,$viewer));
            }
            if (! $allowed) {
                throw ValidationException::withMessages(['content' => 'An embedded managed attachment is unavailable for this audience or belongs to another draft.']);
            }
        }
    }
}
