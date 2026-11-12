<?php

namespace App\Services;

use App\Support\RankScore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class QaDraftService
{
    public function __construct(private ContentAccess $access, private ManagedMediaService $files, private MediaService $html) {}

    public function owned(string $id, int $owner, bool $lock = false): object
    {
        $query = DB::table('qa_drafts')->where('id', $id)->where('user_id', $owner);
        if ($lock) {
            $query->lockForUpdate();
        }$draft = $query->first();
        abort_unless($draft, 404, 'Draft unavailable.');

        return $draft;
    }

    public function payload(object $draft): array
    {
        $payload = json_decode($draft->payload, true, 512, JSON_THROW_ON_ERROR);
        $payload['audience'] = 'public';

        return $payload;
    }

    public function validateText(string $body, string $field = 'content'): string
    {
        $clean = $this->html->sanitizeHtml($body);
        if (strlen($clean) > 65535 || ! $this->html->hasContent($clean)) {
            throw ValidationException::withMessages([$field => 'Enter answer content within the 15,000 character limit.']);
        }

return $clean;
    }

    public function execute(Request $request, string $action): array
    {
        abort_unless(in_array($action, ['save', 'preview', 'publish', 'discard'], true), 400);
        $data = $request->validate(['draft_id' => ['nullable', 'uuid'], 'operation_key' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:0'], 'kind' => ['required', 'in:question,answer'], 'question_id' => ['nullable', 'integer', 'min:1'], 'title' => ['nullable', 'string', 'max:180'], 'content' => ['nullable', 'string', 'max:15000'], 'audience' => ['nullable', 'in:public,members'], 'topic_ids' => ['nullable', 'array', 'max:3'], 'topic_ids.*' => ['integer', 'exists:topics,id'], 'attachments_present' => ['nullable', 'boolean'], 'topics_present' => ['nullable', 'boolean'], 'attachment_ids' => ['nullable', 'array', 'max:8'], 'attachment_ids.*' => ['uuid'], 'featured_id' => ['nullable', 'uuid'], 'featured_index' => ['nullable', 'integer', 'min:0', 'max:7'], 'featured_image' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/gif,image/webp', 'max:10240'], 'media' => ['nullable', 'array', 'max:8'], 'media.*' => ['file', 'max:51200']]);
        $owner = (int) $request->user()->id;
        $upload = $request->file('media', []);
        $featured = $request->file('featured_image');
        if ($featured) {
            array_unshift($upload, $featured);
        }
        $fingerprint = $data;
        unset($fingerprint['media'],$fingerprint['featured_image']);
        $fingerprint['files'] = array_map(fn ($file) => [$file->getClientOriginalName(), hash_file('sha256', $file->getRealPath())], $upload);
        $hash = hash('sha256', json_encode([$action, $fingerprint], JSON_THROW_ON_ERROR));
        $paths = [];
        try {
            return DB::transaction(function () use ($data, $action, $owner, $upload, $featured, $hash, &$paths) {
                DB::table('qa_draft_operations')->insertOrIgnore(['user_id' => $owner, 'draft_id' => $data['draft_id'] ?? null, 'operation_key' => $data['operation_key'], 'action' => $action, 'payload_hash' => $hash, 'created_at' => now()]);
                $operation = DB::table('qa_draft_operations')->where('user_id', $owner)->where('operation_key', $data['operation_key'])->lockForUpdate()->first();
                abort_unless($operation, 409, 'Operation unavailable.');
                abort_unless($operation->action === $action && hash_equals($operation->payload_hash, $hash), 409, 'This operation key was used for different input. Reload the draft before retrying.');
                if ($operation->result_json) {
                    return json_decode($operation->result_json, true, 512, JSON_THROW_ON_ERROR) + ['replayed' => true];
                }
                if (! empty($data['draft_id'])) {
                    $draft = $this->owned($data['draft_id'], $owner, true);
                    abort_unless($draft->kind === $data['kind'], 422, 'Draft type cannot change.');
                } else {
                    abort_unless($action !== 'discard', 422);
                    $id = (string) Str::uuid();
                    DB::table('qa_drafts')->insert(['id' => $id, 'user_id' => $owner, 'kind' => $data['kind'], 'question_id' => $data['kind'] === 'answer' ? ($data['question_id'] ?? null) : null, 'payload' => '{}', 'version' => 0, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
                    $draft = $this->owned($id, $owner, true);
                }
                if ($draft->status === 'published') {
                    $result = ['draft_id' => $draft->id, 'version' => $draft->version, 'status' => 'published', 'type' => $draft->published_type, 'id' => $draft->published_id, 'replayed' => true];

                    return $this->result($operation, $draft, $result);
                }
                abort_unless(in_array($draft->status, ['draft', 'changes_requested', 'rejected'], true), 409, 'This draft is awaiting review or is no longer editable.');
                abort_unless((int) $draft->version === (int) $data['version'], 409, 'A newer draft version exists. Your submitted input was not overwritten. Open the saved draft to compare and recover it.');
                if ($action === 'discard') {
                    $this->files->discardUnclaimed($draft);
                    DB::table('qa_drafts')->where('id', $draft->id)->update(['status' => 'discarded', 'version' => $draft->version + 1, 'updated_at' => now()]);

                    return $this->result($operation, $draft, ['draft_id' => $draft->id, 'version' => $draft->version + 1, 'status' => 'discarded']);
                }
                $question = null;
                if ($draft->kind === 'answer') {
                    $question = DB::table('questions')->where('id', $draft->question_id)->lockForUpdate()->first();
                    abort_unless($question && $this->access->canQuestion($question, $owner), 404, 'Question unavailable.');
                    abort_if((int) $question->user_id === $owner, 403, 'You cannot answer your own question.');
                    if (isset($data['question_id'])) {
                        abort_unless((int) $data['question_id'] === (int) $draft->question_id, 422, 'An answer draft cannot change its question.');
                    }if (($data['audience'] ?? null) === 'public' && $question->audience !== 'public') {
                        throw ValidationException::withMessages(['audience' => 'An answer cannot have a wider audience than its question.']);
                    }
                }
                $previous = $this->payload($draft);
                $confirmed = true;
                $audience = 'public';
                $selected = array_values(array_unique((array_key_exists('attachments_present', $data) ? ($data['attachment_ids'] ?? []) : ($data['attachment_ids'] ?? $previous['attachment_ids'] ?? []))));
                foreach ($selected as $id) {
                    abort_unless(DB::table('qa_attachments')->where('id', $id)->where('draft_id', $draft->id)->where('user_id', $owner)->whereNull('content_type')->exists(), 403, 'This attachment is not owned by your draft.');
                }
                $new = $this->files->uploadMany($upload, $owner, $draft->kind, $draft->id, null, null, $paths);
                $oldFeatured = $previous['attachment_ids'][$previous['featured_index'] ?? -1] ?? null;
                $featuredIndex = $oldFeatured !== null ? array_search($oldFeatured, $selected, true) : null;
                if ($featuredIndex === false) {
                    $featuredIndex = null;
                }if (array_key_exists('featured_index', $data)) {
                    $featuredIndex = $data['featured_index'];
                }if (array_key_exists('featured_id', $data)) {
                    $featuredIndex = $data['featured_id'] ? array_search($data['featured_id'], $selected, true) : null;
                    if ($featuredIndex === false) {
                        $featuredIndex = null;
                    }
                }if ($featured) {
                    $featuredIndex = count($selected);
                }foreach ($new as $item) {
                    $selected[] = $item['id'];
                }
                if (count($selected) > 8) {
                    throw ValidationException::withMessages(['media' => 'A draft may have at most eight attachments.']);
                }
                $payload = ['title' => array_key_exists('title', $data) ? (string) $data['title'] : ($previous['title'] ?? ''), 'content' => array_key_exists('content', $data) ? (string) $data['content'] : ($previous['content'] ?? ''), 'audience' => $audience, 'audience_confirmed' => $confirmed, 'topic_ids' => array_values(array_unique((array_key_exists('topics_present', $data) ? ($data['topic_ids'] ?? []) : ($data['topic_ids'] ?? $previous['topic_ids'] ?? [])))), 'attachment_ids' => $selected, 'featured_index' => $featuredIndex];
                $version = (int) $draft->version + 1;
                $result = ['draft_id' => $draft->id, 'version' => $version, 'status' => 'draft'];
                DB::table('qa_drafts')->where('id', $draft->id)->update(['payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'version' => $version, 'updated_at' => now()]);
                if ($action === 'publish') {
                    if ($draft->kind === 'question') {
                        Validator::make($payload, ['title' => ['required', 'string', 'max:180'], 'audience' => ['required', 'in:public,members']])->validate();
                    } else {
                        Validator::make($payload, ['content' => ['required', 'string', 'max:15000']])->validate();
                        $body = $this->validateText($payload['content']);
                        $this->files->validateReferences($body, $owner, $audience, $draft->id, $selected);
                    }
                    $existing = DB::table('moderation_submissions')->where('draft_id', $draft->id)->whereIn('status', ['pending_review', 'changes_requested'])->first();
                    if ($existing) {
                        DB::table('moderation_submissions')->where('id', $existing->id)->update(['payload_json' => json_encode($payload, JSON_THROW_ON_ERROR), 'status' => 'pending_review', 'review_reason' => null, 'submitted_at' => now(), 'updated_at' => now()]);
                    } else {
                        DB::table('moderation_submissions')->insert(['user_id' => $owner, 'kind' => $draft->kind, 'question_id' => $draft->kind === 'answer' ? $draft->question_id : null, 'draft_id' => $draft->id, 'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR), 'status' => 'pending_review', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                    }
                    DB::table('qa_drafts')->where('id', $draft->id)->update(['payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'version' => $version, 'status' => 'pending_review', 'updated_at' => now()]);
                    $result['status'] = 'pending_review';
                }

                return $this->result($operation, $draft, $result);
            });
        } catch (Throwable $error) {
            $this->files->rollback($paths);
            throw $error;
        }
    }

    private function result(object $operation, object $draft, array $result): array
    {
        DB::table('qa_draft_operations')->where('id', $operation->id)->update(['draft_id' => $draft->id, 'result_json' => json_encode($result, JSON_THROW_ON_ERROR)]);

        return $result;
    }

    public function topics(int $questionId,array $ids): void
    {
        $ids = array_values(array_unique($ids));
        if (! $ids) {
            $general = DB::table('topics')->where('slug','general')->value('id');
            if ($general) {
                $ids = [(int) $general];
            }
        }
        foreach ($ids as $id) {
            DB::table('question_topics')->insertOrIgnore(['question_id' => $questionId, 'topic_id' => $id]);
        }
    }

    public function approvePendingDraft(int $submissionId, int $adminId): array
    {
        return DB::transaction(function () use ($submissionId, $adminId) {
            $submission = DB::table('moderation_submissions')->where('id', $submissionId)->lockForUpdate()->first();
            abort_unless($submission && $submission->status === 'pending_review' && $submission->draft_id, 404, 'Pending draft unavailable.');
            $draft = DB::table('qa_drafts')->where('id', $submission->draft_id)->lockForUpdate()->first();
            abort_unless($draft && $draft->status === 'pending_review', 409, 'Draft state has changed.');
            $payload = json_decode($submission->payload_json, true, 512, JSON_THROW_ON_ERROR);
            $owner = (int) $draft->user_id;
            $audience = 'public';
            $selected = array_values(array_unique($payload['attachment_ids'] ?? []));
            if ($draft->kind === 'question') {
                $title = trim((string) ($payload['title'] ?? ''));
                abort_if($title === '' || mb_strlen($title) > 180, 422, 'Question title is invalid.');
                $body = trim((string) ($payload['content'] ?? ''));
                $id = DB::table('questions')->insertGetId(['user_id' => $owner, 'title' => $title, 'body' => $body !== '' ? $body : $title, 'media_json' => null, 'edited_once' => 0, 'created_at' => now(), 'published_at' => now(), 'audience' => $audience, 'hidden_at' => null, 'featured_index' => null]);
                $this->topics($id, $payload['topic_ids'] ?? []);
            } else {
                $parent = DB::table('questions')->where('id', $draft->question_id)->whereNotNull('published_at')->whereNull('hidden_at')->first();
                abort_unless($parent, 409, 'The answer question is no longer available.');
                $body = $this->validateText((string) ($payload['content'] ?? ''));
                $this->files->validateReferences($body, $owner, $audience, $draft->id, $selected);
                $id = DB::table('answers')->insertGetId(['question_id' => $parent->id, 'user_id' => $owner, 'body' => $body, 'media_json' => null, 'edited_once' => 0, 'created_at' => now(), 'published_at' => now(), 'audience' => $audience, 'hidden_at' => null]);
                RankScore::recompute((int) $parent->id);
                DB::table('question_followers')->insertOrIgnore(['question_id' => $parent->id, 'user_id' => $owner, 'created_at' => now()]);
            }
            $items = $this->files->claim($selected, $draft, $draft->kind, $id);
            $updates = ['media_json' => $this->html->encode($items)];
            if ($draft->kind === 'question') {
                $index = $payload['featured_index'] ?? null;
                $updates['featured_index'] = -1;
                if ($index !== null) {
                    abort_unless(isset($items[$index]) && $items[$index]['type'] === 'image', 422, 'Featured image is invalid.');
                    $updates['featured_index'] = $index;
                }
            }
            DB::table($draft->kind === 'question' ? 'questions' : 'answers')->where('id', $id)->update($updates);
            DB::table('qa_drafts')->where('id', $draft->id)->update(['status' => 'published', 'published_type' => $draft->kind, 'published_id' => $id, 'updated_at' => now()]);
            DB::table('moderation_submissions')->where('id', $submissionId)->update(['status' => 'approved', 'reviewed_by' => $adminId, 'reviewed_at' => now(), 'updated_at' => now()]);
            if ($draft->kind === 'answer' && $parent->user_id) {
                app(QuesviEmailNotifications::class)->recordNotification(['user_id' => $parent->user_id, 'title' => 'New answer on your question', 'body' => 'Someone answered your question: '.$parent->title, 'link' => app_url('answers/'.$id), 'target_type' => 'answer', 'target_id' => $id, 'is_read' => 0, 'created_at' => now()]);
            }
            app(AdminAudit::class)->record($adminId, 'content.approved', $draft->kind, $id, ['submission_id' => $submissionId], ['status' => 'published']);
            $this->files->discardUnclaimed($draft);

            // Notify Bing only after the publication transaction has committed.
            DB::afterCommit(function () use ($draft, $id) {
                $indexNow = app(BingIndexNow::class);
                if ($draft->kind === 'question') {
                    $indexNow->question($id);
                } else {
                    $parent = (int) ($draft->question_id ?? 0);
                    if ($parent > 0) {
                        $indexNow->question($parent);
                    }
                    $indexNow->answer($id);
                }
            });

            return ['type' => $draft->kind, 'id' => $id];
        });
    }

    public function submitForReview(Request $request, string $kind, array $data, ?int $questionId = null): int
    {
        abort_unless(in_array($kind, ['question', 'answer'], true), 422);
        $userId = (int) $request->user()->id;
        $id = (string) Str::uuid();
        $paths = [];
        try {
            return DB::transaction(function () use ($request, $kind, $data, $questionId, $userId, $id, &$paths) {
                $audience = 'public';
                $payload = ['title' => trim((string) ($data['title'] ?? '')), 'content' => (string) ($data['content'] ?? $data['body'] ?? $data['title'] ?? ''), 'audience' => $audience, 'audience_confirmed' => true, 'topic_ids' => array_values(array_unique($data['topic_ids'] ?? [])), 'attachment_ids' => [], 'featured_index' => $data['featured_index'] ?? null];
                DB::table('qa_drafts')->insert(['id' => $id, 'user_id' => $userId, 'kind' => $kind, 'question_id' => $questionId, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'version' => 1, 'status' => 'pending_review', 'created_at' => now(), 'updated_at' => now()]);
                $uploads = $request->file('media', []);
                if ($request->hasFile('featured_image')) {
                    array_unshift($uploads, $request->file('featured_image'));
                }
                $items = $this->files->uploadMany($uploads, $userId, $kind, $id, null, null, $paths);
                $payload['attachment_ids'] = array_column($items, 'id');
                if ($request->hasFile('featured_image')) {
                    $payload['featured_index'] = 0;
                }
                DB::table('qa_drafts')->where('id', $id)->update(['payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
                $submission = DB::table('moderation_submissions')->insertGetId(['user_id' => $userId, 'kind' => $kind, 'question_id' => $questionId, 'draft_id' => $id, 'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR), 'status' => 'pending_review', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

                return $submission;
            });
        } catch (Throwable $error) {
            $this->files->rollback($paths);
            throw $error;
        }
    }
}
