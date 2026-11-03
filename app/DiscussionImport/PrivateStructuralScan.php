<?php

declare(strict_types=1);

namespace App\DiscussionImport;

/** No Laravel bootstrap, database, network or application logger is used by this scanner. */
final class PrivateStructuralScan
{
    public function run(string $source, string $state, int $stopAfter = 0, ?string $profileHash = null): array
    {
        $source = $this->root($source);
        $state = $this->privateRoot($state);
        $lock = fopen($state.'/scan.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new ImportFormatException('E_SCAN_BUSY');
        }
        try {
            $profileHash ??= hash('sha256', 'quesvi-local-structural-grammar|'.ProvisionalTextParser::VERSION);
            return $this->scan($source, $state, $stopAfter, $profileHash);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function scan(string $source, string $state, int $stopAfter, string $profileHash): array
    {
        $keyPath = $state.'/private.key';
        if (! is_file($keyPath)) {
            $this->exclusiveWrite($keyPath, random_bytes(32));
        }
        $key = file_get_contents($keyPath);
        if (strlen($key) !== 32) {
            throw new ImportFormatException('E_PRIVATE_KEY');
        }
        $entries = $this->inventory($source);
        $rootKey = hash_hmac('sha256', strtolower($source), $key);
        $manifestPath = $state.'/scan-state.json';
        $manifest = is_file($manifestPath) ? json_decode(file_get_contents($manifestPath), true, 64, JSON_THROW_ON_ERROR) : [
            'root_key' => $rootKey, 'parser' => ProvisionalTextParser::VERSION, 'files' => [], 'accepted_source_versions' => [],
        ];
        if (($manifest['root_key'] ?? '') !== $rootKey) {
            throw new ImportFormatException('E_SCAN_STATE_BOUNDARY');
        }
        $manifest['parser'] = ProvisionalTextParser::VERSION;
        $counts = ['files_discovered' => count($entries), 'files_txt' => 0, 'files_processed' => 0,
            'files_reused' => 0, 'files_held' => 0, 'files_quarantined' => 0,
            'files_unsupported' => 0, 'question_candidates' => 0, 'question_units_boundary_consistent' => 0,
            'question_units_source_validated' => 0, 'question_units_target_engine_pending' => 0,
            'question_units_commit_ready' => 0, 'question_units_commit_validated' => 0,
            'question_units_held_by_validation' => 0,
            'answer_candidates' => 0, 'reply_candidates' => 0,
            'authors_with_display_labels' => 0, 'authors_identity_unverified' => 0, 'question_authors_unknown' => 0,
            'question_authors_recognized' => 0, 'question_author_fields_ambiguous' => 0,
            'question_attribution_recognized' => 0, 'question_attribution_absent' => 0, 'question_attribution_recognition_unresolved' => 0,
            'answer_attribution_recognized' => 0, 'answer_attribution_absent' => 0, 'answer_attribution_recognition_unresolved' => 0,
            'reply_attribution_recognized' => 0, 'reply_attribution_absent' => 0, 'reply_attribution_recognition_unresolved' => 0,
            'calendar_dates_recognized' => 0, 'dates_missing_or_unknown' => 0, 'timestamps_timezone_unresolved' => 0,
            'question_dates_recognized' => 0, 'answer_dates_recognized' => 0, 'reply_dates_recognized' => 0,
            'answer_dates_recognition_unresolved' => 0, 'question_dates_unsupported' => 0,
            'answer_like_baseline_candidates' => 0, 'answer_counter_candidates_unassociated' => 0, 'counters_conflicting' => 0,
            'reply_parents_unresolved' => 0, 'reply_direct_answer_associations' => 0,
            'answer_authors_bare' => 0, 'answer_authors_prefixed' => 0, 'answer_authors_malformed' => 0,
            'unknown_metadata_regions' => 0, 'unassigned_regions' => 0,
            'source_changes' => 0, 'source_moves' => 0, 'source_removed' => 0, 'repeated_question_ids' => 0,
            'attachments_unassessed_files' => 0, 'already_imported_units' => 0, 'committed_units' => 0];
        $terminal = ['held' => 0, 'quarantined' => 0, 'unsupported' => 0];
        $encodingCounts = ['UTF-8' => 0, 'UTF-8-BOM' => 0, 'UTF-16LE' => 0, 'UTF-16BE' => 0,
            'UTF-32LE' => 0, 'UTF-32BE' => 0, 'UNSUPPORTED' => 0, 'NON_TEXT' => 0,
            'PDF' => 0, 'ZIP' => 0, 'PNG' => 0, 'JPEG' => 0, 'GIF' => 0, 'MP4' => 0, 'OLE' => 0];
        $encodingStatusCounts = ['supported' => 0, 'unsupported' => 0, 'non_text' => 0];
        $profileCounts = [];
        $unsupportedEncodingIds = [];
        $issues = [];
        $currentIds = [];
        foreach ($entries as $entry) {
            $currentIds[hash_hmac('sha256', $entry['relative'], $key)] = true;
        }
        $questionKeys = [];
        $unitValidation = ['version' => QuestionUnitEligibility::VERSION, 'parser' => ProvisionalTextParser::VERSION,
            'profile' => ImportProfile::VERSION, 'profile_hash' => $profileHash, 'units' => []];
        $processedThisRun = 0;
        foreach ($entries as $order => $entry) {
            $id = hash_hmac('sha256', $entry['relative'], $key);
            $currentIds[$id] = true;
            if (strtolower(pathinfo($entry['path'], PATHINFO_EXTENSION)) !== 'txt') {
                $counts['files_unsupported']++;
                $counts['attachments_unassessed_files']++;
                $terminal['unsupported']++;
                $this->issue($issues, $id, 'E_FILE_TYPE_UNSUPPORTED');
                continue;
            }
            $counts['files_txt']++;
            $before = hash_file('sha256', $entry['path']);
            $saved = $manifest['files'][$id] ?? null;
            if ($saved && ($saved['sha256'] ?? '') === $before) {
                $payload = $this->decrypt(file_get_contents($state.'/'.$saved['payload']), $key);
                if (! hash_equals($before, hash('sha256', $payload['original_bytes']))) {
                    throw new ImportFormatException('E_STAGED_SOURCE_HASH');
                }
                $counts['files_reused']++;
                if (($saved['analysis_version'] ?? null) !== ProvisionalTextParser::VERSION) {
                    $payload['analysis'] = (new ProvisionalTextParser())->parse($payload['original_bytes']);
                    $payload['analysis_version'] = ProvisionalTextParser::VERSION;
                    $saved['analysis_version'] = ProvisionalTextParser::VERSION;
                    $this->atomicWrite($state.'/'.$saved['payload'], $this->encrypt($payload, $key));
                    $manifest['files'][$id] = $saved;
                    $processedThisRun++;
                }
            } else {
                $bytes = file_get_contents($entry['path']);
                if (! hash_equals($before, hash('sha256', $bytes))) {
                    throw new ImportFormatException('E_SOURCE_CHANGED_DURING_READ');
                }
                $parsed = (new ProvisionalTextParser())->parse($bytes);
                $payload = ['original_bytes' => $bytes, 'relative' => $entry['relative'], 'source_order' => $order + 1,
                    'analysis' => $parsed, 'analysis_version' => ProvisionalTextParser::VERSION];
                unset($bytes);
                $payloadName = 'payload-'.hash_hmac('sha256', $id.'|'.$before, $key).'.enc';
                if (! is_file($state.'/'.$payloadName)) {
                    $this->exclusiveWrite($state.'/'.$payloadName, $this->encrypt($payload, $key));
                }
                $manifest['files'][$id] = ['sha256' => $before, 'payload' => $payloadName,
                    'analysis_version' => ProvisionalTextParser::VERSION];
                $processedThisRun++;
            }
            if (! hash_equals($before, hash_file('sha256', $entry['path']))) {
                throw new ImportFormatException('E_SOURCE_CHANGED_DURING_READ');
            }
            if (! isset($manifest['accepted_source_versions'][$id])) {
                $manifest['accepted_source_versions'][$id] = $before;
            } elseif ($manifest['accepted_source_versions'][$id] !== $before) {
                $counts['source_changes']++;
                $this->issue($issues, $id, 'E_SOURCE_CHANGED');
            }
            foreach ($manifest['accepted_source_versions'] as $oldId => $oldSha) {
                if ($oldId !== $id && $oldSha === $before && ! isset($currentIds[$oldId])) {
                    $counts['source_moves']++;
                    $this->issue($issues, $id, 'E_SOURCE_MOVE_OR_DISTINCT_DUPLICATE');
                    break;
                }
            }
            $analysis = $payload['analysis'];
            $counts['files_processed']++;
            $counts['files_held'] += $analysis['file_status'] === 'held' ? 1 : 0;
            $counts['files_quarantined'] += $analysis['file_status'] === 'quarantined' ? 1 : 0;
            if (isset($terminal[$analysis['file_status']])) {
                $terminal[$analysis['file_status']]++;
            }
            $encoding = $analysis['encoding'] ?? 'UNSUPPORTED';
            if (isset($encodingCounts[$encoding])) {
                $encodingCounts[$encoding]++;
            } else {
                $encodingCounts['UNSUPPORTED']++;
            }
            $encodingStatus = $analysis['encoding_status'] ?? 'unsupported';
            if (isset($encodingStatusCounts[$encodingStatus])) {
                $encodingStatusCounts[$encodingStatus]++;
            } else {
                $encodingStatusCounts['unsupported']++;
            }
            if ($encodingStatus === 'unsupported') {
                $unsupportedEncodingIds[] = 'F-'.substr($id, 0, 24);
                $this->issue($issues, $id, 'E_ENCODING_UNSUPPORTED');
            } elseif ($encodingStatus === 'non_text') {
                $this->issue($issues, $id, 'E_ENCODING_NON_TEXT');
            }
            foreach ($analysis['structural_profile'] ?? [] as $token => $amount) {
                if (is_string($token) && is_int($amount) && $amount >= 0) {
                    $profileCounts[$token] = ($profileCounts[$token] ?? 0) + $amount;
                }
            }
            $counts['unassigned_regions'] += $analysis['unassigned_regions'];
            foreach ($analysis['issues'] as $code) {
                $this->issue($issues, $id, $code);
            }
            foreach ($analysis['units'] as $unitIndex => $unit) {
                $counts['question_candidates']++;
                $eligibility = (new QuestionUnitEligibility())->evaluate($unit, $analysis, $id, $before, $unitIndex + 1, $profileHash);
                $unitValidation['units'][$eligibility['source_record_key']] = $eligibility;
                if ($eligibility['status'] === 'source_validated') {
                    $counts['question_units_source_validated']++;
                } else {
                    $counts['question_units_held_by_validation']++;
                    foreach ($eligibility['reasons'] as $reason) {
                        $this->issue($issues, $id.'|'.$eligibility['source_record_key'], $reason);
                    }
                }
                $qKey = hash_hmac('sha256', $unit['source_id'], $key);
                if (isset($questionKeys[$qKey])) {
                    $counts['repeated_question_ids']++;
                    $this->issue($issues, $id.'|'.$unitIndex, 'E_QUESTION_ID_REPEATED_IN_SOURCE');
                }
                $questionKeys[$qKey] = true;
                if (isset($unit['question_author_source'])) {
                    $counts['question_authors_recognized']++;
                    $counts['question_attribution_recognized']++;
                    $counts['authors_identity_unverified']++;
                } else {
                    $counts['question_authors_unknown']++;
                    $questionStatus = $unit['question_author_attribution_status'] ?? 'recognition_unresolved';
                    if ($questionStatus === 'absent') {
                        $counts['question_attribution_absent']++;
                    } else {
                        $counts['question_attribution_recognition_unresolved']++;
                    }
                    $counts['question_author_fields_ambiguous'] += in_array('E_QUESTION_AUTHOR_AMBIGUOUS', $unit['issues'], true) ? 1 : 0;
                }
                $counts['unknown_metadata_regions'] += count($unit['unknown_metadata'] ?? []);
                $counts['unassigned_regions'] += count($unit['unassigned']);
                $questionDateRecognized = ($unit['question_date']['status'] ?? null) === 'calendar_valid';
                $counts['question_dates_recognized'] += $questionDateRecognized ? 1 : 0;
                $counts['question_dates_unsupported'] += in_array('E_DATE_UNSUPPORTED', $unit['issues'], true) ? 1 : 0;
                $counts['calendar_dates_recognized'] += $questionDateRecognized ? 1 : 0;
                $counts['dates_missing_or_unknown'] += $questionDateRecognized ? 0 : 1;
                $counts['timestamps_timezone_unresolved'] += $questionDateRecognized ? 1 : 0;
                $structuralIssues = array_intersect($unit['issues'], ['E_BOUNDARY_UNSUPPORTED', 'E_QUESTION_ID_REPEATED', 'E_ANSWER_ID_REPEATED', 'E_ANSWERS_MISSING', 'E_UNIT_UNASSIGNED_REGION', 'E_FILE_COVERAGE_UNRESOLVED', 'E_REPLY_HEADER_UNRESOLVED']);
                if ($structuralIssues === []) {
                    $counts['question_units_boundary_consistent']++;
                }
                foreach ($unit['issues'] as $code) {
                    $this->issue($issues, $id.'|'.$unitIndex, $code);
                }
                foreach ($unit['answers'] as $answerIndex => $answer) {
                    $counts['answer_candidates']++;
                    $counts['authors_with_display_labels'] += isset($answer['display_author']) ? 1 : 0;
                    $counts['authors_identity_unverified']++;
                    $status = $answer['author_attribution_status'] ?? 'recognition_unresolved';
                    $counts['answer_attribution_recognized'] += $status === 'recognized' ? 1 : 0;
                    $counts['answer_attribution_absent'] += $status === 'absent' ? 1 : 0;
                    $counts['answer_attribution_recognition_unresolved'] += $status === 'recognition_unresolved' ? 1 : 0;
                    $counts['answer_authors_bare'] += ($answer['author_prefix_status'] ?? null) === 'prefix_added' ? 1 : 0;
                    $counts['answer_authors_prefixed'] += ($answer['author_prefix_status'] ?? null) === 'already_prefixed' ? 1 : 0;
                    $counts['answer_authors_malformed'] += in_array('E_ANSWER_AUTHOR_UNRESOLVED', $answer['issues'], true) ? 1 : 0;
                    $answerDateRecognized = $answer['date'] !== null;
                    $counts['answer_dates_recognized'] += $answerDateRecognized ? 1 : 0;
                    $counts['answer_dates_recognition_unresolved'] += $answerDateRecognized ? 0 : 1;
                    $counts['calendar_dates_recognized'] += $answerDateRecognized ? 1 : 0;
                    $counts['dates_missing_or_unknown'] += $answer['date'] === null ? 1 : 0;
                    $counts['timestamps_timezone_unresolved'] += $answer['date'] !== null ? 1 : 0;
                    $counts['answer_like_baseline_candidates'] += count($answer['counters']);
                    $counts['unknown_metadata_regions'] += count($answer['unknown_header'] ?? []);
                    $counts['counters_conflicting'] += in_array('E_COUNTER_CONFLICT', $answer['issues'], true) ? 1 : 0;
                    foreach ($answer['issues'] as $code) {
                        $this->issue($issues, $id.'|'.$unitIndex.'|'.$answerIndex, $code);
                    }
                    foreach ($answer['replies'] as $reply) {
                        $counts['reply_candidates']++;
                        $counts['authors_with_display_labels']++;
                        $counts['authors_identity_unverified']++;
                        $status = $reply['author_attribution_status'] ?? 'recognition_unresolved';
                        $counts['reply_attribution_recognized'] += $status === 'recognized' ? 1 : 0;
                        $counts['reply_attribution_absent'] += $status === 'absent' ? 1 : 0;
                        $counts['reply_attribution_recognition_unresolved'] += $status === 'recognition_unresolved' ? 1 : 0;
                        $counts['calendar_dates_recognized']++;
                        $counts['reply_dates_recognized']++;
                        $counts['timestamps_timezone_unresolved']++;
                        $counts['reply_direct_answer_associations'] += ($reply['parent_status'] ?? null) === 'direct_answer' ? 1 : 0;
                    }
                }
            }
            unset($payload, $analysis);
            $this->atomicWrite($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));
            if ($stopAfter > 0 && $processedThisRun >= $stopAfter) {
                return ['status' => 'interrupted_checkpoint', 'counts' => $counts, 'terminal_status_counts' => $terminal,
                    'encoding_counts' => $encodingCounts, 'encoding_status_counts' => $encodingStatusCounts,
                    'structural_profile_counts' => $profileCounts,
                    'terminal_status_reconciled' => false, 'issue_code_counts' => $this->issueCounts($issues)];
            }
        }
        foreach ($manifest['accepted_source_versions'] as $oldId => $_) {
            if (! isset($currentIds[$oldId])) {
                $counts['source_removed']++;
                $this->issue($issues, $oldId, 'E_SOURCE_REMOVED');
            }
        }
        $counterHeaderCandidates = $profileCounts['answer_header_counter_candidates'] ?? 0;
        $counts['answer_counter_candidates_unassociated'] = max(0, $counterHeaderCandidates - $counts['answer_like_baseline_candidates']);
        $counts['question_units_target_engine_pending'] = $counts['question_units_source_validated'];
        sort($unsupportedEncodingIds, SORT_STRING);
        if (array_sum($terminal) !== count($entries)) {
            throw new ImportFormatException('E_SCAN_RECONCILIATION');
        }
        $report = ['status' => 'dry_run_complete_held', 'parser' => ProvisionalTextParser::VERSION, 'counts' => $counts,
            'terminal_status_counts' => $terminal, 'encoding_counts' => $encodingCounts,
            'encoding_status_counts' => $encodingStatusCounts,
            'structural_profile_counts' => $profileCounts, 'unsupported_encoding_file_ids' => $unsupportedEncodingIds,
            'terminal_status_reconciled' => true,
            'issue_code_counts' => $this->issueCounts($issues), 'source_integrity_verified' => true, 'database_access' => false];
        $this->atomicWrite($state.'/latest-report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->atomicWrite($state.'/opaque-issues.json', json_encode(array_values($issues), JSON_THROW_ON_ERROR));
        ksort($unitValidation['units'], SORT_STRING);
        $this->atomicWrite($state.'/unit-validation.enc', $this->encrypt($unitValidation, $key));

        return $report;
    }

    private function inventory(string $root, string $relative = ''): array
    {
        $entries = [];
        foreach (scandir($root) as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $root.'/'.$name;
            if (is_link($path)) {
                throw new ImportFormatException('E_SOURCE_LINK');
            }
            if (is_dir($path)) {
                $entries = array_merge($entries, $this->inventory($path, $relative.$name.'/'));
            } elseif (is_file($path)) {
                $entries[] = ['path' => $path, 'relative' => $relative.$name];
            }
        }
        usort($entries, static fn ($a, $b) => strcmp($a['relative'], $b['relative']));

        return $entries;
    }

    private function root(string $path): string
    {
        $root = realpath($path);
        if ($root === false || ! is_dir($root) || is_link($path)) {
            throw new ImportFormatException('E_SOURCE_ROOT');
        }

        return str_replace('\\', '/', $root);
    }

    private function privateRoot(string $path): string
    {
        $allowed = str_replace('\\', '/', getenv('LOCALAPPDATA').'/QuesviImportPrivate/');
        $normal = str_replace('\\', '/', $path);
        if (str_contains($normal, '..') || ! str_starts_with(strtolower($normal), strtolower($allowed))) {
            throw new ImportFormatException('E_STATE_BOUNDARY');
        }
        if (! is_dir($path) && ! mkdir($path, 0700, true)) {
            throw new ImportFormatException('E_STATE_CREATE');
        }
        $resolved = $this->root($path);
        if (! str_starts_with(strtolower($resolved).'/', strtolower($allowed))) {
            throw new ImportFormatException('E_STATE_BOUNDARY');
        }

        return $resolved;
    }

    private function encrypt(array $payload, string $key): string
    {
        // Serialization is encrypted locally; decryption disallows object instantiation.
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt(serialize($payload), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'QuesviImportPrivate:v2', 16);
        if ($cipher === false) {
            throw new ImportFormatException('E_STAGING_ENCRYPTION');
        }

        return $nonce.$tag.$cipher;
    }

    private function decrypt(string $encrypted, string $key): array
    {
        if (strlen($encrypted) < 28) {
            throw new ImportFormatException('E_STAGING_FORMAT');
        }
        $plain = openssl_decrypt(substr($encrypted, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($encrypted, 0, 12), substr($encrypted, 12, 16), 'QuesviImportPrivate:v2');
        if ($plain === false) {
            throw new ImportFormatException('E_STAGING_AUTHENTICATION');
        }
        $payload = unserialize($plain, ['allowed_classes' => false]);
        if (! is_array($payload)) {
            throw new ImportFormatException('E_STAGING_FORMAT');
        }

        return $payload;
    }

    private function exclusiveWrite(string $path, string $bytes): void
    {
        $stream = fopen($path, 'xb');
        if ($stream === false) {
            throw new ImportFormatException('E_PRIVATE_WRITE');
        }
        try {
            if (fwrite($stream, $bytes) !== strlen($bytes) || ! fflush($stream)) {
                throw new ImportFormatException('E_PRIVATE_WRITE');
            }
        } finally {
            fclose($stream);
        }
    }

    private function atomicWrite(string $path, string $bytes): void
    {
        $temp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        $this->exclusiveWrite($temp, $bytes);
        if (is_file($path)) {
            $previous = file_get_contents($path);
            if (! is_string($previous)) {
                throw new ImportFormatException('E_CHECKPOINT_BACKUP');
            }
            $backup = $path.'.backup-'.substr(hash('sha256', $previous), 0, 16);
            if (! is_file($backup) && ! copy($path, $backup)) {
                throw new ImportFormatException('E_CHECKPOINT_BACKUP');
            }
        }
        if (! copy($temp, $path)) {
            throw new ImportFormatException('E_CHECKPOINT_WRITE');
        }
        if (! unlink($temp)) {
            throw new ImportFormatException('E_CHECKPOINT_TEMP_CLEANUP');
        }
    }

    private function issue(array &$issues, string $locator, string $code): void
    {
        $id = 'I-'.substr(hash('sha256', $locator.'|'.$code), 0, 20);
        $issues[$id] = ['issue_id' => $id, 'code' => $code];
    }

    private function issueCounts(array $issues): array
    {
        $counts = [];
        foreach ($issues as $issue) {
            $counts[$issue['code']] = ($counts[$issue['code']] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }
}
