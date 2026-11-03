<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ModerationService
{
    public function __construct(private ContentAccess $access) {}

    public function authorize(int $user): void
    {
        abort_unless($this->access->isModerator($user), 403, 'Global moderation permission is required.');
    }

    public function target(string $type, int $id, bool $lock = false): object
    {
        $table = match ($type) {
            'question' => 'questions','answer' => 'answers','comment' => 'answer_comments',default => abort(404)
        };
        $query = DB::table($table)->where('id', $id);
        if ($lock) {
            $query->lockForUpdate();
        }$row = $query->first();
        abort_unless($row, 404, 'Published content unavailable.');
        if ($type === 'question') {
            abort_unless($row->published_at, 404);
        } elseif ($type === 'answer') {
            abort_unless($row->published_at && DB::table('questions')->where('id', $row->question_id)->whereNotNull('published_at')->exists(), 404);
        } else {
            $answer = DB::table('answers')->where('id', $row->answer_id)->first();
            abort_unless($answer && $answer->published_at && DB::table('questions')->where('id', $answer->question_id)->whereNotNull('published_at')->exists(), 404);
        }

        return $row;
    }

    public function eligible(string $type, object $target, ?int $viewer): bool
    {
        return match ($type) {
            'question' => $this->access->canQuestion($target, $viewer),'answer' => $this->access->canAnswer($target, $viewer),'comment' => $this->access->canComment($target, $viewer),default => false
        };
    }

    public function audit(?int $actor, string $type, int|string $id, string $action, string $reason, array $metadata = []): void
    {
        DB::table('moderation_audits')->insert(['actor_user_id' => $actor, 'target_type' => $type, 'target_id' => (string) $id, 'action' => $action, 'reason' => $reason, 'metadata_json' => $metadata ? json_encode($metadata, JSON_THROW_ON_ERROR) : null, 'created_at' => now()]);
    }

    public function report(int $actor, string $type, int $id, string $reason, ?string $note): int
    {
        return DB::transaction(function () use ($actor, $type, $id, $reason, $note) {
            $target = $this->target($type, $id, true);
            abort_unless($this->eligible($type, $target, $actor), 404, 'Content unavailable.');
            $existing = DB::table('content_reports')->where(['reporter_id' => $actor, 'target_type' => $type, 'target_id' => $id, 'state' => 'open'])->first();
            if ($existing) {
                return (int) $existing->id;
            }$report = DB::table('content_reports')->insertGetId(['reporter_id' => $actor, 'target_type' => $type, 'target_id' => $id, 'reason' => $reason, 'note' => $note, 'state' => 'open', 'created_at' => now()]);
            $this->audit($actor, $type, $id, 'report', $reason, ['report_id' => $report]);

            return $report;
        });
    }

    public function state(int $actor, string $type, int $id, string $action, string $reason): void
    {
        $this->authorize($actor);
        abort_unless(in_array($action, ['hide', 'restore'], true), 422);
        DB::transaction(function () use ($actor, $type, $id, $action, $reason) {
            $row = $this->target($type, $id, true);
            $table = match ($type) {
                'question' => 'questions','answer' => 'answers','comment' => 'answer_comments'
            };
            DB::table($table)->where('id', $id)->update(['hidden_at' => $action === 'hide' ? now() : null]);
            $this->audit($actor, $type, $id, $action, $reason, ['previous_hidden_at' => $row->hidden_at]);
        });
    }

    public function resolve(int $actor, int $id, string $reason): void
    {
        $this->authorize($actor);
        DB::transaction(function () use ($actor, $id, $reason) {
            $report = DB::table('content_reports')->where('id', $id)->lockForUpdate()->first();
            abort_unless($report, 404);
            if ($report->state === 'resolved') {
                return;
            }DB::table('content_reports')->where('id',$id)->update(['state' => 'resolved', 'resolved_by' => $actor, 'resolved_at' => now()]);
            $this->audit($actor,'report',$id,'resolve',$reason,['target_type' => $report->target_type, 'target_id' => $report->target_id]);
        });
    }
}
