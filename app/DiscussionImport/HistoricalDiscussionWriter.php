<?php

declare(strict_types=1);

namespace App\DiscussionImport;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Historical-only writer. Query-builder writes bypass live posting events and never create native users/votes. */
final class HistoricalDiscussionWriter
{
    private const REQUIRED_TABLES = [
        'questions', 'answers', 'answer_comments', 'imported_discussion_authors', 'discussion_import_batches',
        'discussion_import_files', 'discussion_import_records', 'discussion_import_counters',
        'discussion_import_units', 'historical_answer_like_baselines', 'discussion_import_batch_files',
        'discussion_import_unit_conflicts',
    ];

    public function assertLocalSchemaReady(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $config = $connection->getConfig();
        $host = strtolower((string) ($config['host'] ?? ''));
        $database = strtolower((string) ($config['database'] ?? ''));
        $syntheticMemoryDatabase = app()->environment('testing') && $driver === 'sqlite'
            && $connection->getDatabaseName() === ':memory:';
        if (! $syntheticMemoryDatabase && (! in_array($driver, ['mysql', 'mariadb'], true)
            || ! in_array($host, ['localhost', '127.0.0.1', '::1'], true))) {
            throw new ImportFormatException('E_IMPORT_TARGET_NOT_LOCAL_MYSQL');
        }
        if (! $syntheticMemoryDatabase && preg_match('/(^|[^a-z0-9])quesvi([^a-z0-9]|$)/', $database) !== 1) {
            throw new ImportFormatException('E_IMPORT_TARGET_IDENTITY');
        }
        foreach (self::REQUIRED_TABLES as $table) {
            if (! $connection->getSchemaBuilder()->hasTable($table)) {
                throw new ImportFormatException('E_IMPORT_SCHEMA_NOT_READY');
            }
        }
        if (! $connection->getSchemaBuilder()->hasTable('migrations')) {
            throw new ImportFormatException('E_IMPORT_SCHEMA_NOT_READY');
        }
        foreach (['2026_10_30_000000_add_private_discussion_import_support',
            '2026_10_30_001000_complete_historical_discussion_import'] as $migration) {
            if (! $connection->table('migrations')->where('migration', $migration)->exists()) {
                throw new ImportFormatException('E_IMPORT_SCHEMA_NOT_READY');
            }
        }
        foreach (['questions', 'answers', 'answer_comments'] as $table) {
            foreach (['imported_author_id', 'imported_author_status', 'historical_source_date', 'historical_date_precision'] as $column) {
                if (! $connection->getSchemaBuilder()->hasColumn($table, $column)) {
                    throw new ImportFormatException('E_IMPORT_SCHEMA_NOT_READY');
                }
            }
        }
    }

    public function startBatch(string $sourceRootHash, string $profileHash): string
    {
        $this->assertLocalSchemaReady();
        if (! preg_match('/^[a-f0-9]{64}$/D', $sourceRootHash) || ! preg_match('/^[a-f0-9]{64}$/D', $profileHash)) {
            throw new ImportFormatException('E_IMPORT_BATCH_IDENTITY');
        }
        $id = (string) Str::uuid();
        DB::table('discussion_import_batches')->insert([
            'id' => $id, 'source_root_hash' => $sourceRootHash, 'profile_hash' => $profileHash,
            'parser_version' => ProvisionalTextParser::VERSION, 'status' => 'in_progress',
            'aggregate_counts' => json_encode([], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);

        return $id;
    }

    public function registerFile(string $batchId, string $sourceKey, string $sourceHash, int $byteSize,
        int $sourceOrder, array $counts): int
    {
        if (! preg_match('/^[a-f0-9-]{36}$/D', $batchId)
            || ! preg_match('/^[a-f0-9]{64}$/D', $sourceKey)
            || ! preg_match('/^[a-f0-9]{64}$/D', $sourceHash) || $byteSize < 0 || $sourceOrder < 1) {
            throw new ImportFormatException('E_IMPORT_FILE_IDENTITY');
        }
        $existing = DB::table('discussion_import_files')->where('source_key', $sourceKey)
            ->where('content_sha256', $sourceHash)->first();
        if ($existing) {
            DB::table('discussion_import_batch_files')->insertOrIgnore(['batch_id' => $batchId, 'file_id' => $existing->id, 'created_at' => now()]);

            return (int) $existing->id;
        }
        $id = (int) DB::table('discussion_import_files')->insertGetId([
            'batch_id' => $batchId, 'source_key' => $sourceKey, 'content_sha256' => $sourceHash,
            'byte_size' => $byteSize, 'source_order' => $sourceOrder, 'status' => 'importing',
            'question_count' => $counts['questions'] ?? 0, 'answer_count' => $counts['answers'] ?? 0,
            'reply_count' => $counts['replies'] ?? 0, 'error_code' => null, 'created_at' => now(),
        ]);
        DB::table('discussion_import_batch_files')->insertOrIgnore(['batch_id' => $batchId, 'file_id' => $id, 'created_at' => now()]);

        return $id;
    }

    public function recordConflict(string $batchId, array $eligibility, string $errorCode): void
    {
        if (! in_array($errorCode, ['E_IMPORT_SOURCE_CONFLICT', 'E_IMPORT_REQUIRED_CONTENT', 'E_IMPORT_COUNTER_INVALID', 'E_IMPORT_REPLY_PARENT_INVALID'], true)) {
            throw new ImportFormatException('E_IMPORT_CONFLICT_CODE');
        }
        DB::table('discussion_import_unit_conflicts')->insertOrIgnore([
            'batch_id' => $batchId, 'source_unit_key' => $eligibility['source_record_key'],
            'expected_fingerprint' => $eligibility['unit_fingerprint'], 'observed_fingerprint' => null,
            'error_code' => $errorCode, 'created_at' => now(),
        ]);
    }

    public function finishBatch(string $batchId, array $aggregateCounts): void
    {
        DB::table('discussion_import_batches')->where('id', $batchId)->update([
            'status' => 'completed', 'aggregate_counts' => json_encode($aggregateCounts, JSON_THROW_ON_ERROR),
            'completed_at' => now(),
        ]);
    }

    public function finishFile(int $fileId, array $counts, ?string $errorCode = null): void
    {
        DB::table('discussion_import_files')->where('id', $fileId)->update([
            'status' => $errorCode === null ? 'completed' : 'held',
            'question_count' => $counts['questions'] ?? 0,
            'answer_count' => $counts['answers'] ?? 0,
            'reply_count' => $counts['replies'] ?? 0,
            'error_code' => $errorCode,
            'completed_at' => now(),
        ]);
    }

    /** Caller must have revalidated the source fingerprint and signed eligibility before this transaction. */
    public function importValidatedUnit(array $unit, array $eligibility, string $batchId, int $fileId): array
    {
        $this->assertLocalSchemaReady();
        if (($eligibility['status'] ?? null) !== 'source_validated'
            || ($eligibility['source_record_key'] ?? '') === ''
            || ! preg_match('/^[a-f0-9]{64}$/D', (string) ($eligibility['source_sha256'] ?? ''))
            || ! preg_match('/^[a-f0-9]{64}$/D', (string) ($eligibility['unit_fingerprint'] ?? ''))
            || ! preg_match('/^[a-f0-9]{64}$/D', (string) ($eligibility['profile_hash'] ?? ''))
            || ($eligibility['parser_version'] ?? null) !== ProvisionalTextParser::VERSION
            || ($eligibility['eligibility_version'] ?? null) !== QuestionUnitEligibility::VERSION
            || ($eligibility['profile_version'] ?? null) !== ImportProfile::VERSION
            || ($eligibility['schema_version'] ?? null) !== QuestionUnitEligibility::SCHEMA_VERSION
            || ($eligibility['schema_fingerprint'] ?? null) !== QuestionUnitEligibility::schemaFingerprint()
            || ! is_array($unit['question'] ?? null) || ! is_array($unit['answers'] ?? null)
            || $unit['answers'] === []) {
            throw new ImportFormatException('E_IMPORT_ELIGIBILITY_INVALID');
        }

        try {
            return DB::transaction(function () use ($unit, $eligibility, $batchId, $fileId): array {
                $existing = DB::table('discussion_import_units')->where('source_unit_key', $eligibility['source_record_key'])->lockForUpdate()->first();
                if ($existing) {
                    if (hash_equals($existing->source_sha256, $eligibility['source_sha256'])
                        && hash_equals($existing->unit_fingerprint, $eligibility['unit_fingerprint'])
                        && $existing->status === 'imported') {
                        if ($this->targetStillMatches($unit, $eligibility, $existing, true)) {
                            return ['status' => 'idempotent_skip', 'questions' => 0, 'answers' => 0, 'replies' => 0, 'baselines' => 0];
                        }
                    }
                    throw new ImportFormatException('E_IMPORT_SOURCE_CONFLICT');
                }

                $question = $unit['question'];
                $now = now();
                $questionAuthor = $this->author($question, $eligibility, 'question', $eligibility['source_record_key']);
                $questionId = DB::table('questions')->insertGetId([
                    'user_id' => null,
                    'imported_author_id' => $questionAuthor['id'],
                    'imported_author_status' => $questionAuthor['status'],
                    'title' => $this->requiredText($question, 'title'),
                    'body' => $this->requiredText($question, 'body'),
                    'media_json' => null,
                    'edited_once' => 0,
                    'created_at' => $now,
                    'audience' => 'public',
                    'published_at' => $now,
                    'hidden_at' => null,
                    'historical_source_date' => $question['date']['source'] ?? null,
                    'historical_date_precision' => $question['date']['precision'] ?? null,
                ]);
                $questionRecordId = $this->provenance($fileId, $eligibility, 'question', 0, null, $questionId, $questionAuthor['id'], $question, $now);

                $answerCount = $replyCount = $baselineCount = $order = 0;
                foreach ($unit['answers'] as $answer) {
                    $answerOrder = ++$order;
                    $answerAuthor = $this->author($answer, $eligibility, 'answer', $eligibility['source_record_key'].'|a|'.$answerOrder);
                    $answerId = DB::table('answers')->insertGetId([
                        'question_id' => $questionId, 'user_id' => null,
                        'imported_author_id' => $answerAuthor['id'], 'imported_author_status' => $answerAuthor['status'],
                        'body' => $this->requiredText($answer, 'body'), 'media_json' => null, 'edited_once' => 0,
                        'created_at' => $now, 'audience' => 'public', 'published_at' => $now, 'hidden_at' => null,
                        'historical_source_date' => $answer['date']['source'] ?? null,
                        'historical_date_precision' => $answer['date']['precision'] ?? null,
                    ]);
                    $answerRecordId = $this->provenance($fileId, $eligibility, 'answer', $answerOrder, $questionRecordId, $answerId, $answerAuthor['id'], $answer, $now);
                    $answerCount++;
                    foreach ($answer['counters'] ?? [] as $counterOrder => $counter) {
                        if (($counter['mapping'] ?? null) !== 'historical_answer_like_baseline_candidate'
                            || ! ctype_digit((string) ($counter['value_decimal'] ?? ''))
                            || (float) $counter['value_decimal'] > 4294967295) {
                            throw new ImportFormatException('E_IMPORT_COUNTER_INVALID');
                        }
                        $sourceCounterKey = hash('sha256', $eligibility['source_record_key'].'|a|'.$answerOrder.'|counter|'.$counterOrder);
                        $counterId = DB::table('discussion_import_counters')->insertGetId([
                            'import_record_id' => $answerRecordId, 'source_order' => $counterOrder + 1,
                            'marker_type' => 'triangle', 'raw_value' => (int) $counter['value_decimal'],
                            'mapping_status' => 'historical_answer_like_baseline',
                            'raw_marker_cipher' => Crypt::encryptString((string) ($counter['raw'] ?? '')),
                            'created_at' => $now,
                        ]);
                        DB::table('historical_answer_like_baselines')->insert([
                            'answer_import_record_id' => $answerRecordId, 'answer_id' => $answerId,
                            'source_record_key' => DB::table('discussion_import_records')->where('id', $answerRecordId)->value('source_record_key'),
                            'like_count' => (int) $counter['value_decimal'], 'imported_at' => $now,
                        ]);
                        $baselineCount++;
                        unset($counterId, $sourceCounterKey);
                    }
                    foreach ($answer['replies'] ?? [] as $replyOrder => $reply) {
                        if (($reply['answer_source_id'] ?? null) !== ($answer['source_id'] ?? null)
                            || ($reply['parent_reply_id'] ?? null) !== null
                            || ($reply['parent_status'] ?? null) !== 'direct_answer') {
                            throw new ImportFormatException('E_IMPORT_REPLY_PARENT_INVALID');
                        }
                        $replyAuthor = $this->author($reply, $eligibility, 'reply', $eligibility['source_record_key'].'|r|'.$answerOrder.'|'.$replyOrder);
                        $commentId = DB::table('answer_comments')->insertGetId([
                            'answer_id' => $answerId, 'user_id' => null, 'parent_id' => null, 'depth' => 0,
                            'body' => $this->requiredText($reply, 'body'), 'edited_once' => 0, 'hidden_at' => null,
                            'created_at' => $now, 'imported_author_id' => $replyAuthor['id'],
                            'imported_author_status' => $replyAuthor['status'],
                            'historical_source_date' => $reply['date']['original'] ?? null,
                            'historical_date_precision' => $reply['date']['precision'] ?? null,
                        ]);
                        $this->provenance($fileId, $eligibility, 'reply', $answerOrder * 100000 + $replyOrder + 1,
                            $answerRecordId, $commentId, $replyAuthor['id'], $reply, $now);
                        $replyCount++;
                    }
                }

                DB::table('discussion_import_units')->insert([
                    'batch_id' => $batchId,
                    'source_unit_key' => $eligibility['source_record_key'], 'source_sha256' => $eligibility['source_sha256'],
                    'unit_fingerprint' => $eligibility['unit_fingerprint'], 'parser_version' => ProvisionalTextParser::VERSION,
                    'profile_version' => ImportProfile::VERSION, 'schema_version' => QuestionUnitEligibility::SCHEMA_VERSION,
                    'question_id' => $questionId, 'status' => 'imported', 'imported_at' => $now, 'created_at' => $now,
                ]);

                return ['status' => 'imported', 'questions' => 1, 'answers' => $answerCount, 'replies' => $replyCount, 'baselines' => $baselineCount];
            }, 3);
        } catch (ImportFormatException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            // Keep the cause: `E_IMPORT_TRANSACTION_ROLLED_BACK` alone does not say which
            // statement failed, and the rollback hides the original error.
            throw new ImportFormatException('E_IMPORT_TRANSACTION_ROLLED_BACK', null, $failure);
        }
    }

    private function author(array $record, array $eligibility, string $role, string $recordIdentity): array
    {
        $status = $record['author_attribution_status'] ?? 'recognition_unresolved';
        if (! in_array($status, ['recognized', 'absent', 'recognition_unresolved'], true)) {
            throw new ImportFormatException('E_IMPORT_AUTHOR_STATUS_INVALID');
        }
        $name = $record['source_author'] ?? null;
        if ($status !== 'recognized' || ! is_string($name) || trim($name) === '') {
            return ['id' => null, 'status' => $status === 'absent' ? 'absent' : 'recognition_unresolved'];
        }
        if (mb_strlen($name, 'UTF-8') > 255) {
            throw new ImportFormatException('E_IMPORT_AUTHOR_LABEL_TOO_LONG');
        }
        $scopeHash = hash('sha256', (string) $eligibility['source_sha256']);
        $authorKey = hash('sha256', $recordIdentity.'|'.$role.'|'.$name);
        DB::table('imported_discussion_authors')->insertOrIgnore([
            'source_scope_hash' => $scopeHash, 'source_author_key' => $authorKey,
            'display_name' => $name, 'created_at' => now(),
        ]);
        $id = DB::table('imported_discussion_authors')->where('source_scope_hash', $scopeHash)
            ->where('source_author_key', $authorKey)->where('display_name', $record['source_author'])->value('id');
        if (! $id) {
            throw new ImportFormatException('E_IMPORT_AUTHOR_WRITE');
        }

        return ['id' => (int) $id, 'status' => 'recognized'];
    }

    public function targetStillMatches(array $unit, array $eligibility, object $receipt, bool $lock = false): bool
    {
        $question = $unit['question'];
        $questionQuery = DB::table('questions')->where('id', $receipt->question_id);
        $questionRow = ($lock ? $questionQuery->lockForUpdate() : $questionQuery)->first();
        if (! $questionRow || $questionRow->user_id !== null
            || $questionRow->title !== ($question['title'] ?? null) || $questionRow->body !== ($question['body'] ?? null)
            || $questionRow->audience !== 'public' || $questionRow->hidden_at !== null || (int) $questionRow->edited_once !== 0
            || $questionRow->media_json !== null
            || $questionRow->imported_author_status !== ($question['author_attribution_status'] ?? 'recognition_unresolved')
            || $questionRow->imported_author_id !== $this->existingAuthorId($question, $eligibility, 'question', $eligibility['source_record_key'], $lock)) {
            return false;
        }
        if (($question['date']['source'] ?? null) !== $questionRow->historical_source_date
            || ($question['date']['precision'] ?? null) !== $questionRow->historical_date_precision) {
            return false;
        }

        $answerOrder = 0;
        foreach ($unit['answers'] as $answer) {
            $answerOrder++;
            $answerId = $this->targetRecordId($eligibility['source_record_key'], 'answer', $answerOrder, $lock);
            $answerQuery = DB::table('answers')->where('id', $answerId);
            $answerRow = $answerId === null ? null : ($lock ? $answerQuery->lockForUpdate() : $answerQuery)->first();
            if (! $answerRow || (int) $answerRow->question_id !== (int) $receipt->question_id || $answerRow->user_id !== null
                || $answerRow->body !== ($answer['body'] ?? null) || $answerRow->audience !== 'public'
                || $answerRow->hidden_at !== null || (int) $answerRow->edited_once !== 0 || $answerRow->media_json !== null
                || $answerRow->imported_author_status !== ($answer['author_attribution_status'] ?? 'recognition_unresolved')
                || $answerRow->imported_author_id !== $this->existingAuthorId($answer, $eligibility, 'answer', $eligibility['source_record_key'].'|a|'.$answerOrder, $lock)
                || ($answer['date']['source'] ?? null) !== $answerRow->historical_source_date
                || ($answer['date']['precision'] ?? null) !== $answerRow->historical_date_precision) {
                return false;
            }
            $expectedBaseline = array_sum(array_map(static fn (array $counter): int => (int) ($counter['value_decimal'] ?? 0), $answer['counters'] ?? []));
            $baselineQuery = DB::table('historical_answer_like_baselines')->where('answer_id', $answerId);
            $storedBaseline = ($lock ? $baselineQuery->lockForUpdate() : $baselineQuery)->value('like_count');
            $hasSourceCounter = ($answer['counters'] ?? []) !== [];
            if ($hasSourceCounter ? ($storedBaseline === null || (int) $storedBaseline !== $expectedBaseline) : $storedBaseline !== null) {
                return false;
            }
            foreach ($answer['replies'] ?? [] as $replyOrder => $reply) {
                $sourceOrder = $answerOrder * 100000 + $replyOrder + 1;
                $replyId = $this->targetRecordId($eligibility['source_record_key'], 'reply', $sourceOrder, $lock);
                $replyQuery = DB::table('answer_comments')->where('id', $replyId);
                $replyRow = $replyId === null ? null : ($lock ? $replyQuery->lockForUpdate() : $replyQuery)->first();
                $recordIdentity = $eligibility['source_record_key'].'|r|'.$answerOrder.'|'.$replyOrder;
                if (! $replyRow || (int) $replyRow->answer_id !== (int) $answerId || $replyRow->user_id !== null
                    || $replyRow->parent_id !== null || (int) $replyRow->depth !== 0 || $replyRow->body !== ($reply['body'] ?? null)
                    || $replyRow->hidden_at !== null || (int) $replyRow->edited_once !== 0
                    || $replyRow->imported_author_status !== ($reply['author_attribution_status'] ?? 'recognition_unresolved')
                    || $replyRow->imported_author_id !== $this->existingAuthorId($reply, $eligibility, 'reply', $recordIdentity, $lock)
                    || ($reply['date']['source'] ?? null) !== $replyRow->historical_source_date
                    || ($reply['date']['precision'] ?? null) !== $replyRow->historical_date_precision) {
                    return false;
                }
            }
        }

        return true;
    }

    private function targetRecordId(string $unitKey, string $type, int $order, bool $lock = false): ?int
    {
        $key = hash('sha256', $unitKey.'|'.$type.'|'.$order);
        $query = DB::table('discussion_import_records')->where('source_record_key', $key)->where('record_type', $type);
        $id = ($lock ? $query->lockForUpdate() : $query)->value('target_id');

        return $id === null ? null : (int) $id;
    }

    private function existingAuthorId(array $record, array $eligibility, string $role, string $recordIdentity, bool $lock = false): ?int
    {
        if (($record['author_attribution_status'] ?? null) !== 'recognized'
            || ! is_string($record['source_author'] ?? null) || trim($record['source_author']) === '') {
            return null;
        }
        $scopeHash = hash('sha256', (string) $eligibility['source_sha256']);
        $authorKey = hash('sha256', $recordIdentity.'|'.$role.'|'.$record['source_author']);
        $query = DB::table('imported_discussion_authors')->where('source_scope_hash', $scopeHash)
            ->where('source_author_key', $authorKey)->where('display_name', $record['source_author']);
        $id = ($lock ? $query->lockForUpdate() : $query)->value('id');

        return $id === null ? null : (int) $id;
    }

    private function provenance(int $fileId, array $eligibility, string $type, int $order, ?int $parentRecordId,
        int $targetId, ?int $authorId, array $payload, mixed $now): int
    {
        $key = hash('sha256', $eligibility['source_record_key'].'|'.$type.'|'.$order);
        $parentKey = $parentRecordId === null ? null : DB::table('discussion_import_records')->where('id', $parentRecordId)->value('source_record_key');

        return (int) DB::table('discussion_import_records')->insertGetId([
            'file_id' => $fileId, 'source_record_key' => $key, 'parent_record_key' => $parentKey,
            'record_type' => $type, 'source_order' => $order, 'content_sha256' => hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'imported_author_id' => $authorId, 'target_type' => $type === 'reply' ? 'comment' : $type,
            'target_id' => $targetId,
            'original_date_cipher' => isset($payload['date']['original']) ? Crypt::encryptString((string) $payload['date']['original']) : null,
            'date_precision' => $payload['date']['precision'] ?? null,
            'original_payload_cipher' => Crypt::encryptString(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'status' => 'imported', 'error_code' => null, 'parsed_at' => $now, 'imported_at' => $now,
        ]);
    }

    private function requiredText(array $record, string $field): string
    {
        $value = $record[$field] ?? null;
        if (! is_string($value) || trim($value) === '') {
            throw new ImportFormatException('E_IMPORT_REQUIRED_CONTENT');
        }

        return $value;
    }
}
