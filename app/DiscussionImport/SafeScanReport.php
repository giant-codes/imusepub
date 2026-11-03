<?php

declare(strict_types=1);

namespace App\DiscussionImport;

/** Closed-vocabulary serializer for content-blind scanner output. */
final class SafeScanReport
{
    private const COUNTS = [
        'files_discovered', 'files_txt', 'files_processed', 'files_reused', 'files_held', 'files_quarantined',
        'files_unsupported', 'question_candidates', 'question_units_boundary_consistent', 'question_units_commit_validated',
        'question_units_source_validated', 'question_units_target_engine_pending', 'question_units_commit_ready',
        'question_units_held_by_validation',
        'answer_candidates', 'reply_candidates', 'authors_with_display_labels', 'authors_identity_unverified',
        'question_authors_unknown', 'question_authors_recognized', 'question_author_fields_ambiguous',
        'question_attribution_recognized', 'question_attribution_absent', 'question_attribution_recognition_unresolved',
        'answer_attribution_recognized', 'answer_attribution_absent', 'answer_attribution_recognition_unresolved',
        'reply_attribution_recognized', 'reply_attribution_absent', 'reply_attribution_recognition_unresolved',
        'calendar_dates_recognized', 'dates_missing_or_unknown', 'timestamps_timezone_unresolved',
        'question_dates_recognized', 'answer_dates_recognized', 'reply_dates_recognized',
        'answer_dates_recognition_unresolved', 'question_dates_unsupported',
        'answer_like_baseline_candidates', 'answer_counter_candidates_unassociated', 'counters_conflicting', 'reply_parents_unresolved',
        'reply_direct_answer_associations', 'answer_authors_bare', 'answer_authors_prefixed', 'answer_authors_malformed', 'unknown_metadata_regions',
        'unassigned_regions', 'source_changes', 'source_moves', 'source_removed', 'repeated_question_ids',
        'attachments_unassessed_files', 'already_imported_units', 'committed_units',
    ];

    private const ISSUES = [
        'E_FILE_TYPE_UNSUPPORTED', 'E_PREAMBLE_UNASSIGNED', 'E_FORMAT_PROVISIONAL', 'E_QUESTION_ID_REPEATED',
        'E_QUESTION_ID_REPEATED_IN_SOURCE', 'E_BOUNDARY_UNSUPPORTED', 'E_ANSWERS_MISSING', 'E_QUESTION_DATE_MISSING',
        'E_QUESTION_AUTHOR_UNRESOLVED', 'E_UNIT_UNASSIGNED_REGION', 'E_METADATA_UNKNOWN', 'E_METADATA_REPEATED',
        'E_QUESTION_AUTHOR_RECOGNITION_UNRESOLVED', 'E_QUESTION_AUTHOR_AMBIGUOUS', 'E_QUESTION_AUTHOR_VALUE_INVALID',
        'E_QUESTION_TITLE_TOO_LONG', 'E_QUESTION_BODY_TOO_LONG', 'E_ANSWER_BODY_TOO_LONG', 'E_REPLY_BODY_TOO_LONG', 'E_REPLY_BODY_MISSING',
        'E_PROVENANCE_INVALID', 'E_FILE_BOUNDARY_OR_COVERAGE_UNRESOLVED', 'E_QUESTION_CONTENT_SCOPE_UNRESOLVED',
        'E_UNIT_SOURCE_SPAN_UNASSIGNED', 'E_REPLY_RELATIONSHIP_UNRESOLVED', 'E_REPLY_DATE_UNRESOLVED', 'E_QUESTION_DATE_UNRESOLVED',
        'E_IMPORT_AUTHOR_LABEL_TOO_LONG', 'E_IMPORT_TARGET_NOT_LOCAL_MYSQL', 'E_IMPORT_SCHEMA_NOT_READY',
        'E_IMPORT_ELIGIBILITY_INVALID', 'E_IMPORT_SOURCE_CONFLICT', 'E_IMPORT_COUNTER_INVALID',
        'E_IMPORT_REPLY_PARENT_INVALID', 'E_IMPORT_AUTHOR_STATUS_INVALID', 'E_IMPORT_AUTHOR_WRITE',
        'E_IMPORT_REQUIRED_CONTENT', 'E_IMPORT_TRANSACTION_ROLLED_BACK', 'E_IMPORT_BATCH_IDENTITY', 'E_IMPORT_FILE_IDENTITY',
        'E_ANSWER_AUTHOR_UNRESOLVED', 'E_COUNTER_RANGE', 'E_COUNTER_UNREADABLE', 'E_HEADER_ATTRIBUTE_UNKNOWN',
        'E_COUNTER_CONFLICT', 'E_COUNTER_MAPPING_UNRESOLVED', 'E_ANSWER_DATE_MISSING', 'E_ANSWER_DATE_RECOGNITION_UNRESOLVED', 'E_REPLY_HEADER_UNRESOLVED',
        'E_REPLY_PARENT_UNRESOLVED', 'E_BODY_METADATA_UNRESOLVED', 'E_DATE_UNSUPPORTED', 'E_ANSWER_BODY_MISSING',
        'E_SOURCE_CHANGED', 'E_SOURCE_MOVE_OR_DISTINCT_DUPLICATE', 'E_SOURCE_REMOVED', 'E_FILE_COVERAGE_UNRESOLVED',
        'E_ANSWER_ID_REPEATED', 'E_ANSWER_HEADER_AMBIGUOUS', 'E_DATE_CONFLICT', 'E_ENCODING_UNSUPPORTED', 'E_ENCODING_NON_TEXT', 'E_QUESTION_LAYOUT_UNSUPPORTED',
    ];

    public static function encode(array $report): string
    {
        $status = $report['status'] ?? null;
        if (! in_array($status, ['dry_run_complete_held', 'interrupted_checkpoint'], true)) {
            throw new ImportFormatException('E_SAFE_REPORT_STATUS');
        }
        $counts = $report['counts'] ?? null;
        if (! is_array($counts)) {
            throw new ImportFormatException('E_SAFE_REPORT_COUNTS');
        }
        foreach ($counts as $key => $value) {
            if (! is_string($key) || ! in_array($key, self::COUNTS, true) || ! is_int($value) || $value < 0) {
                throw new ImportFormatException('E_SAFE_REPORT_COUNT');
            }
        }
        $safeCounts = [];
        foreach (self::COUNTS as $key) {
            $value = $counts[$key] ?? 0;
            if (! is_int($value) || $value < 0) {
                throw new ImportFormatException('E_SAFE_REPORT_COUNT');
            }
            $safeCounts[$key] = $value;
        }
        $issueCounts = $report['issue_code_counts'] ?? [];
        if (! is_array($issueCounts)) {
            throw new ImportFormatException('E_SAFE_REPORT_ISSUES');
        }
        $safeIssues = [];
        foreach ($issueCounts as $code => $value) {
            if (! is_string($code) || ! in_array($code, self::ISSUES, true) || ! is_int($value) || $value < 0) {
                throw new ImportFormatException('E_SAFE_REPORT_ISSUES');
            }
            $safeIssues[$code] = $value;
        }
        ksort($safeIssues);
        $terminal = $report['terminal_status_counts'] ?? [];
        if (! is_array($terminal) || array_diff(array_keys($terminal), ['held', 'quarantined', 'unsupported']) !== []) {
            throw new ImportFormatException('E_SAFE_REPORT_STATUS_COUNTS');
        }
        $safeTerminal = [];
        foreach (['held', 'quarantined', 'unsupported'] as $statusName) {
            $value = $terminal[$statusName] ?? 0;
            if (! is_int($value) || $value < 0) {
                throw new ImportFormatException('E_SAFE_REPORT_STATUS_COUNTS');
            }
            $safeTerminal[$statusName] = $value;
        }
        $encodings = $report['encoding_counts'] ?? [];
        $encodingNames = ['UTF-8', 'UTF-8-BOM', 'UTF-16LE', 'UTF-16BE', 'UTF-32LE', 'UTF-32BE', 'UNSUPPORTED', 'NON_TEXT',
            'PDF', 'ZIP', 'PNG', 'JPEG', 'GIF', 'MP4', 'OLE'];
        if (! is_array($encodings) || array_diff(array_keys($encodings), $encodingNames) !== []) {
            throw new ImportFormatException('E_SAFE_REPORT_ENCODINGS');
        }
        $safeEncodings = [];
        foreach ($encodingNames as $encoding) {
            $value = $encodings[$encoding] ?? 0;
            if (! is_int($value) || $value < 0) {
                throw new ImportFormatException('E_SAFE_REPORT_ENCODINGS');
            }
            $safeEncodings[$encoding] = $value;
        }
        $encodingStatuses = $report['encoding_status_counts'] ?? [];
        if (! is_array($encodingStatuses) || array_diff(array_keys($encodingStatuses), ['supported', 'unsupported', 'non_text']) !== []) {
            throw new ImportFormatException('E_SAFE_REPORT_ENCODING_STATUS');
        }
        $safeEncodingStatuses = [];
        foreach (['supported', 'unsupported', 'non_text'] as $encodingStatus) {
            $value = $encodingStatuses[$encodingStatus] ?? 0;
            if (! is_int($value) || $value < 0) {
                throw new ImportFormatException('E_SAFE_REPORT_ENCODING_STATUS');
            }
            $safeEncodingStatuses[$encodingStatus] = $value;
        }
        if (array_sum($safeEncodings) !== ($safeCounts['files_txt'] ?? 0)
            || array_sum($safeEncodingStatuses) !== ($safeCounts['files_txt'] ?? 0)) {
            throw new ImportFormatException('E_SAFE_REPORT_ENCODING_RECONCILIATION');
        }
        $profiles = $report['structural_profile_counts'] ?? [];
        if (! is_array($profiles)) {
            throw new ImportFormatException('E_SAFE_REPORT_PROFILE');
        }
        $separators = ['EM_DASH', 'EN_DASH', 'HYPHEN', 'COLON', 'MIDDLE_DOT', 'BULLET', 'PIPE'];
        $profileKeys = ['question_candidates', 'answer_header_candidates', 'answer_header_counter_candidates',
            'reply_header_candidates', 'unknown_field_candidates', 'opaque_nonblank_lines',
            'family_ANSWER_HEADER_TRIANGLE_COUNT', 'family_REPLY_HEADER_EM_DASH_PRIVATE_TEXT_DATE', 'family_APPROVED_METADATA_FIELD',
            'family_ANSWER_COUNTER_WITH_USER_MARKER', 'family_ANSWER_COUNTER_WITHOUT_USER_MARKER',
            'family_ANSWER_COUNTER_WITH_DATE_PATTERN', 'family_ANSWER_COUNTER_WITHOUT_DATE_PATTERN',
            'family_ANSWER_COUNTER_AUTHOR_AT_PREFIXED_DISPLAY_LABEL', 'family_ANSWER_COUNTER_AUTHOR_BARE_DISPLAY_LABEL',
            'family_ANSWER_COUNTER_AUTHOR_AT_PREFIXED_IDENTIFIER', 'family_ANSWER_COUNTER_AUTHOR_BARE_IDENTIFIER',
            'family_ANSWER_COUNTER_AUTHOR_MALFORMED_PREFIX', 'family_ANSWER_COUNTER_AUTHOR_NON_IDENTIFIER',
            'family_REPLY_HEADER_AUTHOR_AT_PREFIXED_DISPLAY_LABEL', 'family_REPLY_HEADER_AUTHOR_BARE_DISPLAY_LABEL',
            'family_REPLY_HEADER_AUTHOR_MALFORMED_PREFIX', 'family_REPLY_HEADER_AUTHOR_NON_IDENTIFIER',
            'date_Y-M-D', 'date_Y/M/D', 'date_D-MONTH-Y', 'date_MONTH-D-Y'];
        foreach (['ASKED_BY', 'QUESTION_AUTHOR', 'POSTED_BY', 'AUTHOR', 'USER', 'USERNAME'] as $authorLabel) {
            $profileKeys[] = 'family_QUESTION_AUTHOR_FIELD_'.$authorLabel;
        }
        foreach ($separators as $separator) {
            $profileKeys[] = 'family_QUESTION_'.$separator.'_PRIVATE_TEXT';
            $profileKeys[] = 'family_ANSWER_'.$separator.'_PRIVATE_HEADER';
        }
        foreach (['SPACE', 'TAB', 'NBSP', 'NARROW_NBSP'] as $spaceClass) {
            $profileKeys[] = 'whitespace_'.$spaceClass;
        }
        $safeProfiles = [];
        foreach ($profiles as $key => $value) {
            if (! is_string($key) || ! in_array($key, $profileKeys, true) || ! is_int($value) || $value < 0) {
                throw new ImportFormatException('E_SAFE_REPORT_PROFILE');
            }
            $safeProfiles[$key] = $value;
        }
        ksort($safeProfiles);
        $encodingIds = $report['unsupported_encoding_file_ids'] ?? [];
        if (! is_array($encodingIds) || count($encodingIds) > ($safeCounts['files_discovered'] ?? 0)) {
            throw new ImportFormatException('E_SAFE_REPORT_ENCODING_IDS');
        }
        foreach ($encodingIds as $encodingId) {
            if (! is_string($encodingId) || preg_match('/^F-[a-f0-9]{24}$/D', $encodingId) !== 1) {
                throw new ImportFormatException('E_SAFE_REPORT_ENCODING_IDS');
            }
        }
        if (count(array_unique($encodingIds)) !== count($encodingIds)) {
            throw new ImportFormatException('E_SAFE_REPORT_ENCODING_IDS');
        }
        if (count($encodingIds) !== ($safeEncodingStatuses['unsupported'] ?? 0)) {
            throw new ImportFormatException('E_SAFE_REPORT_ENCODING_IDS');
        }
        $reconciled = ($report['terminal_status_reconciled'] ?? false) === true;
        if (($status === 'dry_run_complete_held' && (! $reconciled || array_sum($safeTerminal) !== ($safeCounts['files_discovered'] ?? 0)))
            || ($status === 'interrupted_checkpoint' && array_sum($safeTerminal) > ($safeCounts['files_discovered'] ?? 0))) {
            throw new ImportFormatException('E_SAFE_REPORT_RECONCILIATION');
        }

        return json_encode([
            'status' => $status,
            'parser' => ProvisionalTextParser::VERSION,
            'counts' => $safeCounts,
            'terminal_status_counts' => $safeTerminal,
            'encoding_counts' => $safeEncodings,
            'encoding_status_counts' => $safeEncodingStatuses,
            'structural_profile_counts' => $safeProfiles,
            'unsupported_encoding_file_ids' => array_values($encodingIds),
            'terminal_status_reconciled' => $reconciled,
            'issue_code_counts' => $safeIssues,
            'source_integrity_verified' => ($report['source_integrity_verified'] ?? false) === true,
            'database_access' => false,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
