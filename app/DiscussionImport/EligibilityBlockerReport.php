<?php

declare(strict_types=1);

namespace App\DiscussionImport;

/** Accepts private unit results, emits only fixed rule names and aggregate integers. */
final class EligibilityBlockerReport
{
    public const RULES = [
        'E_PROVENANCE_INVALID' => ['provenance_identity', 'unit'],
        'E_FILE_BOUNDARY_OR_COVERAGE_UNRESOLVED' => ['file_boundary_or_coverage', 'file_propagated'],
        'E_ANSWERS_MISSING' => ['complete_answer_collection', 'unit'],
        'E_QUESTION_CONTENT_SCOPE_UNRESOLVED' => ['question_content_assignment', 'unit'],
        'E_UNIT_SOURCE_SPAN_UNASSIGNED' => ['exact_source_coverage', 'unit'],
        'E_QUESTION_TITLE_TOO_LONG' => ['question_title_capacity', 'unit'],
        'E_QUESTION_BODY_TOO_LONG' => ['question_body_capacity', 'unit'],
        'E_IMPORT_AUTHOR_LABEL_TOO_LONG' => ['historical_label_capacity', 'unit'],
        'E_BOUNDARY_UNSUPPORTED' => ['supported_boundaries', 'unit'],
        'E_ANSWER_ID_REPEATED' => ['answer_reference_identity', 'unit'],
        'E_QUESTION_DATE_MISSING' => ['question_date_present', 'unit'],
        'E_DATE_UNSUPPORTED' => ['question_date_recognized', 'unit'],
        'E_METADATA_UNKNOWN' => ['question_metadata_classified', 'unit'],
        'E_METADATA_REPEATED' => ['question_metadata_consistent', 'unit'],
        'E_UNIT_UNASSIGNED_REGION' => ['all_content_assigned', 'unit'],
        'E_ANSWER_DATE_RECOGNITION_UNRESOLVED' => ['answer_dates_recognized', 'unit'],
        'E_COUNTER_RANGE' => ['counter_storage_range', 'unit'],
        'E_COUNTER_UNREADABLE' => ['header_counter_recognized', 'unit'],
        'E_HEADER_ATTRIBUTE_UNKNOWN' => ['answer_header_fields_classified', 'unit'],
        'E_COUNTER_CONFLICT' => ['one_counter_per_answer', 'unit'],
        'E_ANSWER_HEADER_AMBIGUOUS' => ['answer_header_boundary_proven', 'unit'],
        'E_ANSWER_BODY_MISSING' => ['answer_body_present', 'unit'],
        'E_DATE_CONFLICT' => ['one_date_per_answer', 'unit'],
        'E_REPLY_HEADER_UNRESOLVED' => ['reply_header_boundary_proven', 'unit'],
        'E_BODY_METADATA_UNRESOLVED' => ['body_field_ownership_proven', 'unit'],
        'E_ANSWER_BODY_TOO_LONG' => ['answer_body_capacity', 'unit'],
        'E_REPLY_RELATIONSHIP_UNRESOLVED' => ['direct_reply_ownership', 'unit'],
        'E_REPLY_DATE_UNRESOLVED' => ['reply_dates_recognized', 'unit'],
        'E_REPLY_BODY_TOO_LONG' => ['reply_body_capacity', 'unit'],
        'E_REPLY_BODY_MISSING' => ['reply_body_present', 'unit'],
        'E_QUESTION_DATE_UNRESOLVED' => ['question_date_recognized', 'unit'],
    ];

    public function aggregate(array $units): array
    {
        $rows = [];
        foreach (self::RULES as $code => [$rule, $scope]) {
            $rows[$code] = ['code' => $code, 'rule' => $rule, 'scope' => $scope,
                'distinct_units' => 0, 'affected_files' => 0, 'sole_blocker_units' => 0];
        }
        $fileSets = []; $combinations = []; $validated = 0; $files = []; $unevaluated = [];
        $totals = ['questions'=>0,'answers'=>0,'replies'=>0,'baselines'=>0];
        $attribution = ['recognized'=>0,'absent'=>0,'recognition_unresolved'=>0];
        foreach ($units as $unit) {
            $file = $unit['source_key'] ?? null;
            if (! is_string($file) || preg_match('/^[a-f0-9]{64}$/D', $file) !== 1) {
                throw new ImportFormatException('E_BLOCKER_REPORT_INPUT');
            }
            $files[$file] = true;
            $reasons = array_values(array_unique($unit['reasons'] ?? [])); sort($reasons, SORT_STRING);
            foreach ($reasons as $code) {
                if (! is_string($code) || ! isset($rows[$code])) { throw new ImportFormatException('E_BLOCKER_REPORT_CODE'); }
                $rows[$code]['distinct_units']++; $fileSets[$code][$file] = true;
                if (count($reasons) === 1) { $rows[$code]['sole_blocker_units']++; }
            }
            if ($reasons === []) {
                $validated++;
                foreach ($totals as $name => $_) { $totals[$name] += (int) ($unit['record_counts'][$name] ?? 0); }
                $qstatus = $unit['author_attribution']['question'] ?? 'recognition_unresolved';
                if (! array_key_exists($qstatus, $attribution)) { throw new ImportFormatException('E_BLOCKER_REPORT_INPUT'); }
                $attribution[$qstatus]++;
                foreach (['answers','replies'] as $role) foreach ($unit['author_attribution'][$role] ?? [] as $status=>$count) {
                    if (! array_key_exists($status,$attribution) || ! is_int($count) || $count<0) { throw new ImportFormatException('E_BLOCKER_REPORT_INPUT'); }
                    $attribution[$status]+=$count;
                }
            }
            else { $combo = implode('|', $reasons); $combinations[$combo] = ($combinations[$combo] ?? 0) + 1; }
            foreach ($unit['not_evaluated_checks'] ?? [] as $code) {
                if (! isset($rows[$code])) { throw new ImportFormatException('E_BLOCKER_REPORT_CODE'); }
                $unevaluated[$code] = ($unevaluated[$code] ?? 0) + 1;
            }
        }
        foreach ($rows as $code => &$row) { $row['affected_files'] = count($fileSets[$code] ?? []); }
        unset($row); arsort($combinations, SORT_NUMERIC);
        $combinationRows = [];
        foreach ($combinations as $combo => $count) { $combinationRows[] = ['codes' => explode('|', $combo), 'distinct_units' => $count]; }
        return ['units' => count($units), 'files_with_units' => count($files), 'source_validated' => $validated,
            'held' => count($units) - $validated, 'rows' => array_values($rows),
            'common_combinations' => array_slice($combinationRows, 0, 15),
            'universal_codes' => array_keys(array_filter($rows, static fn (array $r): bool => $r['distinct_units'] === count($units) && count($units) > 0)),
            'source_validated_record_totals' => $totals, 'source_validated_attribution_records' => $attribution,
            'not_evaluated_checks' => $unevaluated];
    }
}
