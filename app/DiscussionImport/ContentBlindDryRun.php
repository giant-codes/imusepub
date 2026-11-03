<?php

namespace App\DiscussionImport;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class ContentBlindDryRun
{
    public function run(string $sourceRoot, string $stateRoot, ImportProfile $profile): array
    {
        $source = realpath($sourceRoot);
        if ($source === false || ! is_dir($source)) {
            throw new ImportFormatException('E_SOURCE_ROOT');
        }
        $state = $this->stateRoot($stateRoot);
        if ($this->inside($state, $source) || $this->inside($source, $state)) {
            throw new ImportFormatException('E_STATE_BOUNDARY');
        }
        $secret = $this->secret($state);
        $files = $this->files($source);
        $previous = $this->previous($state);
        $manifestFiles = [];
        $counts = [
            'files_discovered' => count($files), 'files_supported' => count($files),
            'files_processed' => 0, 'files_quarantined' => 0, 'files_partial' => 0,
            'question_roots_validated' => 0, 'answers_associated' => 0, 'replies_associated' => 0,
            'author_mappings_valid' => 0, 'date_mappings_valid' => 0,
            'author_mappings_unknown' => 0, 'date_mappings_unknown' => 0,
            'answer_like_baseline_candidates' => 0, 'answer_counter_candidates_missing' => 0, 'answer_counter_conflicts' => 0,
            'conflicts' => 0, 'already_imported_units' => 0, 'unassigned_regions' => 0,
            'attachments_missing' => 0, 'attachments_unsupported' => 0,
        ];
        $issues = [];
        $seenContent = [];

        foreach ($files as $order => $path) {
            $relative = $this->relative($source, $path);
            $fileId = hash_hmac('sha256', $relative, $secret);
            $bytes = @file_get_contents($path);
            if ($bytes === false) {
                $this->issue($issues, $fileId, 'E_SOURCE_READ');
                $counts['files_quarantined']++;
                continue;
            }
            $sha = hash('sha256', $bytes);
            $status = 'new';
            if (isset($previous['files'][$fileId]) && ($previous['files'][$fileId]['content_sha256'] ?? null) !== $sha) {
                $status = 'changed_conflict';
                $counts['conflicts']++;
                $this->issue($issues, $fileId, 'E_SOURCE_CHANGED');
            } elseif (isset($seenContent[$sha]) && $seenContent[$sha] !== $fileId) {
                $status = 'duplicate_content_distinct_source';
            } elseif (isset($previous['content_index'][$sha]) && $previous['content_index'][$sha] !== $fileId) {
                $status = 'moved_conflict';
                $counts['conflicts']++;
                $this->issue($issues, $fileId, 'E_SOURCE_MOVED');
            }
            $seenContent[$sha] = $fileId;
            $parsed = (new StructuredTextParser($profile))->parse($bytes);
            unset($bytes);
            $questionCount = count($parsed['units']);
            $answerCount = 0;
            $replyCount = 0;
            $authorCount = 0;
            $dateCount = 0;
            $answerCounterCount = 0;
            foreach ($parsed['units'] as $unit) {
                foreach ($unit['records'] as $record) {
                    $answerCount += $record['type'] === 'answer' ? 1 : 0;
                    $replyCount += $record['type'] === 'reply' ? 1 : 0;
                    $authorCount += isset($record['author_name']) ? 1 : 0;
                    $dateCount += isset($record['date']) ? 1 : 0;
                    $answerCounterCount += $record['type'] === 'answer' && array_key_exists('counter', $record) ? 1 : 0;
                }
            }
            $counts['files_processed']++;
            $counts['files_quarantined'] += $parsed['file_status'] === 'quarantined' ? 1 : 0;
            $counts['files_partial'] += $parsed['file_status'] === 'partial' ? 1 : 0;
            $counts['question_roots_validated'] += $questionCount;
            $counts['answers_associated'] += $answerCount;
            $counts['replies_associated'] += $replyCount;
            $counts['author_mappings_valid'] += $authorCount;
            $counts['date_mappings_valid'] += $dateCount;
            $counts['answer_like_baseline_candidates'] += $answerCounterCount;
            $counts['answer_counter_candidates_missing'] += max(0, $answerCount - $answerCounterCount);
            $counts['unassigned_regions'] += $parsed['unassigned_regions'];
            foreach ($parsed['issues'] as $issue) {
                $counts['answer_counter_conflicts'] += $issue['code'] === 'E_COUNTER_CONFLICT' ? 1 : 0;
                $issues[] = ['issue_id' => $this->opaqueIssue($fileId, $issue['issue_id']), 'code' => $issue['code']];
            }
            $manifestFiles[$fileId] = [
                'source_order' => $order + 1,
                'content_sha256' => $sha,
                'byte_size' => filesize($path),
                'status' => $status === 'new' ? $parsed['file_status'] : $status,
                'question_count' => $questionCount,
                'answer_count' => $answerCount,
                'reply_count' => $replyCount,
                'issue_ids' => array_values(array_map(fn (array $issue): string => $this->opaqueIssue($fileId, $issue['issue_id']), $parsed['issues'])),
            ];
        }
        ksort($manifestFiles, SORT_STRING);
        $manifest = [
            'format' => 1,
            'parser_version' => ImportProfile::VERSION,
            'profile_hash' => $profile->hash,
            'source_root_hash' => hash_hmac('sha256', str_replace('\\', '/', $source), $secret),
            'created_utc' => gmdate('c'),
            'counts' => $counts,
            'files' => $manifestFiles,
            'content_index' => $seenContent,
            'issues' => $issues,
        ];
        $this->writeManifest($state, $manifest);

        return ['status' => 'dry_run_complete', 'counts' => $counts, 'issues' => $issues];
    }

    private function files(string $root): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if ($entry->isLink()) {
                throw new ImportFormatException('E_SOURCE_LINK');
            }
            if ($entry->isFile() && strtolower($entry->getExtension()) === 'txt') {
                $resolved = realpath($entry->getPathname());
                if ($resolved === false || ! $this->inside($resolved, $root)) {
                    throw new ImportFormatException('E_SOURCE_BOUNDARY');
                }
                $files[] = $resolved;
            }
        }
        usort($files, fn (string $a, string $b): int => strcmp($this->relative($root, $a), $this->relative($root, $b)));

        return $files;
    }

    private function stateRoot(string $root): string
    {
        $normalized = str_replace('\\', '/', $root);
        $local = str_replace('\\', '/', (string) getenv('LOCALAPPDATA')).'/QuesviImportPrivate';
        if ($local === '/QuesviImportPrivate' || ! $this->inside($normalized, $local)) {
            throw new ImportFormatException('E_STATE_PRIVATE_ROOT');
        }
        if (! is_dir($root) && ! mkdir($root, 0700, true) && ! is_dir($root)) {
            throw new ImportFormatException('E_STATE_CREATE');
        }
        $resolved = realpath($root);
        if ($resolved === false) {
            throw new ImportFormatException('E_STATE_ROOT');
        }

        return $resolved;
    }

    private function secret(string $state): string
    {
        $path = $state.DIRECTORY_SEPARATOR.'source-id.key';
        if (! file_exists($path)) {
            if (file_put_contents($path, base64_encode(random_bytes(32)), LOCK_EX) === false) {
                throw new ImportFormatException('E_STATE_SECRET_WRITE');
            }
            @chmod($path, 0600);
        }
        $encoded = @file_get_contents($path);
        $secret = is_string($encoded) ? base64_decode(trim($encoded), true) : false;
        if (! is_string($secret) || strlen($secret) !== 32) {
            throw new ImportFormatException('E_STATE_SECRET');
        }

        return $secret;
    }

    private function previous(string $state): array
    {
        $path = $state.DIRECTORY_SEPARATOR.'latest-manifest.json';
        if (! is_file($path)) {
            return ['files' => [], 'content_index' => []];
        }
        $json = @file_get_contents($path);
        $data = is_string($json) ? json_decode($json, true) : null;

        return is_array($data) ? $data : ['files' => [], 'content_index' => []];
    }

    private function writeManifest(string $state, array $manifest): void
    {
        $encoded = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $attempt = $state.DIRECTORY_SEPARATOR.'manifest-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
        if (file_put_contents($attempt, $encoded, LOCK_EX) === false || file_put_contents($state.DIRECTORY_SEPARATOR.'latest-manifest.json', $encoded, LOCK_EX) === false) {
            throw new ImportFormatException('E_MANIFEST_WRITE');
        }
    }

    private function issue(array &$issues, string $fileId, string $code): void
    {
        $issues[] = ['issue_id' => $this->opaqueIssue($fileId, $code), 'code' => $code];
    }

    private function opaqueIssue(string $fileId, string $seed): string
    {
        return 'I-'.strtoupper(substr(hash('sha256', $fileId.'|'.$seed), 0, 16));
    }

    private function relative(string $root, string $path): string
    {
        return str_replace('\\', '/', substr($path, strlen(rtrim($root, '\\/')) + 1));
    }

    private function inside(string $path, string $root): bool
    {
        $path = strtolower(rtrim(str_replace('\\', '/', $path), '/'));
        $root = strtolower(rtrim(str_replace('\\', '/', $root), '/'));

        return $path === $root || str_starts_with($path, $root.'/');
    }
}
