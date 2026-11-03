<?php

declare(strict_types=1);

namespace App\DiscussionImport;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Explicit batch recovery, never invoked automatically by import.
 * Call only after the backup, recovery and concurrency gates have been approved.
 * Parent row locks protect foreign-key writes; logical-reference writers also need
 * the separately rehearsed concurrency/no-writers gate before a working recovery.
 * Sources, media, authors and encrypted provenance are never deleted by this class.
 */
final class HistoricalDiscussionRecovery
{
    public function __construct(private readonly HistoricalDiscussionWriter $writer) {}

    /** Aggregate-only, read-only plan. No target IDs, payloads or schema names escape. */
    public function plan(string $batchId): array
    {
        try {
            $connection = $this->connection($batchId);
            $result = $this->emptyResult('recovery_plan');
            foreach ($connection->table('discussion_import_units')->where('batch_id', $batchId)->orderBy('id')->get() as $receipt) {
                $result['units_total']++;
                if ($receipt->status === 'recovered') {
                    $result['already_recovered_units']++;
                    continue;
                }
                $assessment = $this->assess($connection, $receipt);
                if ($assessment['reasons'] !== []) {
                    $this->hold($result, $assessment['reasons']);
                    continue;
                }
                $result['safe_units']++;
                foreach ($assessment['counts'] as $type => $count) {
                    $result[$type.'_eligible'] += $count;
                }
            }
            ksort($result['reason_code_counts']);

            return $result;
        } catch (ImportFormatException $failure) {
            throw $failure;
        } catch (Throwable) {
            throw new ImportFormatException('E_RECOVERY_PLAN_FAILED');
        }
    }

    /** One transaction per original batch-owned unit. Native dependencies hold it. */
    public function recover(string $batchId): array
    {
        try {
            $connection = $this->connection($batchId);
            $result = $this->emptyResult('recovery_complete');
            // Receipt ownership is the original creating batch, never the reusable file pivot.
            $receiptIds = $connection->table('discussion_import_units')->where('batch_id', $batchId)->orderBy('id')->pluck('id');
            foreach ($receiptIds as $receiptId) {
                $result['units_total']++;
                $outcome = $connection->transaction(function () use ($connection, $batchId, $receiptId): array {
                    $receipt = $connection->table('discussion_import_units')->where('id', $receiptId)
                        ->where('batch_id', $batchId)->lockForUpdate()->first();
                    if (! $receipt) {
                        return ['status' => 'held', 'reasons' => ['E_RECOVERY_OWNERSHIP']];
                    }
                    if ($receipt->status === 'recovered') {
                        return ['status' => 'already_recovered'];
                    }
                    $assessment = $this->assess($connection, $receipt, true);
                    if ($assessment['reasons'] !== []) {
                        return ['status' => 'held', 'reasons' => $assessment['reasons']];
                    }
                    $owned = $assessment['owned'];
                    // Remove the restrictive receipt link but retain the complete receipt audit.
                    $connection->table('discussion_import_units')->where('id', $receipt->id)->where('batch_id', $batchId)
                        ->update(['question_id' => null, 'status' => 'recovered']);
                    $connection->table('discussion_import_records')->whereIn('id', $owned['record_ids'])
                        ->update(['status' => 'recovered']);
                    if ($owned['baseline_ids'] !== []) {
                        $connection->table('historical_answer_like_baselines')->whereIn('id', $owned['baseline_ids'])->delete();
                    }
                    if ($owned['comment_ids'] !== []) {
                        $connection->table('answer_comments')->whereIn('id', $owned['comment_ids'])->delete();
                    }
                    if ($owned['answer_ids'] !== []) {
                        $connection->table('answers')->whereIn('id', $owned['answer_ids'])->delete();
                    }
                    $deletedQuestion = $connection->table('questions')->where('id', $owned['question_id'])->delete();
                    if ($deletedQuestion !== 1) {
                        throw new ImportFormatException('E_RECOVERY_TARGET_CHANGED');
                    }

                    return ['status' => 'recovered', 'counts' => $assessment['counts']];
                }, 3);
                if ($outcome['status'] === 'already_recovered') {
                    $result['already_recovered_units']++;
                } elseif ($outcome['status'] === 'held') {
                    $this->hold($result, $outcome['reasons']);
                } else {
                    $result['recovered_units']++;
                    foreach ($outcome['counts'] as $type => $count) {
                        $result[$type.'_recovered'] += $count;
                    }
                }
            }
            $connection->table('discussion_import_batches')->where('id', $batchId)
                ->update(['status' => $result['held_units'] === 0 ? 'recovered' : 'recovery_held']);
            ksort($result['reason_code_counts']);

            return $result;
        } catch (ImportFormatException $failure) {
            throw $failure;
        } catch (Throwable) {
            throw new ImportFormatException('E_RECOVERY_TRANSACTION_FAILED');
        }
    }

    private function connection(string $batchId): Connection
    {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $batchId) !== 1) {
            throw new ImportFormatException('E_RECOVERY_BATCH_IDENTITY');
        }
        $this->writer->assertLocalSchemaReady();
        $connection = DB::connection();
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || ! $connection->getSchemaBuilder()->hasColumn('discussion_import_units', 'batch_id')) {
            throw new ImportFormatException('E_RECOVERY_BATCH_IDENTITY');
        }
        $batchStatus = $connection->table('discussion_import_batches')->where('id', $batchId)->value('status');
        if (! in_array($batchStatus, ['completed', 'failed', 'recovery_held', 'recovered'], true)) {
            throw new ImportFormatException('E_RECOVERY_BATCH_ACTIVE_OR_UNKNOWN');
        }

        return $connection;
    }

    private function assess(Connection $connection, object $receipt, bool $lock = false): array
    {
        if ($receipt->status !== 'imported' || $receipt->question_id === null) {
            return ['reasons' => ['E_RECOVERY_STATUS_INVALID']];
        }
        try {
            $loaded = $this->loadOwnedUnit($connection, $receipt, $lock);
        } catch (ImportFormatException) {
            return ['reasons' => ['E_RECOVERY_PROVENANCE_INVALID']];
        }
        $owned = $loaded['owned'];
        if ($lock) {
            $connection->table('questions')->where('id', $owned['question_id'])->lockForUpdate()->get(['id']);
            if ($owned['answer_ids'] !== []) {
                $connection->table('answers')->whereIn('id', $owned['answer_ids'])->orderBy('id')->lockForUpdate()->get(['id']);
            }
            if ($owned['comment_ids'] !== []) {
                $connection->table('answer_comments')->whereIn('id', $owned['comment_ids'])->orderBy('id')->lockForUpdate()->get(['id']);
            }
            if ($owned['author_ids'] !== []) {
                $connection->table('imported_discussion_authors')->whereIn('id', $owned['author_ids'])->orderBy('id')->lockForUpdate()->get(['id']);
            }
        }
        $reasons = [];
        if (! $this->writer->targetStillMatches($loaded['unit'], [
            'source_record_key' => $receipt->source_unit_key, 'source_sha256' => $receipt->source_sha256,
        ], $receipt, $lock)) {
            $reasons[] = 'E_RECOVERY_TARGET_CHANGED';
        }
        foreach ($this->dependencyReasons($connection, $receipt, $owned, $lock) as $reason) {
            $reasons[] = $reason;
        }

        return ['reasons' => array_values(array_unique($reasons)), 'owned' => $owned,
            'counts' => ['questions' => 1, 'answers' => count($owned['answer_ids']),
                'replies' => count($owned['comment_ids']), 'baselines' => count($owned['baseline_ids'])]];
    }

    private function loadOwnedUnit(Connection $connection, object $receipt, bool $lock): array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', (string) $receipt->source_unit_key) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', (string) $receipt->source_sha256) !== 1) {
            throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
        }
        $questionKey = hash('sha256', $receipt->source_unit_key.'|question|0');
        $questionRecord = $connection->table('discussion_import_records')->where('source_record_key', $questionKey)
            ->where('record_type', 'question')->where('target_type', 'question')->where('target_id', $receipt->question_id)
            ->where('status', 'imported')->when($lock, static fn (Builder $query): Builder => $query->lockForUpdate())->first();
        if (! $questionRecord || $questionRecord->parent_record_key !== null || (int) $questionRecord->source_order !== 0) {
            throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
        }
        $unit = ['question' => $this->payload($questionRecord), 'answers' => []];
        $owned = ['question_id' => (int) $receipt->question_id, 'answer_ids' => [], 'comment_ids' => [],
            'record_ids' => [(int) $questionRecord->id], 'answer_record_ids' => [], 'baseline_ids' => [], 'author_ids' => []];
        if ($questionRecord->imported_author_id !== null) {
            $owned['author_ids'][] = (int) $questionRecord->imported_author_id;
        }
        $answerRecords = $connection->table('discussion_import_records')->where('parent_record_key', $questionKey)
            ->where('record_type', 'answer')->where('target_type', 'answer')->where('status', 'imported')->orderBy('source_order')->orderBy('id')
            ->when($lock, static fn (Builder $query): Builder => $query->lockForUpdate())->get();
        $order = 0;
        foreach ($answerRecords as $answerRecord) {
            $order++;
            $expectedKey = hash('sha256', $receipt->source_unit_key.'|answer|'.$order);
            if (! hash_equals($expectedKey, $answerRecord->source_record_key) || (int) $answerRecord->source_order !== $order
                || (int) $answerRecord->file_id !== (int) $questionRecord->file_id || $answerRecord->target_id === null) {
                throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
            }
            $answer = $this->payload($answerRecord);
            $expectedReplies = $answer['replies'] ?? [];
            $answer['replies'] = [];
            $owned['answer_ids'][] = (int) $answerRecord->target_id;
            $owned['answer_record_ids'][] = (int) $answerRecord->id;
            $owned['record_ids'][] = (int) $answerRecord->id;
            if ($answerRecord->imported_author_id !== null) {
                $owned['author_ids'][] = (int) $answerRecord->imported_author_id;
            }
            $replyRecords = $connection->table('discussion_import_records')->where('parent_record_key', $answerRecord->source_record_key)
                ->where('record_type', 'reply')->where('target_type', 'comment')->where('status', 'imported')->orderBy('source_order')->orderBy('id')
                ->when($lock, static fn (Builder $query): Builder => $query->lockForUpdate())->get();
            foreach ($replyRecords as $replyIndex => $replyRecord) {
                $sourceOrder = $order * 100000 + $replyIndex + 1;
                if ((int) $replyRecord->source_order !== $sourceOrder
                    || ! hash_equals(hash('sha256', $receipt->source_unit_key.'|reply|'.$sourceOrder), $replyRecord->source_record_key)
                    || (int) $replyRecord->file_id !== (int) $questionRecord->file_id || $replyRecord->target_id === null) {
                    throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
                }
                $payload = $this->payload($replyRecord);
                if (! isset($expectedReplies[$replyIndex]) || $payload !== $expectedReplies[$replyIndex]) {
                    throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
                }
                $answer['replies'][] = $payload;
                $owned['comment_ids'][] = (int) $replyRecord->target_id;
                $owned['record_ids'][] = (int) $replyRecord->id;
                if ($replyRecord->imported_author_id !== null) {
                    $owned['author_ids'][] = (int) $replyRecord->imported_author_id;
                }
            }
            if (count($expectedReplies) !== count($answer['replies'])) {
                throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
            }
            $unit['answers'][] = $answer;
        }
        if ($unit['answers'] === [] || count(array_unique($owned['answer_ids'])) !== count($owned['answer_ids'])
            || count(array_unique($owned['comment_ids'])) !== count($owned['comment_ids'])) {
            throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
        }
        foreach ($connection->table('historical_answer_like_baselines')->whereIn('answer_id', $owned['answer_ids'])
            ->when($lock, static fn (Builder $query): Builder => $query->lockForUpdate())->get() as $baseline) {
            if (! in_array((int) $baseline->answer_import_record_id, $owned['answer_record_ids'], true)) {
                throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
            }
            $owned['baseline_ids'][] = (int) $baseline->id;
        }
        $owned['author_ids'] = array_values(array_unique($owned['author_ids']));

        return ['unit' => $unit, 'owned' => $owned];
    }

    private function payload(object $record): array
    {
        try {
            $json = Crypt::decryptString($record->original_payload_cipher);
            if (! hash_equals((string) $record->content_sha256, hash('sha256', $json))) {
                throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
            }
            $payload = json_decode($json, true, 128, JSON_THROW_ON_ERROR);
            if (! is_array($payload)) {
                throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
            }

            return $payload;
        } catch (Throwable) {
            throw new ImportFormatException('E_RECOVERY_PROVENANCE_INVALID');
        }
    }

    private function dependencyReasons(Connection $connection, object $receipt, array $owned, bool $lock): array
    {
        $targets = ['questions' => [$owned['question_id']], 'answers' => $owned['answer_ids'], 'answer_comments' => $owned['comment_ids']];
        $reasons = [];
        // A cross-schema dependency is held without reading or mutating that schema.
        $externalReferences = $connection->selectOne('SELECT COUNT(*) AS aggregate FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA<>DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IN (?,?,?)', array_keys($targets));
        if (! is_object($externalReferences) || (int) $externalReferences->aggregate !== 0) {
            $reasons[] = 'E_RECOVERY_DEPENDENCY_SCHEMA';
        }
        $foreignKeys = $connection->select('SELECT TABLE_NAME AS child_table, COLUMN_NAME AS child_column, REFERENCED_TABLE_NAME AS parent_table, REFERENCED_COLUMN_NAME AS parent_column FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IN (?,?,?)', array_keys($targets));
        foreach ($foreignKeys as $foreignKey) {
            $table = (string) $foreignKey->child_table;
            $column = (string) $foreignKey->child_column;
            $parent = (string) $foreignKey->parent_table;
            if (! isset($targets[$parent]) || $targets[$parent] === []) {
                continue;
            }
            if ($foreignKey->parent_column !== 'id'
                || preg_match('/^[a-zA-Z0-9_]+$/D', $table) !== 1 || preg_match('/^[a-zA-Z0-9_]+$/D', $column) !== 1) {
                $reasons[] = 'E_RECOVERY_DEPENDENCY_SCHEMA';
                continue;
            }
            $query = $connection->table($table)->whereIn($column, $targets[$parent]);
            if ($table === 'answers' && $column === 'question_id') {
                $query->whereNotIn('id', $owned['answer_ids']);
            } elseif ($table === 'answer_comments' && in_array($column, ['answer_id', 'parent_id'], true)) {
                $query->whereNotIn('id', $owned['comment_ids']);
            } elseif ($table === 'discussion_import_units' && $column === 'question_id') {
                $query->where('id', '<>', $receipt->id);
            } elseif ($table === 'historical_answer_like_baselines' && $column === 'answer_id') {
                $query->whereNotIn('id', $owned['baseline_ids']);
            }
            if ($this->hasReference($query, $lock)) {
                $reasons[] = 'E_RECOVERY_NATIVE_DEPENDENCY';
            }
        }

        // Fixed application references complement FK discovery; unfamiliar schema names are never printed.
        $schema = $connection->getSchemaBuilder();
        $direct = [
            ['question_likes', 'question_id', $targets['questions']],
            ['question_followers', 'question_id', $targets['questions']],
            ['question_bookmarks', 'question_id', $targets['questions']],
            ['question_topics', 'question_id', $targets['questions']],
            ['answer_likes', 'answer_id', $targets['answers']],
            ['comment_likes', 'comment_id', $targets['answer_comments']],
            ['qa_drafts', 'question_id', $targets['questions']],
            ['answers', 'question_id', $targets['questions']],
            ['answer_comments', 'answer_id', $targets['answers']],
            ['answer_comments', 'parent_id', $targets['answer_comments']],
        ];
        foreach ($direct as [$table, $column, $ids]) {
            if ($ids === [] || ! $schema->hasTable($table) || ! $schema->hasColumn($table, $column)) {
                continue;
            }
            $query = $connection->table($table)->whereIn($column, $ids);
            if ($table === 'answers') {
                $query->whereNotIn('id', $owned['answer_ids']);
            } elseif ($table === 'answer_comments') {
                $query->whereNotIn('id', $owned['comment_ids']);
            }
            if ($this->hasReference($query, $lock)) {
                $reasons[] = 'E_RECOVERY_NATIVE_DEPENDENCY';
            }
        }
        $logical = ['content_reports' => ['target_type', 'target_id'], 'reports' => ['target_type', 'target_id'],
            'notifications' => ['target_type', 'target_id'], 'moderation_audits' => ['target_type', 'target_id'],
            'qa_attachments' => ['content_type', 'content_id'], 'qa_drafts' => ['published_type', 'published_id']];
        $typeTargets = ['question' => $targets['questions'], 'answer' => $targets['answers'], 'comment' => $targets['answer_comments']];
        foreach ($logical as $table => [$typeColumn, $idColumn]) {
            if (! $schema->hasTable($table) || ! $schema->hasColumn($table, $typeColumn) || ! $schema->hasColumn($table, $idColumn)) {
                continue;
            }
            foreach ($typeTargets as $type => $ids) {
                if ($ids !== [] && $this->hasReference($connection->table($table)->where($typeColumn, $type)->whereIn($idColumn, $ids), $lock)) {
                    $reasons[] = 'E_RECOVERY_NATIVE_DEPENDENCY';
                }
            }
        }
        if ($schema->hasTable('notifications') && $schema->hasColumn('notifications', 'link')) {
            $parts = ['(?:question_view[?]id=|/q/)'.$owned['question_id'].'(?:[^0-9]|$)'];
            if ($owned['answer_ids'] !== []) {
                $parts[] = '(?:answers/|#answer-)(?:'.implode('|', $owned['answer_ids']).')(?:[^0-9]|$)';
            }
            if ($owned['comment_ids'] !== []) {
                $parts[] = 'comments/(?:'.implode('|', $owned['comment_ids']).')(?:[^0-9]|$)';
            }
            if ($this->hasReference($connection->table('notifications')->whereRaw('link REGEXP ?', [implode('|', $parts)]), $lock)) {
                $reasons[] = 'E_RECOVERY_NATIVE_DEPENDENCY';
            }
        }
        foreach ($typeTargets as $type => $ids) {
            if ($ids !== [] && $this->hasReference($connection->table('discussion_import_records')->where('target_type', $type)
                ->whereIn('target_id', $ids)->whereNotIn('id', $owned['record_ids']), $lock)) {
                $reasons[] = 'E_RECOVERY_NATIVE_DEPENDENCY';
            }
        }

        return array_values(array_unique($reasons));
    }

    private function hasReference(Builder $query, bool $lock): bool
    {
        return $lock
            ? $query->selectRaw('1 AS recovery_dependency')->limit(1)->lockForUpdate()->first() !== null
            : $query->exists();
    }

    private function emptyResult(string $status): array
    {
        return ['status' => $status, 'units_total' => 0, 'safe_units' => 0, 'held_units' => 0,
            'already_recovered_units' => 0, 'recovered_units' => 0,
            'questions_eligible' => 0, 'answers_eligible' => 0, 'replies_eligible' => 0, 'baselines_eligible' => 0,
            'questions_recovered' => 0, 'answers_recovered' => 0, 'replies_recovered' => 0, 'baselines_recovered' => 0,
            'reason_code_counts' => [], 'media_files_deleted' => 0];
    }

    private function hold(array &$result, array $reasons): void
    {
        $result['held_units']++;
        foreach (array_unique($reasons) as $reason) {
            $result['reason_code_counts'][$reason] = ($result['reason_code_counts'][$reason] ?? 0) + 1;
        }
    }
}
