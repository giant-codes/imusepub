<?php

declare(strict_types=1);

namespace App\DiscussionImport;

use Illuminate\Support\Facades\DB;

/** Revalidates the protected source/staging manifest immediately before each per-question write. */
final class LocalDiscussionImport
{
    public function __construct(private readonly PrivateStructuralScan $scanner, private readonly HistoricalDiscussionWriter $writer) {}

    public function commit(string $sourceRoot, string $stateRoot, ImportProfile $profile): array
    {
        $scan = $this->scanner->run($sourceRoot, $stateRoot, 0, $profile->hash);
        if (($scan['counts']['question_units_source_validated'] ?? 0) === 0) {
            return ['status' => 'no_source_validated_units', 'files_processed' => $scan['counts']['files_processed'],
                'units_imported' => 0, 'questions_imported' => 0, 'answers_imported' => 0,
                'replies_imported' => 0, 'baselines_imported' => 0, 'idempotent_skips' => 0,
                'failed_or_rolled_back_units' => 0, 'blocked_units' => $scan['counts']['question_units_held_by_validation'],
                'recognized_attributions_imported' => 0, 'absent_attributions_imported' => 0,
                'recognition_unresolved_attributions_imported' => 0,
                'database_access' => false];
        }
        foreach (['source_changes', 'source_moves', 'source_removed'] as $integrityCount) {
            if (($scan['counts'][$integrityCount] ?? 0) !== 0) {
                throw new ImportFormatException('E_IMPORT_SOURCE_CHANGED');
            }
        }

        $source = $this->sourceRoot($sourceRoot);
        $state = $this->stateRoot($stateRoot);
        $key = file_get_contents($state.'/private.key');
        $scanState = json_decode((string) file_get_contents($state.'/scan-state.json'), true, 64, JSON_THROW_ON_ERROR);
        $envelope = $this->decrypt((string) file_get_contents($state.'/unit-validation.enc'), $key);
        $gateEvidence = $this->readGateEvidence($state, $key, $profile);
        $this->assertGates($gateEvidence, $profile);
        $connection = DB::connection();
        $dispatcher = $connection->getEventDispatcher();
        $wasLogging = $connection->logging();
        $connection->disableQueryLog();
        $connection->unsetEventDispatcher();
        try {
        $this->writer->assertLocalSchemaReady();

        $batchId = $this->writer->startBatch($this->sourceIdentity($source, $key), $profile->hash);
        $counts = ['units_imported' => 0, 'questions_imported' => 0, 'answers_imported' => 0,
            'replies_imported' => 0, 'baselines_imported' => 0, 'idempotent_skips' => 0,
            'failed_or_rolled_back_units' => 0, 'blocked_units' => 0,
            'recognized_attributions_imported' => 0, 'absent_attributions_imported' => 0,
            'recognition_unresolved_attributions_imported' => 0];
        foreach ($this->inventory($source) as $fileOrder => $entry) {
            if (strtolower(pathinfo($entry['path'], PATHINFO_EXTENSION)) !== 'txt') {
                continue;
            }
            $sourceKey = hash_hmac('sha256', $entry['relative'], $key);
            $saved = $scanState['files'][$sourceKey] ?? null;
            if (! is_array($saved) || ! isset($saved['payload'], $saved['sha256'])) {
                throw new ImportFormatException('E_IMPORT_STAGING_IDENTITY');
            }
            $currentHash = hash_file('sha256', $entry['path']);
            if (! is_string($currentHash) || ! hash_equals($saved['sha256'], $currentHash)) {
                throw new ImportFormatException('E_IMPORT_SOURCE_CHANGED');
            }
            $payload = $this->decrypt((string) file_get_contents($state.'/'.$saved['payload']), $key);
            if (! hash_equals($currentHash, hash('sha256', $payload['original_bytes']))) {
                throw new ImportFormatException('E_IMPORT_STAGING_IDENTITY');
            }
            $analysis = $payload['analysis'];
            $fileId = $this->writer->registerFile($batchId, $sourceKey, $currentHash, strlen($payload['original_bytes']),
                $fileOrder + 1, ['questions' => count($analysis['units']), 'answers' => 0, 'replies' => 0]);
            $fileCounts = ['questions' => 0, 'answers' => 0, 'replies' => 0];
            $fileHolds = $analysis['file_status'] === 'held' ? 0 : 1;
            foreach ($analysis['units'] as $index => $unit) {
                $eligibility = $this->eligibility($envelope, $sourceKey, $currentHash, $unit, $index + 1, $profile->hash);
                if ($eligibility['status'] !== 'source_validated') {
                    $counts['blocked_units']++;
                    $fileHolds++;
                    continue;
                }
                if (! hash_equals($currentHash, hash_file('sha256', $entry['path']))) {
                    throw new ImportFormatException('E_IMPORT_SOURCE_CHANGED');
                }
                $normalized = $this->normalizeUnit($unit);
                try {
                    $result = $this->writer->importValidatedUnit($normalized, $eligibility, $batchId, $fileId);
                } catch (ImportFormatException $failure) {
                    $counts['failed_or_rolled_back_units']++;
                    $fileHolds++;
                    if (in_array($failure->safeCode, ['E_IMPORT_SOURCE_CONFLICT', 'E_IMPORT_REQUIRED_CONTENT', 'E_IMPORT_COUNTER_INVALID', 'E_IMPORT_REPLY_PARENT_INVALID'], true)) {
                        $this->writer->recordConflict($batchId, $eligibility, $failure->safeCode);
                        continue;
                    }
                    throw $failure;
                }
                if ($result['status'] === 'idempotent_skip') {
                    $counts['idempotent_skips']++;
                    foreach (array_keys($fileCounts) as $counter) { $fileCounts[$counter] += $eligibility['record_counts'][$counter] ?? 0; }
                    continue;
                }
                $counts['units_imported']++;
                foreach ($this->attributionCounts($normalized) as $status => $amount) {
                    $counts[$status.'_attributions_imported'] += $amount;
                }
                foreach (['questions', 'answers', 'replies', 'baselines'] as $counter) {
                    $counts[$counter.'_imported'] += $result[$counter] ?? 0;
                    if (isset($fileCounts[$counter])) {
                        $fileCounts[$counter] += $result[$counter] ?? 0;
                    }
                }
            }
            $this->writer->finishFile($fileId, $fileCounts, $fileHolds > 0
                ? ($analysis['file_status'] === 'held' ? 'E_UNIT_IMPORT_HELD' : 'E_FILE_COVERAGE_UNRESOLVED') : null);
        }
        $this->writer->finishBatch($batchId, $counts);

        return ['status' => 'import_batch_complete', 'batch_id' => $batchId, 'files_processed' => $scan['counts']['files_processed'],
            ...$counts, 'database_access' => true];
        } finally {
            if ($dispatcher !== null) { $connection->setEventDispatcher($dispatcher); }
            if ($wasLogging) { $connection->enableQueryLog(); }
        }
    }

    private function readGateEvidence(string $state, string $key, ImportProfile $profile): array
    {
        $path = $state.'/safety-gates.enc';
        if (! is_file($path)) {
            throw new ImportFormatException('E_IMPORT_SAFETY_GATES_REQUIRED');
        }
        $gates = $this->decrypt((string) file_get_contents($path), $key);
        if (($gates['profile_hash'] ?? null) !== $profile->hash
            || ($gates['schema_fingerprint'] ?? null) !== QuestionUnitEligibility::schemaFingerprint()
            || ($gates['implementation_fingerprint'] ?? null) !== ImportReadinessEvidence::implementationFingerprint()
            || ($gates['target_fingerprint'] ?? null) !== $this->targetFingerprint()) {
            throw new ImportFormatException('E_IMPORT_SAFETY_GATES_STALE');
        }

        return $gates;
    }

    private function assertGates(array $gates, ImportProfile $profile): void
    {
        foreach (['fresh_backup_verified', 'isolated_restore_verified', 'target_engine_rehearsal_verified',
            'target_concurrency_verified', 'batch_recovery_verified',
            'side_effects_suppressed', 'import_schema_reviewed', 'pending_migrations_audited'] as $name) {
            if (($gates[$name] ?? false) !== true || ! is_string($gates[$name.'_evidence_hash'] ?? null)
                || ! preg_match('/^[a-f0-9]{64}$/D', $gates[$name.'_evidence_hash'])) {
                throw new ImportFormatException('E_IMPORT_SAFETY_GATES_REQUIRED');
            }
        }
    }

    private function eligibility(array $envelope, string $sourceKey, string $sourceHash, array $unit, int $occurrence, string $profileHash): array
    {
        $locator = (string) ($unit['line'] ?? 0).':'.(string) ($unit['source_id'] ?? '');
        $recordKey = hash('sha256', $sourceKey.'|'.$occurrence.'|'.$locator);
        $eligibility = $envelope['units'][$recordKey] ?? null;
        if (! is_array($eligibility) || ($eligibility['source_key'] ?? null) !== $sourceKey
            || ! hash_equals((string) ($eligibility['source_sha256'] ?? ''), $sourceHash)
            || ! hash_equals((string) ($eligibility['unit_fingerprint'] ?? ''), hash('sha256', json_encode($unit, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)))
            || ($eligibility['parser_version'] ?? null) !== ProvisionalTextParser::VERSION
            || ($eligibility['eligibility_version'] ?? null) !== QuestionUnitEligibility::VERSION
            || ($eligibility['profile_version'] ?? null) !== ImportProfile::VERSION
            || ($eligibility['schema_version'] ?? null) !== QuestionUnitEligibility::SCHEMA_VERSION
            || ($eligibility['schema_fingerprint'] ?? null) !== QuestionUnitEligibility::schemaFingerprint()
            || ! hash_equals((string) ($eligibility['profile_hash'] ?? ''), $profileHash)
            || ! hash_equals((string) ($envelope['profile_hash'] ?? ''), $profileHash)) {
            throw new ImportFormatException('E_IMPORT_ELIGIBILITY_STALE');
        }

        return $eligibility;
    }

    private function normalizeUnit(array $unit): array
    {
        $questionDate = $this->date($unit['question_date'] ?? null);
        $question = ['source_id' => $unit['source_id'] ?? null, 'title' => $unit['question_title_source'] ?? null,
            'body' => $unit['question_body_source'] ?? null, 'source_author' => $unit['question_author_source'] ?? null,
            'author_attribution_status' => $unit['question_author_attribution_status'] ?? 'recognition_unresolved',
            'date' => $questionDate,
            'source_metadata' => ['recognized' => $unit['metadata'] ?? [], 'unrecognized' => $unit['unknown_metadata'] ?? [],
                'boundary_label' => $unit['boundary_label_source'] ?? $unit['title_source'] ?? null]];
        $answers = [];
            foreach ($unit['answers'] ?? [] as $answer) {
            $replies = [];
            foreach ($answer['replies'] ?? [] as $reply) {
                    $replies[] = array_merge($reply, [
                        'author_attribution_status' => $reply['author_attribution_status'] ?? 'recognition_unresolved',
                        'date' => $this->date($reply['date'] ?? null),
                    ]);
            }
            $answers[] = array_merge($answer, [
                'author_attribution_status' => $answer['author_attribution_status'] ?? 'recognition_unresolved',
                'date' => $this->date($answer['date'] ?? null),
                'replies' => $replies,
            ]);
        }

        return ['question' => $question, 'answers' => $answers];
    }

    private function date(mixed $date): ?array
    {
        if (! is_array($date) || ($date['status'] ?? null) !== 'calendar_valid') {
            return null;
        }

        return ['source' => $date['original'] ?? null, 'calendar' => $date['calendar'] ?? null,
            'original' => $date['original'] ?? null, 'precision' => $date['precision'] ?? null];
    }

    private function attributionCounts(array $unit): array
    {
        $counts = ['recognized' => 0, 'absent' => 0, 'recognition_unresolved' => 0];
        $records = [$unit['question'] ?? []];
        foreach ($unit['answers'] ?? [] as $answer) {
            $records[] = $answer;
            foreach ($answer['replies'] ?? [] as $reply) {
                $records[] = $reply;
            }
        }
        foreach ($records as $record) {
            $status = $record['author_attribution_status'] ?? 'recognition_unresolved';
            if ($status === 'recognized' && is_string($record['source_author'] ?? null) && trim($record['source_author']) !== '') {
                $counts['recognized']++;
            } elseif ($status === 'absent' && ($record['source_author'] ?? null) === null) {
                $counts['absent']++;
            } else {
                $counts['recognition_unresolved']++;
            }
        }

        return $counts;
    }

    private function targetFingerprint(): string
    {
        $connection = DB::connection();
        $config = $connection->getConfig();
        return hash('sha256', implode('|', [$connection->getDriverName(), strtolower((string) ($config['host'] ?? '')),
            (string) ($config['port'] ?? ''), (string) ($config['database'] ?? '')]));
    }

    private function sourceIdentity(string $source, string $key): string
    {
        return hash_hmac('sha256', strtolower($source), $key);
    }

    private function sourceRoot(string $source): string
    {
        $resolved = realpath($source);
        if ($resolved === false || ! is_dir($resolved)) {
            throw new ImportFormatException('E_SOURCE_ROOT');
        }
        return $resolved;
    }

    private function stateRoot(string $state): string
    {
        $resolved = realpath($state);
        $private = str_replace('\\', '/', (string) getenv('LOCALAPPDATA')).'/QuesviImportPrivate';
        if ($resolved === false || ! str_starts_with(strtolower(str_replace('\\', '/', $resolved).'/'), strtolower($private.'/'))) {
            throw new ImportFormatException('E_STATE_BOUNDARY');
        }
        return $resolved;
    }

    private function inventory(string $source): array
    {
        $entries = [];
        $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $entry) {
            if ($entry->isLink()) {
                throw new ImportFormatException('E_SOURCE_LINK');
            }
            if ($entry->isFile()) {
                $path = realpath($entry->getPathname());
                if ($path === false || ! str_starts_with(strtolower($path), strtolower($source.DIRECTORY_SEPARATOR))) {
                    throw new ImportFormatException('E_SOURCE_BOUNDARY');
                }
                $entries[] = ['path' => $path, 'relative' => str_replace('\\', '/', substr($path, strlen($source) + 1))];
            }
        }
        usort($entries, static fn (array $a, array $b): int => strcmp($a['relative'], $b['relative']));
        return $entries;
    }

    private function decrypt(string $encrypted, string $key): array
    {
        if (strlen($encrypted) < 28 || strlen($key) !== 32) {
            throw new ImportFormatException('E_STAGING_FORMAT');
        }
        $plain = openssl_decrypt(substr($encrypted, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
            substr($encrypted, 0, 12), substr($encrypted, 12, 16), 'QuesviImportPrivate:v2');
        $decoded = $plain === false ? false : unserialize($plain, ['allowed_classes' => false]);
        if (! is_array($decoded)) {
            throw new ImportFormatException('E_STAGING_AUTHENTICATION');
        }
        return $decoded;
    }
}
