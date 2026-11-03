<?php

declare(strict_types=1);

/**
 * Offline structural check for the dark web discussion series in docs/darknet-discussions.
 *
 * Uses the application's own provisional parser, without booting Laravel and without
 * touching the database. Prints one line per answer and fails on blocking unit issues.
 *
 * Usage:  C:/xampp/php/php.exe tools/verify-darknet-discussions.php [pattern]
 *
 * This is a review aid only. It is not the source gate and does not write anything.
 */

require __DIR__.'/../vendor/autoload.php';

use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;

const BLOCKING = [
    'E_BOUNDARY_UNSUPPORTED', 'E_ANSWER_ID_REPEATED', 'E_ANSWERS_MISSING', 'E_QUESTION_DATE_MISSING',
    'E_DATE_UNSUPPORTED', 'E_METADATA_UNKNOWN', 'E_METADATA_REPEATED', 'E_UNIT_UNASSIGNED_REGION',
    'E_ANSWER_DATE_RECOGNITION_UNRESOLVED', 'E_COUNTER_RANGE', 'E_COUNTER_UNREADABLE',
    'E_HEADER_ATTRIBUTE_UNKNOWN', 'E_COUNTER_CONFLICT', 'E_ANSWER_HEADER_AMBIGUOUS',
    'E_ANSWER_BODY_MISSING', 'E_DATE_CONFLICT', 'E_REPLY_HEADER_UNRESOLVED', 'E_BODY_METADATA_UNRESOLVED',
    'E_QUESTION_CONTENT_SCOPE_UNRESOLVED',
];

$pattern = $argv[1] ?? 'unit-*.txt';
$root = dirname(__DIR__).'/docs/darknet-discussions';
$files = glob($root.'/'.$pattern) ?: [];
sort($files);
if ($files === []) {
    fwrite(STDERR, "No files matched {$root}/{$pattern}\n");
    exit(2);
}

$parser = new ProvisionalTextParser();
$profile = ImportProfile::fromJson(
    file_get_contents(dirname(__DIR__).'/docs/discussion-import/local-structural-import-profile.json') ?: '{}'
);
$gate = new QuestionUnitEligibility();
$failed = 0;
$totals = ['questions' => 0, 'answers' => 0, 'replies' => 0, 'baselines' => 0];

foreach ($files as $file) {
    $name = basename($file);
    $bytes = file_get_contents($file);
    $result = $parser->parse($bytes === false ? '' : $bytes);
    $issues = $result['issues'];

    $unitAnswers = $argsPerAnswer = $argsPerQuestion = 0;
    $replyCounts = [];
    $answerLines = [];
    $dates = [];
    foreach ($result['units'] as $unit) {
        $totals['questions']++;
        if (($unit['question_date']['calendar'] ?? null) !== null) {
            $dates[] = $unit['question_date']['calendar'];
        }
        foreach ($unit['answers'] as $answer) {
            $totals['answers']++;
            $totals['replies'] += count($answer['replies']);
            $totals['baselines'] += count($answer['counters']);
            $replyCounts[] = count($answer['replies']);
            foreach ($answer['issues'] as $issue) {
                $issues[] = $issue;
            }
            $answerDate = $answer['date']['calendar'] ?? null;
            if ($answerDate !== null) {
                $dates[] = $answerDate;
            }
            $earliestReply = null;
            foreach ($answer['replies'] as $reply) {
                $replyDate = $reply['date']['calendar'] ?? null;
                if ($replyDate === null) {
                    continue;
                }
                $dates[] = $replyDate;
                if ($earliestReply === null || $replyDate < $earliestReply) {
                    $earliestReply = $replyDate;
                }
            }
            if ($answerDate !== null && $earliestReply !== null && $earliestReply < $answerDate) {
                $issues[] = 'REPLY_BEFORE_ANSWER';
            }
            $answerLines[] = sprintf('    A%02d %s replies=%d',
                count($answerLines) + 1, $answerDate ?? 'no-date', count($answer['replies']));
        }
        foreach ($unit['issues'] as $issue) {
            $issues[] = $issue;
        }
        if (($unit['question_date']['status'] ?? '') !== 'calendar_valid') {
            $issues[] = 'E_QUESTION_DATE_UNRESOLVED';
        }
        if (($unit['question_title_source'] ?? '') === '' || ($unit['question_body_source'] ?? '') === '') {
            $issues[] = 'E_QUESTION_CONTENT_SCOPE_UNRESOLVED';
        }
        if (($unit['source_span_coverage_verified'] ?? false) !== true) {
            $issues[] = 'E_UNIT_SOURCE_SPAN_UNASSIGNED';
        }
        $unitAnswers += count($unit['answers']);
        $argsPerQuestion++;
    }

    $dateRange = null;
    if ($dates !== []) {
        sort($dates);
        $dateRange = [$dates[0], $dates[count($dates) - 1], count($dates)];
        if (array_filter($dates, static fn (string $d): bool => $d < '2015-01-01' || $d > '2026-12-31') !== []) {
            $issues[] = 'DATE_OUTSIDE_SERIES_RANGE';
        }
    }

    $issues = array_values(array_unique($issues));
    $blocking = array_values(array_intersect($issues, BLOCKING));
    if ($result['file_status'] !== 'held' || $result['unassigned_regions'] > 0 || $result['outside'] !== []) {
        $blocking[] = 'E_FILE_BOUNDARY_OR_COVERAGE_UNRESOLVED';
    }
    $blocking = array_values(array_unique($blocking));

    printf("%s\n", $name);
    printf("  file_status=%s units=%d answers=%d replies=%d baselines=%d\n",
        $result['file_status'], count($result['units']), $unitAnswers, array_sum($replyCounts), $totals['baselines']);
    if ($replyCounts !== []) {
        printf("  replies per answer: min=%d max=%d total=%d\n", min($replyCounts), max($replyCounts), array_sum($replyCounts));
    }
    foreach ($answerLines as $line) {
        fwrite(STDOUT, $line."\n");
    }
    if ($dateRange !== null) {
        printf("  date range: %s to %s (%d dates, all inside 2015-2026 when no DATE_OUTSIDE issue)\n",
            $dateRange[0], $dateRange[1], $dateRange[2]);
    }
    printf("  issues=%s\n", $issues === [] ? 'none' : implode(',', $issues));
    foreach ($result['units'] as $unit) {
        $verdict = $gate->evaluate($unit, $result, hash('sha256', $name), hash('sha256', (string) $bytes), 1, $profile->hash);
        printf("  source_gate=%s reasons=%s\n", $verdict['status'],
            $verdict['reasons'] === [] ? 'none' : implode(',', $verdict['reasons']));
        printf("  would_record questions=%d answers=%d replies=%d baselines=%d\n",
            $verdict['record_counts']['questions'], $verdict['record_counts']['answers'],
            $verdict['record_counts']['replies'], $verdict['record_counts']['baselines']);
        if ($verdict['status'] !== 'source_validated') {
            $blocking[] = 'SOURCE_GATE_HELD';
        }
    }
    $blocking = array_values(array_unique($blocking));
    printf("  blocking=%s\n", $blocking === [] ? 'none' : implode(',', $blocking));
    if ($blocking !== []) {
        $failed++;
    }
}

printf("\nTOTAL questions=%d answers=%d replies=%d baselines=%d files_failed=%d\n",
    $totals['questions'], $totals['answers'], $totals['replies'], $totals['baselines'], $failed);

exit($failed === 0 ? 0 : 1);
