<?php

declare(strict_types=1);

use App\DiscussionImport\HistoricalAnswerLikeBaseline;
use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\PrivateStructuralScan;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;
use App\DiscussionImport\SafeScanReport;
use App\DiscussionImport\SafeStructuralProfiler;
use App\DiscussionImport\SourceTextEncoding;
use App\DiscussionImport\StructuredTextParser;

require dirname(__DIR__).'/vendor/autoload.php';

ini_set('display_errors', '0');
set_error_handler(static function (int $severity, string $message): never {
    $operation = preg_match('/^([a-zA-Z0-9_]+)\(/', $message, $match) === 1 ? $match[1] : '';
    $allowed = ['fopen', 'fwrite', 'fflush', 'mkdir', 'file_get_contents', 'file_put_contents', 'hash_file', 'rename', 'scandir', 'flock', 'realpath'];
    $reason = str_contains($message, 'Access is denied') || str_contains($message, 'Permission denied') ? 'ACCESS'
        : (str_contains($message, 'No such file') ? 'MISSING'
            : (str_contains($message, 'already exists') || str_contains($message, 'File exists') ? 'EXISTS' : 'OTHER'));
    $code = in_array($operation, $allowed, true) ? 'E_WARNING_'.$operation.'_'.$reason : 'E_WARNING_OTHER';
    throw new \App\DiscussionImport\ImportFormatException($code);
});

$assert = static function (bool $condition): void {
    if (! $condition) {
        throw new RuntimeException('E_SYNTHETIC_ASSERTION');
    }
};
$checks = 0;
$stage = 'baseline_model';
$root = rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'quesvi-import-synthetic-'.bin2hex(random_bytes(8));

try {
    $baselines = new HistoricalAnswerLikeBaseline();
    foreach ([
        ['Q9001/A1', 'occurrence-1', 11], ['Q9001/A2', 'occurrence-2', 4],
        ['Q9002/A1', 'occurrence-3', 7], ['Q9002/A2', 'occurrence-4', 3],
    ] as [$answer, $source, $count]) {
        $assert($baselines->import($answer, $source, $count) === 'stored'); $checks++;
        $assert($baselines->total($answer) === $count); $checks++;
    }
    $baselines->addNativeLike('Q9001/A1');
    $assert($baselines->total('Q9001/A1') === 12); $checks++;
    $baselines->removeNativeLike('Q9001/A1');
    $assert($baselines->total('Q9001/A1') === 11); $checks++;
    $assert($baselines->import('Q9001/A1', 'occurrence-1', 11) === 'reused'); $checks++;
    $assert($baselines->import('Q9001/A1', 'different-occurrence', 11) === 'held_conflict'); $checks++;
    $assert($baselines->total('Q9001/A1') === 11); $checks++;
    $assert($baselines->total('Q9001/QUESTION') === 0 && $baselines->total('Q9001/REPLY') === 0); $checks++;

    $sqlite = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $sqlite->exec('PRAGMA foreign_keys = ON');
    $sqlite->exec("CREATE TABLE records (record_key TEXT PRIMARY KEY, record_type TEXT NOT NULL CHECK (record_type IN ('question','answer','reply')), question_key TEXT NOT NULL)");
    $sqlite->exec('CREATE TABLE answer_like_baselines (target_record_key TEXT PRIMARY KEY, source_record_key TEXT NOT NULL UNIQUE, like_count INTEGER NOT NULL CHECK (like_count >= 0), FOREIGN KEY (target_record_key) REFERENCES records(record_key), FOREIGN KEY (source_record_key) REFERENCES records(record_key))');
    $sqlite->exec('CREATE TABLE native_answer_reactions (answer_record_key TEXT NOT NULL, voter_key TEXT NOT NULL, PRIMARY KEY (answer_record_key, voter_key), FOREIGN KEY (answer_record_key) REFERENCES records(record_key))');
    $sqlite->exec('CREATE TABLE native_comments (comment_key TEXT PRIMARY KEY, parent_comment_key TEXT NULL)');
    $sqlite->exec("INSERT INTO native_comments (comment_key, parent_comment_key) VALUES ('native-root', NULL), ('native-reply', 'native-root')");
    $addRecord = $sqlite->prepare('INSERT INTO records (record_key, record_type, question_key) VALUES (?, ?, ?)');
    foreach ([
        ['Q9001', 'question', 'Q9001'], ['Q9001/A1', 'answer', 'Q9001'], ['Q9001/A2', 'answer', 'Q9001'],
        ['Q9001/R1', 'reply', 'Q9001'], ['Q9002', 'question', 'Q9002'], ['Q9002/A1', 'answer', 'Q9002'],
        ['Q9002/A2', 'answer', 'Q9002'], ['Q9002/R1', 'reply', 'Q9002'],
    ] as [$key, $type, $questionKey]) {
        $addRecord->execute([$key, $type, $questionKey]);
    }
    $commitBaseline = static function (PDO $database, string $target, string $sourceKey, int $count): string {
        $database->beginTransaction();
        $record = $database->prepare('SELECT record_type FROM records WHERE record_key = ?');
        $record->execute([$target]);
        if ($record->fetchColumn() !== 'answer') {
            $database->rollBack();
            return 'held_wrong_target';
        }
        $source = $database->prepare('SELECT record_type FROM records WHERE record_key = ?');
        $source->execute([$sourceKey]);
        if ($source->fetchColumn() !== 'answer') {
            $database->rollBack();
            return 'held_wrong_source';
        }
        $existing = $database->prepare('SELECT source_record_key, like_count FROM answer_like_baselines WHERE target_record_key = ?');
        $existing->execute([$target]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);
        if ($row !== false) {
            $database->commit();
            return $row['source_record_key'] === $sourceKey && (int) $row['like_count'] === $count ? 'reused' : 'held_conflict';
        }
        $insert = $database->prepare('INSERT INTO answer_like_baselines (target_record_key, source_record_key, like_count) VALUES (?, ?, ?)');
        $insert->execute([$target, $sourceKey, $count]);
        $database->commit();
        return 'stored';
    };
    foreach ([['Q9001/A1', 11], ['Q9001/A2', 4], ['Q9002/A1', 7], ['Q9002/A2', 3]] as [$answerKey, $count]) {
        $assert($commitBaseline($sqlite, $answerKey, $answerKey, $count) === 'stored'); $checks++;
    }
    $displayTotal = static function (PDO $database, string $answerKey): int {
        $query = $database->prepare('SELECT COALESCE((SELECT like_count FROM answer_like_baselines WHERE target_record_key = ?), 0) + (SELECT COUNT(*) FROM native_answer_reactions WHERE answer_record_key = ?)');
        $query->execute([$answerKey, $answerKey]);
        return (int) $query->fetchColumn();
    };
    $assert($displayTotal($sqlite, 'Q9001/A1') === 11); $checks++;
    $sqlite->prepare('INSERT INTO native_answer_reactions (answer_record_key, voter_key) VALUES (?, ?)')->execute(['Q9001/A1', 'synthetic-voter']);
    $assert($displayTotal($sqlite, 'Q9001/A1') === 12); $checks++;
    $sqlite->prepare('DELETE FROM native_answer_reactions WHERE answer_record_key = ? AND voter_key = ?')->execute(['Q9001/A1', 'synthetic-voter']);
    $assert($displayTotal($sqlite, 'Q9001/A1') === 11); $checks++;
    $assert($commitBaseline($sqlite, 'Q9001/A1', 'Q9001/A1', 11) === 'reused'); $checks++;
    $assert($commitBaseline($sqlite, 'Q9001/A1', 'Q9001/A1', 12) === 'held_conflict'); $checks++;
    $assert($commitBaseline($sqlite, 'Q9001/A1', 'Q9002/A1', 11) === 'held_conflict'); $checks++;
    $assert($commitBaseline($sqlite, 'Q9001', 'Q9001', 11) === 'held_wrong_target'); $checks++;
    $assert($commitBaseline($sqlite, 'Q9001/R1', 'Q9001/R1', 11) === 'held_wrong_target'); $checks++;
    $assert((int) $sqlite->query('SELECT COUNT(*) FROM answer_like_baselines')->fetchColumn() === 4); $checks++;
    $assert((int) $sqlite->query('SELECT COUNT(*) FROM native_comments')->fetchColumn() === 2
        && $sqlite->query("SELECT parent_comment_key FROM native_comments WHERE comment_key = 'native-reply'")->fetchColumn() === 'native-root'); $checks++;

    $stage = 'synthetic_parser';
    $profilePath = dirname(__DIR__).'/tests/Fixtures/discussion-import-profile.synthetic.json';
    $profile = ImportProfile::fromJson((string) file_get_contents($profilePath));
    $parser = new StructuredTextParser($profile);
    $fixture = <<<'TEXT'
@@QUESTION Q9001
@@AUTHOR Synthetic Questioner One
@@AUTHOR_ID synthetic-q1
@@DATE 2025-01-01T09:00:00+00:00
@@TITLE
Fabricated question one?
@@END_TITLE
@@BODY
Fabricated only.
@@END_BODY
@@ANSWER A1
@@AUTHOR Synthetic Answerer One
@@AUTHOR_ID synthetic-a1
@@DATE 2025-01-01T10:00:00+00:00
@@LIKES ▲ 11
@@BODY
Fabricated answer with a quoted ▲ 99 and question mark?
@@END_BODY
@@END_ANSWER
@@ANSWER A2
@@AUTHOR Synthetic Answerer Two
@@AUTHOR_ID synthetic-a2
@@DATE 2025-01-01T11:00:00+00:00
@@LIKES ▲ 4
@@BODY
Fabricated answer two.
@@END_BODY
@@END_ANSWER
@@REPLY R1 PARENT A1
@@AUTHOR Synthetic Replier One
@@AUTHOR_ID synthetic-r1
@@DATE 2025-01-01T12:00:00+00:00
@@BODY
Fabricated reply only.
@@END_BODY
@@END_REPLY
@@END_QUESTION
@@QUESTION Q9002
@@AUTHOR Synthetic Questioner Two
@@AUTHOR_ID synthetic-q2
@@DATE 2025-01-02T09:00:00+00:00
@@TITLE
Fabricated question two?
@@END_TITLE
@@BODY
Fabricated only.
@@END_BODY
@@ANSWER A1
@@AUTHOR Synthetic Answerer Three
@@AUTHOR_ID synthetic-a3
@@DATE 2025-01-02T10:00:00+00:00
@@LIKES ▲ 7
@@BODY
Fabricated answer three.
@@END_BODY
@@END_ANSWER
@@ANSWER A2
@@AUTHOR Synthetic Answerer Four
@@AUTHOR_ID synthetic-a4
@@DATE 2025-01-02T11:00:00+00:00
@@LIKES ▲ 3
@@BODY
Fabricated answer four.
@@END_BODY
@@END_ANSWER
@@END_QUESTION
TEXT;
    $parsed = $parser->parse($fixture);
    $assert($parsed['file_status'] === 'validated' && count($parsed['units']) === 2); $checks++;
    $actual = [];
    foreach ($parsed['units'] as $unit) {
        foreach ($unit['records'] as $record) {
            if ($record['type'] === 'answer') {
                $actual[$unit['question_source_id'].'/'.$record['source_id']] = $record['counter']['raw_value'];
                $assert($record['counter']['mapping_status'] === 'historical_answer_like_baseline'); $checks++;
            }
            if ($record['type'] !== 'answer') {
                $assert(! array_key_exists('counter', $record)); $checks++;
            }
        }
    }
    $assert($actual === ['Q9001/A1' => 11, 'Q9001/A2' => 4, 'Q9002/A1' => 7, 'Q9002/A2' => 3]); $checks++;
    $unknownAuthorFixture = str_replace("@@AUTHOR Synthetic Questioner One\n", '', $fixture);
    $unknownAuthorParsed = $parser->parse($unknownAuthorFixture);
    $assert($unknownAuthorParsed['file_status'] === 'validated'); $checks++;
    $assert($unknownAuthorParsed['units'][0]['records'][0]['author_name'] === null
        && $unknownAuthorParsed['units'][0]['records'][0]['author_attribution_status'] === 'absent'
        && $unknownAuthorParsed['units'][0]['records'][0]['author_display'] === '@unknown'); $checks++;
    $assert($unknownAuthorParsed['units'][0]['records'][1]['author_attribution_status'] === 'recognized'
        && $unknownAuthorParsed['units'][0]['records'][1]['author_display'] === '@Synthetic Answerer One'); $checks++;
    $conflict = $parser->parse(str_replace('@@LIKES ▲ 11', "@@LIKES ▲ 11\n@@LIKES ▲ 12", $fixture));
    $assert($conflict['file_status'] === 'partial' && count($conflict['issues']) === 1); $checks++;
    $dayProfileSettings = json_decode((string) file_get_contents($profilePath), true, 64, JSON_THROW_ON_ERROR);
    $dayProfileSettings['date_formats'] = ['Y-m-d'];
    $dayParser = new StructuredTextParser(ImportProfile::fromJson(json_encode($dayProfileSettings, JSON_THROW_ON_ERROR)));
    $dayFixture = preg_replace('/2025-01-0[12]T[0-9]{2}:[0-9]{2}:[0-9]{2}\+00:00/', '2025-01-01', $fixture);
    $assert(is_string($dayFixture)); $checks++;
    $dayParsed = $dayParser->parse($dayFixture);
    $assert($dayParsed['file_status'] === 'validated'); $checks++;
    foreach ($dayParsed['units'] as $unit) {
        foreach ($unit['records'] as $record) {
            $assert($record['date'] === '2025-01-01' && $record['date_precision'] === 'day'); $checks++;
        }
    }

    $stage = 'encoding_and_templates';
    $encodingInspector = new SourceTextEncoding();
    foreach ([
        ["Synthetic UTF-8 text\r\n", 'UTF-8'],
        ["\xEF\xBB\xBF"."Synthetic BOM text\r\n", 'UTF-8-BOM'],
        ["\xFF\xFE".iconv('UTF-8', 'UTF-16LE', "Synthetic UTF-16 text\r\n"), 'UTF-16LE'],
        ["\xFE\xFF".iconv('UTF-8', 'UTF-16BE', "Synthetic UTF-16 text\r\n"), 'UTF-16BE'],
        ["\xFF\xFE\x00\x00".iconv('UTF-8', 'UTF-32LE', "Synthetic UTF-32 text\r\n"), 'UTF-32LE'],
        ["\x00\x00\xFE\xFF".iconv('UTF-8', 'UTF-32BE', "Synthetic UTF-32 text\r\n"), 'UTF-32BE'],
    ] as [$encoded, $expectedEncoding]) {
        $inspection = $encodingInspector->inspect($encoded);
        $assert($inspection['status'] === 'supported' && $inspection['encoding'] === $expectedEncoding && $inspection['round_trip'] === true); $checks++;
        $spanFixture = "QUESTION 9001 — Fabricated span title?\r\nAsked: 3 February 2025\r\nAnswer 1 — Synthetic Author — ▲ 2 — 2025-02-03\r\nFabricated answer body.\r\n";
        $encodedSpanFixture = match ($expectedEncoding) {
            'UTF-8' => $spanFixture,
            'UTF-8-BOM' => "\xEF\xBB\xBF".$spanFixture,
            'UTF-16LE' => "\xFF\xFE".iconv('UTF-8', 'UTF-16LE', $spanFixture),
            'UTF-16BE' => "\xFE\xFF".iconv('UTF-8', 'UTF-16BE', $spanFixture),
            'UTF-32LE' => "\xFF\xFE\x00\x00".iconv('UTF-8', 'UTF-32LE', $spanFixture),
            default => "\x00\x00\xFE\xFF".iconv('UTF-8', 'UTF-32BE', $spanFixture),
        };
        $spanParsed = (new ProvisionalTextParser())->parse($encodedSpanFixture);
        $assert(($spanParsed['units'][0]['source_span_coverage_verified'] ?? false) === true
            && ($spanParsed['units'][0]['source_byte_span']['start'] ?? -1) === 0
            && ($spanParsed['units'][0]['source_byte_span']['end'] ?? -1) === strlen($encodedSpanFixture)); $checks++;
    }
    $assert($encodingInspector->inspect("\xC3\x28")['status'] === 'unsupported'); $checks++;
    $assert($encodingInspector->inspect("\x96")['status'] === 'unsupported'); $checks++;
    $assert($encodingInspector->inspect("\x00\x01\x02")['status'] === 'non_text'); $checks++;
    $assert($encodingInspector->inspect('%PDF-1.7 fabricated container')['encoding'] === 'PDF'); $checks++;
    $assert((new ProvisionalTextParser())->parse("\x96")['issues'] === ['E_ENCODING_UNSUPPORTED']); $checks++;
    $templateProfile = (new SafeStructuralProfiler())->profile(<<<'TEXT'
## QUESTION 9001 — fabricated title?
Asked: 3 February 2025
FixtureLabel: opaque · Slug: fabricated-id
Answer 1 · @synthetic · ▲ 11 · 2025-02-03
Body quotes a literal QUESTION 9001 — heading and ▲ 900.
> Answer 77 — a quoted header is opaque.
@synthetic_reply — a fabricated reply — 2025-02-04
**QUESTION 9002 – fabricated title**
**Answer 1 | @synthetic · ▲ 3**
TEXT);
    $assert(($templateProfile['question_candidates'] ?? 0) === 2); $checks++;
    $assert(($templateProfile['answer_header_candidates'] ?? 0) === 2); $checks++;
    $assert(($templateProfile['answer_header_counter_candidates'] ?? 0) === 2); $checks++;
    $assert(($templateProfile['reply_header_candidates'] ?? 0) === 1); $checks++;
    $patternTotal = ($templateProfile['date_Y-M-D'] ?? 0) + ($templateProfile['date_Y/M-D'] ?? 0)
        + ($templateProfile['date_D-MONTH-Y'] ?? 0) + ($templateProfile['date_MONTH-D-Y'] ?? 0);
    $assert($patternTotal === 3); $checks++;
    $assert(($templateProfile['unknown_field_candidates'] ?? 0) === 1); $checks++;
    $profileJson = json_encode($templateProfile, JSON_THROW_ON_ERROR);
    $assert(! str_contains($profileJson, 'fabricated') && ! str_contains($profileJson, 'synthetic')); $checks++;
    $provisionalFixture = (string) file_get_contents(dirname(__DIR__).'/tests/Fixtures/discussion-import-grammar-recovery.synthetic.txt');
    $familyProfile = (new SafeStructuralProfiler())->profile($provisionalFixture);
    $assert(($familyProfile['question_candidates'] ?? 0) === 2); $checks++;
    $assert(($familyProfile['family_ANSWER_EM_DASH_PRIVATE_HEADER'] ?? 0) === 2); $checks++;
    $assert(($familyProfile['family_ANSWER_MIDDLE_DOT_PRIVATE_HEADER'] ?? 0) === 3); $checks++;
    $assert(($familyProfile['answer_header_counter_candidates'] ?? 0) === 4); $checks++;
    $assert(($familyProfile['family_ANSWER_COUNTER_WITH_USER_MARKER'] ?? 0) === 3); $checks++;
    $assert(($familyProfile['family_ANSWER_COUNTER_AUTHOR_BARE_DISPLAY_LABEL'] ?? 0) === 1); $checks++;
    $assert(($familyProfile['family_QUESTION_AUTHOR_FIELD_ASKED_BY'] ?? 0) === 2); $checks++;
    $provisional = (new ProvisionalTextParser())->parse($provisionalFixture);
    $assert(count($provisional['units']) === 2); $checks++;
    $assert($provisional['units'][0]['question_title_source'] === 'fabricated title?'
        && $provisional['units'][0]['question_body_source'] === 'fabricated title?'); $checks++;
    $assert($provisional['units'][0]['source_span_coverage_verified'] === true
        && $provisional['units'][1]['source_span_coverage_verified'] === true); $checks++;
    $assert(count($provisional['units'][0]['answers']) === 2 && count($provisional['units'][1]['answers']) === 2); $checks++;
    $assert(count($provisional['units'][0]['answers'][0]['replies']) === 1); $checks++;
    $assert($provisional['units'][0]['answers'][0]['display_author'] === '@BareAuthor'); $checks++;
    $assert($provisional['units'][0]['answers'][0]['source_author'] === 'BareAuthor'); $checks++;
    $assert($provisional['units'][0]['question_author_candidates'][0]['value'] === 'Synthetic Asker One'); $checks++;
    $assert($provisional['units'][0]['question_author_status'] === 'recognized'
        && $provisional['units'][0]['question_author_attribution_status'] === 'recognized'
        && $provisional['units'][0]['question_author_source'] === 'Synthetic Asker One'
        && $provisional['units'][0]['question_author_display'] === '@Synthetic Asker One'); $checks++;
    $assert($provisional['units'][1]['question_author_candidates'][0]['value'] === '@Synthetic Asker Two'); $checks++;
    $assert($provisional['units'][0]['answers'][0]['replies'][0]['display_author'] === '@bare_reply'); $checks++;
    $assert($provisional['units'][0]['answers'][0]['replies'][0]['parent_status'] === 'direct_answer'); $checks++;
    $assert($provisional['units'][0]['answers'][0]['replies'][0]['parent_reply_id'] === null); $checks++;
    $markedFixture = str_replace('BareAuthor', '@MarkedAuthor', $provisionalFixture);
    $marked = (new ProvisionalTextParser())->parse($markedFixture);
    $assert($marked['units'][0]['answers'][0]['display_author'] === '@MarkedAuthor'); $checks++;
    $authorJson = json_encode($provisional['units'], JSON_THROW_ON_ERROR);
    $assert(str_contains($authorJson, 'mentioning @MarkedAuthor')); $checks++;
    $assert(! str_contains($provisional['units'][0]['question_author_candidates'][0]['value'], 'MarkedAuthor')); $checks++;
    $sameRoleFixture = str_replace('BareAuthor', 'Synthetic Asker One', $provisionalFixture);
    $sameRole = (new ProvisionalTextParser())->parse($sameRoleFixture);
    $assert($sameRole['units'][0]['question_author_candidates'][0]['value'] === $sameRole['units'][0]['answers'][0]['source_author']); $checks++;
    $assert($provisional['units'][0]['answers'][0]['replies'][0]['parent_reply_id'] === null); $checks++;
    $assert(in_array('E_ANSWER_HEADER_AMBIGUOUS', $provisional['units'][0]['issues'], true)); $checks++;
    $assert($provisional['units'][0]['answers'][0]['counters'][0]['mapping'] === 'historical_answer_like_baseline_candidate'); $checks++;
    $eligibility = (new QuestionUnitEligibility())->evaluate($provisional['units'][0], $provisional,
        str_repeat('a', 64), str_repeat('b', 64), 1, str_repeat('c', 64));
    $assert($eligibility['status'] === 'held'
        && in_array('E_ANSWER_HEADER_AMBIGUOUS', $eligibility['reasons'], true)); $checks++;
    $assert(! in_array('E_ANSWER_AUTHOR_UNRESOLVED', $eligibility['reasons'], true)); $checks++;
    $eligibleUnknownAuthorUnit = $provisional['units'][1];
    $eligibleUnknownAuthorUnit['question_title_source'] = 'Fabricated source question title';
    $eligibleUnknownAuthorUnit['question_body_source'] = 'Fabricated source question body';
    $eligibleUnknownAuthorUnit['question_date'] = ['status' => 'calendar_valid', 'calendar' => '2025-02-06',
        'original' => '6 February 2025', 'precision' => 'day'];
    $eligibleUnknownAuthorUnit['question_author_attribution_status'] = 'recognition_unresolved';
    $eligibleUnknownAuthorUnit['issues'] = ['E_FORMAT_PROVISIONAL'];
    $eligibleUnknownAuthorUnit['unassigned'] = [];
    $eligibleUnknownAuthorUnit['answers'][1]['body'] = 'Fabricated final answer body';
    $eligibleUnknownAuthorUnit['answers'][1]['issues'] = [];
    $eligibleUnknownAuthorUnit['source_span_coverage_verified'] = true;
    $eligibleUnknownAuthorUnit['source_byte_span'] = ['start' => 100, 'end' => 200];
    $eligibleUnknownAuthorFile = ['file_status' => 'held', 'unassigned_regions' => 0, 'outside' => []];
    $eligibleUnknownAuthor = (new QuestionUnitEligibility())->evaluate($eligibleUnknownAuthorUnit,
        $eligibleUnknownAuthorFile, str_repeat('d', 64), str_repeat('e', 64), 1, str_repeat('f', 64));
    $assert($eligibleUnknownAuthor['status'] === 'source_validated'); $checks++;
    $assert($eligibleUnknownAuthor['author_attribution']['question'] === 'recognition_unresolved'); $checks++;
    $assert(! in_array('E_QUESTION_AUTHOR_RECOGNITION_UNRESOLVED', $eligibleUnknownAuthor['reasons'], true)); $checks++;
    $eligibleUnknownAuthorUnit['answers'][0]['body'] = '';
    $emptyAnswerBody = (new QuestionUnitEligibility())->evaluate($eligibleUnknownAuthorUnit,
        $eligibleUnknownAuthorFile, str_repeat('d', 64), str_repeat('e', 64), 1, str_repeat('f', 64));
    $assert($emptyAnswerBody['status'] === 'held' && in_array('E_ANSWER_BODY_MISSING', $emptyAnswerBody['reasons'], true)); $checks++;
    $eligibilityJson = json_encode($eligibility, JSON_THROW_ON_ERROR);
    $assert(! str_contains($eligibilityJson, 'BareAuthor') && ! str_contains($eligibilityJson, 'Synthetic Asker')); $checks++;
    $wideAuthorFixture = str_replace('BareAuthor', 'Élodie Example, Jr.', $provisionalFixture);
    $wideAuthor = (new ProvisionalTextParser())->parse($wideAuthorFixture);
    $assert($wideAuthor['units'][0]['answers'][0]['source_author'] === 'Élodie Example, Jr.'); $checks++;
    $assert($wideAuthor['units'][0]['answers'][0]['display_author'] === '@Élodie Example, Jr.'); $checks++;
    $unresolvedAuthorFixture = str_replace('@fake_two', '@@Malformed', $provisionalFixture);
    $unresolvedAuthor = (new ProvisionalTextParser())->parse($unresolvedAuthorFixture);
    $assert($unresolvedAuthor['units'][0]['answers'][1]['author_attribution_status'] === 'recognition_unresolved'
        && $unresolvedAuthor['units'][0]['answers'][1]['display_author'] === '@unknown'); $checks++;
    $unresolvedReplyFixture = str_replace('bare_reply', '@@Malformed', $provisionalFixture);
    $unresolvedReply = (new ProvisionalTextParser())->parse($unresolvedReplyFixture);
    $assert($unresolvedReply['units'][0]['answers'][0]['replies'][0]['author_attribution_status'] === 'recognition_unresolved'
        && $unresolvedReply['units'][0]['answers'][0]['replies'][0]['display_author'] === '@unknown'); $checks++;
    $missingAsker = str_replace("Asked by: Synthetic Asker One\n", '', $provisionalFixture);
    $missingParsed = (new ProvisionalTextParser())->parse($missingAsker);
    $assert($missingParsed['units'][0]['question_author_attribution_status'] === 'absent'
        && $missingParsed['units'][0]['question_author_display'] === '@unknown'); $checks++;
    $ambiguousAsker = str_replace('Asked by: Synthetic Asker One', "Asked by: Synthetic Asker One\nUsername: Different Synthetic Person", $provisionalFixture);
    $ambiguousParsed = (new ProvisionalTextParser())->parse($ambiguousAsker);
    $assert($ambiguousParsed['units'][0]['question_author_status'] === 'multiple_candidate_fields'
        && $ambiguousParsed['units'][0]['question_author_display'] === '@unknown'); $checks++;

    $stage = 'serializer_canary';
    $serializerCanary = 'FABRICATED_SERIALIZER_CANARY_'.bin2hex(random_bytes(8));
    $safeTemplate = ['status' => 'dry_run_complete_held', 'counts' => ['files_discovered' => 0],
        'terminal_status_counts' => ['held' => 0, 'quarantined' => 0, 'unsupported' => 0],
        'encoding_counts' => [], 'encoding_status_counts' => [], 'structural_profile_counts' => [], 'terminal_status_reconciled' => true,
        'unsupported_encoding_file_ids' => [], 'issue_code_counts' => []];
    $unsafe = $safeTemplate;
    $unsafe['counts'][$serializerCanary] = 1;
    try {
        SafeScanReport::encode($unsafe);
        $assert(false);
    } catch (\App\DiscussionImport\ImportFormatException $failure) {
        $assert($failure->safeCode === 'E_SAFE_REPORT_COUNT');
    }
    $checks++;
    $unsafe = $safeTemplate;
    $unsafe['counts'] = ['files_discovered' => $serializerCanary];
    try {
        SafeScanReport::encode($unsafe);
        $assert(false);
    } catch (\App\DiscussionImport\ImportFormatException $failure) {
        $assert($failure->safeCode === 'E_SAFE_REPORT_COUNT');
    }
    $checks++;
    $safeJson = SafeScanReport::encode($safeTemplate);
    $assert(! str_contains($safeJson, $serializerCanary)); $checks++;
    $unsafe = $safeTemplate;
    $unsafe['unsupported_encoding_file_ids'] = [$serializerCanary];
    try {
        SafeScanReport::encode($unsafe);
        $assert(false);
    } catch (\App\DiscussionImport\ImportFormatException $failure) {
        $assert($failure->safeCode === 'E_SAFE_REPORT_ENCODING_IDS');
    }
    $checks++;

    $stage = 'private_scan_canary';
    $canary = 'FABRICATED_PRIVATE_CANARY_'.bin2hex(random_bytes(8));
    $source = $root.'/source';
    $state = $root.'/QuesviImportPrivate/state';
    mkdir($source, 0700, true);
    putenv('LOCALAPPDATA='.$root);
    file_put_contents($source.'/'.$canary.'.txt', str_replace('Fabricated only.', $canary, $fixture));
    $scanner = new PrivateStructuralScan();
    $stage = 'private_scan_first';
    $first = $scanner->run($source, $state);
    $stage = 'private_scan_second';
    $second = $scanner->run($source, $state);
    $stage = 'private_scan_serialize';
    $firstJson = SafeScanReport::encode($first);
    $secondJson = SafeScanReport::encode($second);
    $assert(! str_contains($firstJson.$secondJson, $canary)); $checks++;
    $assert($first['counts']['files_processed'] === 1 && $second['counts']['files_reused'] === 1); $checks++;
    $assert($second['counts']['committed_units'] === 0); $checks++;
    foreach (glob($state.'/*') ?: [] as $artifact) {
        $assert(! str_contains((string) file_get_contents($artifact), $canary)); $checks++;
    }
    $assert(is_file($state.'/unit-validation.enc')); $checks++;
    $runner = dirname(__DIR__).'/tools/discussion-import-safe-scan.php';
    $process = proc_open([PHP_BINARY, $runner, $source, $state], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    $assert($exit === 0 && $stderr === '' && ! str_contains((string) $stdout, $canary)); $checks++;
    $process = proc_open([PHP_BINARY, $runner, $source.'/'.$canary.'/missing', $state], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    $failure = json_decode((string) $stdout, true);
    $assert($exit === 1 && $stderr === '' && ! str_contains((string) $stdout, $canary)
        && ($failure['code'] ?? null) === 'E_SOURCE_ROOT'); $checks++;

    $stage = 'resume_change_move';
    $resumeSource = $root.'/resume-source';
    $resumeState = $root.'/QuesviImportPrivate/resume-state';
    mkdir($resumeSource, 0700, true);
    file_put_contents($resumeSource.'/first.txt', $provisionalFixture);
    file_put_contents($resumeSource.'/second.txt', $provisionalFixture);
    $resumeScanner = new PrivateStructuralScan();
    $interrupted = $resumeScanner->run($resumeSource, $resumeState, 1);
    $assert($interrupted['status'] === 'interrupted_checkpoint'); $checks++;
    $assert(! str_contains(SafeScanReport::encode($interrupted), 'resume-source')); $checks++;
    $resumed = $resumeScanner->run($resumeSource, $resumeState);
    $assert($resumed['counts']['files_processed'] === 2 && $resumed['counts']['files_reused'] === 1); $checks++;
    $unchanged = $resumeScanner->run($resumeSource, $resumeState);
    $assert($unchanged['counts']['files_reused'] === 2 && $unchanged['counts']['source_changes'] === 0); $checks++;
    file_put_contents($resumeSource.'/second.txt', $provisionalFixture."\nSynthetic changed source.");
    $changed = $resumeScanner->run($resumeSource, $resumeState);
    $assert($changed['counts']['source_changes'] === 1); $checks++;
    $secondBytes = file_get_contents($resumeSource.'/second.txt');
    $assert(copy($resumeSource.'/second.txt', $resumeSource.'/moved.txt')); $checks++;
    unlink($resumeSource.'/second.txt');
    $moved = $resumeScanner->run($resumeSource, $resumeState);
    $assert($moved['counts']['source_moves'] === 1 && $moved['counts']['source_removed'] === 1); $checks++;
    $assert(hash('sha256', $secondBytes) === hash_file('sha256', $resumeSource.'/moved.txt')); $checks++;

    fwrite(STDOUT, json_encode(['status' => 'synthetic_verified', 'checks' => $checks,
        'isolated_sqlite_baseline_logic' => true, 'actual_writer_tested_separately' => true,
        'working_database_access' => false, 'real_files_accessed' => false], JSON_UNESCAPED_SLASHES)."\n");
} catch (\App\DiscussionImport\ImportFormatException $failure) {
    fwrite(STDOUT, json_encode(['status' => 'synthetic_failed', 'code' => $failure->safeCode, 'stage' => $stage, 'checks' => $checks, 'working_database_access' => false, 'real_files_accessed' => false], JSON_UNESCAPED_SLASHES)."\n");
    exit(1);
} catch (Throwable $failure) {
    $code = $failure instanceof \Error ? 'E_PHP_ERROR' : 'E_SYNTHETIC_CHECK';
    fwrite(STDOUT, json_encode(['status' => 'synthetic_failed', 'code' => $code, 'exception_type' => get_debug_type($failure), 'stage' => $stage, 'checks' => $checks, 'working_database_access' => false, 'real_files_accessed' => false], JSON_UNESCAPED_SLASHES)."\n");
    exit(1);
} finally {
    restore_error_handler();
}
