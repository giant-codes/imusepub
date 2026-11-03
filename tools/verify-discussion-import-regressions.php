<?php

declare(strict_types=1);

use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;

// Composer autoload only: no application, database, logger, cache, or listener boot.
require dirname(__DIR__).'/vendor/autoload.php';

ini_set('display_errors', '0');
ini_set('log_errors', '0');
set_error_handler(static function (): never {
    throw new RuntimeException('E_SYNTHETIC_WARNING');
});

$checks = 0;
$assert = static function (bool $condition) use (&$checks): void {
    if (! $condition) {
        throw new RuntimeException('E_SYNTHETIC_ASSERTION');
    }
    $checks++;
};

$parse = static fn (string $bytes): array => (new ProvisionalTextParser())->parse($bytes);
$eligibility = static function (string $bytes, array $analysis, int $index = 0): array {
    return (new QuestionUnitEligibility())->evaluate($analysis['units'][$index], $analysis,
        str_repeat('a', 64), hash('sha256', $bytes), $index + 1, str_repeat('b', 64));
};
$question = static function (string $number, string $title, string $answerHeader, string $body = 'Fabricated answer body.'): string {
    return 'QUESTION '.$number.' — '.$title."\nAsked: 2025-02-01\n".$answerHeader."\n".$body."\n";
};

try {
    // A terminal UTF-8 continuation byte is not a whitespace character.
    $first = $question('9001', 'Fabricated title Ā', 'Answer 1 — @synthetic — ▲ 3 — 2025-02-02');
    $second = $question('9002', 'Another fabricated title ï', 'Answer 1 — @synthetic_two — ▲ 4 — 2025-02-02');
    $utf8 = $first.$second;
    $utf8Analysis = $parse($utf8);
    $assert(count($utf8Analysis['units']) === 2);
    $assert($utf8Analysis['units'][0]['question_title_source'] === 'Fabricated title Ā');
    $assert($utf8Analysis['units'][1]['question_title_source'] === 'Another fabricated title ï');
    foreach ($utf8Analysis['units'] as $index => $unit) {
        $assert($unit['source_span_coverage_verified'] === true);
        $assert($eligibility($utf8, $utf8Analysis, $index)['status'] === 'source_validated');
    }
    $assert($utf8Analysis['units'][0]['source_byte_span']['start'] === 0);
    $assert($utf8Analysis['units'][0]['source_byte_span']['end'] === $utf8Analysis['units'][1]['source_byte_span']['start']);
    $assert($utf8Analysis['units'][1]['source_byte_span']['end'] === strlen($utf8));

    $utf16 = "\xFF\xFE".iconv('UTF-8', 'UTF-16LE', str_replace("\n", "\r\n", $utf8));
    $utf16Analysis = $parse($utf16);
    $assert(count($utf16Analysis['units']) === 2);
    $assert($utf16Analysis['encoding'] === 'UTF-16LE');
    $assert($utf16Analysis['round_trip_verified'] === true);
    foreach ($utf16Analysis['units'] as $index => $unit) {
        $assert($unit['source_span_coverage_verified'] === true);
        $assert($eligibility($utf16, $utf16Analysis, $index)['status'] === 'source_validated');
    }
    $assert($utf16Analysis['units'][0]['source_byte_span']['start'] === 0);
    $assert($utf16Analysis['units'][0]['source_byte_span']['end'] === $utf16Analysis['units'][1]['source_byte_span']['start']);
    $assert($utf16Analysis['units'][1]['source_byte_span']['end'] === strlen($utf16));

    // Explicitly bounded counter/date positions establish an answer even when author is absent.
    $absent = $question('9003', 'Fabricated absent-author question?', 'Answer 1 — ▲ 3 — 2025-02-02');
    $absentAnalysis = $parse($absent);
    $assert(count($absentAnalysis['units'][0]['answers']) === 1);
    $absentAnswer = $absentAnalysis['units'][0]['answers'][0];
    $assert($absentAnswer['author_attribution_status'] === 'absent');
    $assert($absentAnswer['display_author'] === '@unknown');
    $assert($absentAnswer['source_author'] === null);
    $assert(count($absentAnswer['counters']) === 1 && $absentAnswer['date']['status'] === 'calendar_valid');
    $assert($eligibility($absent, $absentAnalysis)['status'] === 'source_validated');

    // Colons inside an already-established body do not create metadata ownership.
    $colon = "QUESTION 9004 — Fabricated colon question?\nAsked: 2025-02-01\n"
        ."First fabricated context sentence.\nNote: second fabricated context sentence.\n"
        ."Answer 1 — @synthetic — ▲ 3 — 2025-02-02\nFirst fabricated answer sentence.\n"
        ."Note: second fabricated answer sentence.\n"
        ."@synthetic_reply — First fabricated reply sentence. — 2025-02-03\n"
        ."Note: second fabricated reply sentence.\n";
    $colonAnalysis = $parse($colon);
    $colonUnit = $colonAnalysis['units'][0];
    $assert(str_contains($colonUnit['question_body_source'], 'Note: second fabricated context sentence.'));
    $assert(str_contains($colonUnit['answers'][0]['body'], 'Note: second fabricated answer sentence.'));
    $assert(str_contains($colonUnit['answers'][0]['replies'][0]['body'], 'Note: second fabricated reply sentence.'));
    $assert($colonUnit['answers'][0]['replies'][0]['parent_status'] === 'direct_answer');
    $assert($colonUnit['answers'][0]['replies'][0]['parent_reply_id'] === null);
    $assert(! in_array('E_BODY_METADATA_UNRESOLVED', $colonUnit['issues'], true));
    $assert($eligibility($colon, $colonAnalysis)['status'] === 'source_validated');

    $emptyReply = $question('9005', 'Fabricated empty-reply question?', 'Answer 1 — @synthetic — ▲ 3 — 2025-02-02')
        ."@synthetic_reply — 2025-02-03\n";
    $emptyReplyAnalysis = $parse($emptyReply);
    $assert(count($emptyReplyAnalysis['units'][0]['answers'][0]['replies']) === 1);
    $assert($eligibility($emptyReply, $emptyReplyAnalysis)['status'] === 'held');

    // Database character limits must not become shorter byte limits for Unicode labels.
    $unicodeLabel = str_repeat('É', 130);
    $unicodeAuthor = $question('9006', 'Fabricated Unicode-author question?', 'Answer 1 — '.$unicodeLabel.' — ▲ 3 — 2025-02-02');
    $unicodeAuthorAnalysis = $parse($unicodeAuthor);
    $unicodeAnswer = $unicodeAuthorAnalysis['units'][0]['answers'][0];
    $assert(mb_strlen($unicodeLabel, 'UTF-8') <= 255 && strlen($unicodeLabel) > 256);
    $assert($unicodeAnswer['author_attribution_status'] === 'recognized');
    $assert($unicodeAnswer['source_author'] === $unicodeLabel);
    $assert($unicodeAnswer['display_author'] === '@'.$unicodeLabel);
    $assert($eligibility($unicodeAuthor, $unicodeAuthorAnalysis)['status'] === 'source_validated');

    // Retain ambiguity and required-source-value holds.
    $ambiguous = $question('9007', 'Fabricated ambiguous-boundary question?', 'Answer 1 — @synthetic — ▲ 3 — 2025-02-02')
        ."Answer 2 — A fabricated heading without author, counter, or date evidence.\n";
    $ambiguousAnalysis = $parse($ambiguous);
    $assert(in_array('E_ANSWER_HEADER_AMBIGUOUS', $ambiguousAnalysis['units'][0]['issues'], true));
    $assert($eligibility($ambiguous, $ambiguousAnalysis)['status'] === 'held');

    $missingDate = $question('9008', 'Fabricated missing-date question?', 'Answer 1 — @synthetic — ▲ 3',
        'Fabricated body mentions 2025-02-02; this does not supply a header date.');
    $missingDateAnalysis = $parse($missingDate);
    $assert($missingDateAnalysis['units'][0]['answers'][0]['date'] === null);
    $assert($eligibility($missingDate, $missingDateAnalysis)['status'] === 'held');

    // The owner-confirmed H1 is visible question text; the boundary suffix stays private.
    $h1 = "QUESTION 9010 — fabricated-private-boundary\nH1: Fabricated visible question?\n"
        ."Asked: 2025-02-01\nAnswer 1 — @synthetic — ▲ 3 — 2025-02-02\nFabricated answer body.\n";
    $h1Analysis = $parse($h1);
    $h1Unit = $h1Analysis['units'][0];
    $assert($h1Unit['question_title_source'] === 'Fabricated visible question?');
    $assert($h1Unit['question_body_source'] === 'Fabricated visible question?');
    $assert($h1Unit['boundary_label_source'] === 'fabricated-private-boundary');
    $assert($h1Unit['metadata']['H1'][0]['raw'] === 'Fabricated visible question?');
    $assert($eligibility($h1, $h1Analysis)['status'] === 'source_validated');

    // An anchored metadata prelude can retain bounded unfamiliar fields privately.
    $privateFieldLine = 'Fixture category: invented-value';
    $ancillary = "QUESTION 9011 — fabricated-private-boundary\nH1: Fabricated metadata question?\n"
        .$privateFieldLine."\nAsked: 2025-02-01\n"
        ."Answer 1 — @synthetic — ▲ 3 — 2025-02-02\nFabricated answer body.\n";
    $ancillaryAnalysis = $parse($ancillary);
    $ancillaryUnit = $ancillaryAnalysis['units'][0];
    $privateField = $ancillaryUnit['unknown_metadata'][0];
    $assert(count($ancillaryUnit['unknown_metadata']) === 1);
    $assert($privateField['raw_label'] === 'Fixture category');
    $assert($privateField['raw_segment'] === $privateFieldLine);
    $assert($privateField['raw_line'] === $privateFieldLine);
    $assert($privateField['value'] === 'invented-value');
    $assert($privateField['boundary_status'] === 'proven_metadata_prelude');
    $assert(! in_array('E_METADATA_UNKNOWN', $ancillaryUnit['issues'], true));
    $assert($eligibility($ancillary, $ancillaryAnalysis)['status'] === 'source_validated');

    // A standalone unknown field without a proven metadata anchor is not waived.
    $unanchored = "QUESTION 9012 — Fabricated unanchored question?\nFixture category: invented-value\n"
        ."Answer 1 — @synthetic — ▲ 3 — 2025-02-02\nFabricated answer body.\n";
    $unanchoredAnalysis = $parse($unanchored);
    $assert(count($unanchoredAnalysis['units'][0]['unknown_metadata']) === 1);
    $assert(in_array('E_METADATA_UNKNOWN', $unanchoredAnalysis['units'][0]['issues'], true));
    $assert($eligibility($unanchored, $unanchoredAnalysis)['status'] === 'held');

    // Extra plain segments inside a recognized answer header remain private and ordered.
    $extra = $question('9013', 'Fabricated extra-header question?',
        'Answer 1 — @synthetic — FIXTURE_EXTRA — ▲ 3 — 2025-02-02 — FIXTURE_TAIL');
    $extraAnalysis = $parse($extra);
    $extraAnswer = $extraAnalysis['units'][0]['answers'][0];
    $assert(array_column($extraAnswer['ancillary_metadata'], 'raw') === ['FIXTURE_EXTRA', 'FIXTURE_TAIL']);
    $assert(! in_array('E_HEADER_ATTRIBUTE_UNKNOWN', $extraAnswer['issues'], true));
    $assert(trim($extraAnswer['body']) === 'Fabricated answer body.');
    $assert($eligibility($extra, $extraAnalysis)['status'] === 'source_validated');

    // Required counter/date failures never become ancillary metadata.
    $badCounter = $question('9014', 'Fabricated unreadable-counter question?',
        'Answer 1 — @synthetic — ▲ unreadable — 2025-02-02');
    $badCounterAnalysis = $parse($badCounter);
    $badCounterAnswer = $badCounterAnalysis['units'][0]['answers'][0];
    $assert(in_array('E_COUNTER_UNREADABLE', $badCounterAnswer['issues'], true));
    $assert(! in_array('▲ unreadable', array_column($badCounterAnswer['ancillary_metadata'] ?? [], 'raw'), true));
    $assert($eligibility($badCounter, $badCounterAnalysis)['status'] === 'held');

    $badDate = $question('9015', 'Fabricated invalid-date question?',
        'Answer 1 — @synthetic — ▲ 3 — 2025-02-02 — 2025-02-30');
    $badDateAnalysis = $parse($badDate);
    $badDateAnswer = $badDateAnalysis['units'][0]['answers'][0];
    $assert(in_array('2025-02-30', $badDateAnswer['unknown_header'], true));
    $assert(in_array('E_HEADER_ATTRIBUTE_UNKNOWN', $badDateAnswer['issues'], true));
    $assert($eligibility($badDate, $badDateAnalysis)['status'] === 'held');

    fwrite(STDOUT, json_encode(['status' => 'synthetic_regressions_verified', 'checks' => $checks], JSON_THROW_ON_ERROR)."\n");
} catch (Throwable) {
    fwrite(STDOUT, json_encode(['status' => 'synthetic_regressions_failed', 'checks' => $checks], JSON_THROW_ON_ERROR)."\n");
    exit(1);
} finally {
    restore_error_handler();
}
