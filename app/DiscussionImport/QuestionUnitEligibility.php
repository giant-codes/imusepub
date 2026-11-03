<?php

declare(strict_types=1);

namespace App\DiscussionImport;

/** Deterministic per-question gate. It never treats attribution uncertainty as a structural failure. */
final class QuestionUnitEligibility
{
    public const VERSION = '1.1.0';
    public const SCHEMA_VERSION = '2026_10_30_001000';

    public static function schemaFingerprint(): string
    {
        $root = dirname(__DIR__, 2).'/database/migrations/';
        return hash('sha256', hash_file('sha256', $root.'2026_10_30_000000_add_private_discussion_import_support.php')
            .'|'.hash_file('sha256', $root.'2026_10_30_001000_complete_historical_discussion_import.php'));
    }

    private const BLOCKING_UNIT_ISSUES = [
        'E_BOUNDARY_UNSUPPORTED', 'E_ANSWER_ID_REPEATED', 'E_ANSWERS_MISSING', 'E_QUESTION_DATE_MISSING',
        'E_DATE_UNSUPPORTED', 'E_METADATA_UNKNOWN', 'E_METADATA_REPEATED', 'E_UNIT_UNASSIGNED_REGION',
        'E_ANSWER_DATE_RECOGNITION_UNRESOLVED', 'E_COUNTER_RANGE', 'E_COUNTER_UNREADABLE',
        'E_HEADER_ATTRIBUTE_UNKNOWN', 'E_COUNTER_CONFLICT', 'E_ANSWER_HEADER_AMBIGUOUS',
        'E_ANSWER_BODY_MISSING', 'E_DATE_CONFLICT', 'E_REPLY_HEADER_UNRESOLVED', 'E_BODY_METADATA_UNRESOLVED',
        'E_QUESTION_CONTENT_SCOPE_UNRESOLVED',
    ];

    public function evaluate(array $unit, array $fileAnalysis, string $sourceKey, string $sourceHash, int $occurrence, string $profileHash): array
    {
        $reasons = [];
        $notEvaluated = [];
        if (preg_match('/^[a-f0-9]{64}$/D', $sourceKey) !== 1 || preg_match('/^[a-f0-9]{64}$/D', $sourceHash) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $profileHash) !== 1 || $occurrence < 1) {
            $reasons[] = 'E_PROVENANCE_INVALID';
        }
        if (($fileAnalysis['file_status'] ?? null) !== 'held' || ($fileAnalysis['unassigned_regions'] ?? 0) > 0
            || ($fileAnalysis['outside'] ?? []) !== []) {
            $reasons[] = 'E_FILE_BOUNDARY_OR_COVERAGE_UNRESOLVED';
        }
        if (($unit['answers'] ?? []) === []) {
            $reasons[] = 'E_ANSWERS_MISSING';
        }
        if (trim((string) ($unit['question_title_source'] ?? '')) === ''
            || trim((string) ($unit['question_body_source'] ?? '')) === '') {
            $reasons[] = 'E_QUESTION_CONTENT_SCOPE_UNRESOLVED';
            $notEvaluated = ['E_QUESTION_TITLE_TOO_LONG', 'E_QUESTION_BODY_TOO_LONG'];
        }
        if (($unit['source_span_coverage_verified'] ?? false) !== true
            || ! is_array($unit['source_byte_span'] ?? null)
            || ! is_int($unit['source_byte_span']['start'] ?? null)
            || ! is_int($unit['source_byte_span']['end'] ?? null)
            || $unit['source_byte_span']['start'] < 0
            || $unit['source_byte_span']['end'] <= $unit['source_byte_span']['start']) {
            $reasons[] = 'E_UNIT_SOURCE_SPAN_UNASSIGNED';
        }
        if (mb_strlen((string) ($unit['question_title_source'] ?? ''), 'UTF-8') > 180) {
            $reasons[] = 'E_QUESTION_TITLE_TOO_LONG';
        }
        if (mb_strlen((string) ($unit['question_body_source'] ?? ''), 'UTF-8') > 15000) {
            $reasons[] = 'E_QUESTION_BODY_TOO_LONG';
        }
        if (mb_strlen((string) ($unit['question_author_source'] ?? ''), 'UTF-8') > 255) {
            $reasons[] = 'E_IMPORT_AUTHOR_LABEL_TOO_LONG';
        }
        foreach (array_unique($unit['issues'] ?? []) as $issue) {
            if (in_array($issue, self::BLOCKING_UNIT_ISSUES, true)) {
                $reasons[] = $issue;
            }
        }
        foreach ($unit['unassigned'] ?? [] as $_) {
            $reasons[] = 'E_UNIT_SOURCE_SPAN_UNASSIGNED';
        }
        foreach ($unit['answers'] ?? [] as $answer) {
            foreach (array_unique($answer['issues'] ?? []) as $issue) {
                if (in_array($issue, self::BLOCKING_UNIT_ISSUES, true)) {
                    $reasons[] = $issue;
                }
            }
            if (trim((string) ($answer['body'] ?? '')) === '') {
                $reasons[] = 'E_ANSWER_BODY_MISSING';
            }
            if (mb_strlen((string) ($answer['body'] ?? ''), 'UTF-8') > 15000) {
                $reasons[] = 'E_ANSWER_BODY_TOO_LONG';
            }
            if (mb_strlen((string) ($answer['source_author'] ?? ''), 'UTF-8') > 255) {
                $reasons[] = 'E_IMPORT_AUTHOR_LABEL_TOO_LONG';
            }
            foreach ($answer['replies'] ?? [] as $reply) {
                if (trim((string) ($reply['body'] ?? '')) === '') { $reasons[] = 'E_REPLY_BODY_MISSING'; }
                if (($reply['answer_source_id'] ?? null) !== ($answer['source_id'] ?? null)
                    || ($reply['parent_reply_id'] ?? null) !== null
                    || ($reply['parent_status'] ?? null) !== 'direct_answer') {
                    $reasons[] = 'E_REPLY_RELATIONSHIP_UNRESOLVED';
                }
                if (($reply['date']['status'] ?? null) !== 'calendar_valid') {
                    $reasons[] = 'E_REPLY_DATE_UNRESOLVED';
                }
                if (mb_strlen((string) ($reply['body'] ?? ''), 'UTF-8') > 4000) {
                    $reasons[] = 'E_REPLY_BODY_TOO_LONG';
                }
                if (mb_strlen((string) ($reply['source_author'] ?? ''), 'UTF-8') > 255) {
                    $reasons[] = 'E_IMPORT_AUTHOR_LABEL_TOO_LONG';
                }
            }
            if (($answer['date']['status'] ?? null) !== 'calendar_valid') {
                $reasons[] = 'E_ANSWER_DATE_RECOGNITION_UNRESOLVED';
            }
            if (count($answer['counters'] ?? []) > 1) {
                $reasons[] = 'E_COUNTER_CONFLICT';
            }
        }
        if (($unit['question_date']['status'] ?? null) !== 'calendar_valid') {
            $reasons[] = 'E_QUESTION_DATE_UNRESOLVED';
        }
        if (($unit['answers'] ?? []) === []) {
            $notEvaluated = array_merge($notEvaluated, ['E_ANSWER_DATE_RECOGNITION_UNRESOLVED', 'E_COUNTER_RANGE',
                'E_COUNTER_CONFLICT', 'E_REPLY_RELATIONSHIP_UNRESOLVED', 'E_REPLY_DATE_UNRESOLVED', 'E_REPLY_BODY_MISSING']);
        }
        $reasons = array_values(array_unique($reasons));
        sort($reasons, SORT_STRING);
        $locator = (string) ($unit['line'] ?? 0).':'.(string) ($unit['source_id'] ?? '');
        $fingerprint = hash('sha256', json_encode($unit, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $identity = hash('sha256', $sourceKey.'|'.$occurrence.'|'.$locator);

        $replyAuthors = [];
        foreach ($unit['answers'] ?? [] as $answer) {
            foreach ($answer['replies'] ?? [] as $reply) {
                $replyAuthors[] = $reply['author_attribution_status'] ?? 'recognition_unresolved';
            }
        }

        return [
            'eligibility_version' => self::VERSION,
            'source_record_key' => $identity,
            'source_key' => $sourceKey,
            'source_sha256' => $sourceHash,
            'unit_locator_hash' => hash('sha256', $locator),
            'unit_fingerprint' => $fingerprint,
            'parser_version' => ProvisionalTextParser::VERSION,
            'profile_version' => ImportProfile::VERSION,
            'profile_hash' => $profileHash,
            'schema_version' => self::SCHEMA_VERSION,
            'schema_fingerprint' => self::schemaFingerprint(),
            'schema_migrations' => ['2026_10_30_000000_add_private_discussion_import_support',
                '2026_10_30_001000_complete_historical_discussion_import'],
            'status' => $reasons === [] ? 'source_validated' : 'held',
            'source_state' => $reasons === [] ? 'SOURCE_VALIDATED' : 'HELD',
            'target_state' => 'NOT_EVALUATED_OFFLINE',
            'commit_state' => $reasons === [] ? 'TARGET_PENDING' : 'SOURCE_HELD',
            'reasons' => $reasons,
            'not_evaluated_checks' => array_values(array_unique($notEvaluated)),
            'record_counts' => [
                'questions' => 1,
                'answers' => count($unit['answers'] ?? []),
                'replies' => array_sum(array_map(static fn (array $answer): int => count($answer['replies'] ?? []), $unit['answers'] ?? [])),
                'baselines' => array_sum(array_map(static fn (array $answer): int => count($answer['counters'] ?? []), $unit['answers'] ?? [])),
            ],
            'author_attribution' => [
                'question' => $unit['question_author_attribution_status'] ?? 'recognition_unresolved',
                'answers' => array_count_values(array_map(static fn (array $answer): string => $answer['author_attribution_status'] ?? 'recognition_unresolved', $unit['answers'] ?? [])),
                'replies' => array_count_values($replyAuthors),
            ],
        ];
    }
}
