<?php

namespace App\Http\Controllers;

use App\Services\ContentAccess;
use App\Services\ManagedMediaService;
use App\Services\ModerationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\HeaderUtils;

class AttachmentController extends Controller
{
    public function show(Request $request, string $attachment, ContentAccess $access, ManagedMediaService $files, ModerationService $moderation)
    {
        $row = DB::table('qa_attachments')->where('id', $attachment)->first();
        abort_unless($row, 404);
        $viewer = $access->viewer($request);
        $allowed = false;
        if ($row->draft_id) {
            $draft = DB::table('qa_drafts')->where('id', $row->draft_id)->where('status', 'draft')->first();
            $allowed = $viewer && $draft && (int) $draft->user_id === (int) $viewer->id;
            if ($allowed && $draft->kind === 'answer') {
                $q = DB::table('questions')->find($draft->question_id);
                $allowed = $q && $access->canQuestion($q, (int) $viewer->id);
            }
        } elseif (in_array($row->content_type, ['question', 'answer'], true)) {
            $content = DB::table($row->content_type === 'question' ? 'questions' : 'answers')->find($row->content_id);
            if ($content) {
                $allowed = $row->content_type === 'question' ? $access->canQuestion($content, $viewer?->id) : $access->canAnswer($content, $viewer?->id);
                $referenced = str_contains((string) $content->media_json, $row->id) || str_contains((string) ($content->body ?? ''), $row->id);
                $allowed = $allowed && $referenced;
                if (! $allowed && $referenced && $viewer && $request->boolean('review') && $access->isModerator((int) $viewer->id)) {
                    $moderation->authorize((int) $viewer->id);
                    $moderation->target($row->content_type, (int) $row->content_id);
                    $allowed = true;
                }
            }
        }
        abort_unless($allowed, 404);
        abort_unless(preg_match('/^[a-f0-9-]+\.(jpg|png|gif|webp|mp4|webm|ogg)$/D', $row->storage_name), 404);
        $path = $files->root().DIRECTORY_SEPARATOR.$row->storage_name;
        $root = realpath($files->root());
        $actual = realpath($path);
        abort_unless($root && $actual && str_starts_with(strtolower(str_replace('\\', '/', $actual)), strtolower(str_replace('\\', '/', $root)).'/') && ! is_link($path) && is_file($actual), 404);
        $name = preg_replace('/[\x00-\x1f\x7f]/u', '', (string) $row->original_name) ?: 'Attachment';
        $fallback = preg_replace('/[^A-Za-z0-9_.-]/', '_', $name) ?: 'Attachment';

        return response()->file($actual, ['Content-Type' => $row->mime, 'Content-Disposition' => HeaderUtils::makeDisposition('inline', $name, $fallback), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
