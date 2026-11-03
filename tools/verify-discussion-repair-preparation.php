<?php

declare(strict_types=1);

// Pure fabricated canaries. No application bootstrap, configuration or database access.
require dirname(__DIR__).'/vendor/autoload.php';
define('QUESVI_REPAIR_PREPARATION_LIBRARY_ONLY', true);
require __DIR__.'/discussion-repair-preparation.php';

$checks = 0;
$assert = static function (bool $condition) use (&$checks): void {
    if (! $condition) { throw new RuntimeException('E_REPAIR_CANARY_FAILED'); }
    $checks++;
};
$reject = static function (callable $operation, string $code) use ($assert): void {
    $rejected = false;
    try { $operation(); }
    catch (QuesviBackupFailure $failure) { $rejected = $failure->safeCode === $code; }
    $assert($rejected);
};

try {
    $extras = ['body' => 'FABRICATED_BODY_EXTRA_CANARY',
        'source_author' => 'FABRICATED_AUTHOR_EXTRA_CANARY',
        'source_date' => 'FABRICATED_DATE_EXTRA_CANARY',
        'counter' => 'FABRICATED_COUNTER_EXTRA_CANARY',
        'mapping' => ['private_payload' => 'FABRICATED_PAYLOAD_EXTRA_CANARY'],
        'replies' => [['body' => 'FABRICATED_REPLY_EXTRA_CANARY']]];
    $title = "Fabricated title\nIMPORTED QUESTIONS: \"quoted\"";
    $locator = "fabricated.txt | occurrence 1\r\nQuestion body: fabricated locator injection";
    $held = ['unit_id' => str_repeat('a', 64), 'title' => $title,
        'locator' => $locator, 'reasons' => ['E_ANSWER_DATE_RECOGNITION_UNRESOLVED']] + $extras;
    $heldText = qvRepairOwnerEntry($held);
    $assert(str_contains($heldText, 'Visible question title: '.qvRepairQuote($title)."\n"));
    $assert(str_contains($heldText, 'Private source locator: '.qvRepairQuote($locator)."\n"));
    $assert(! str_contains($heldText, $title) && ! str_contains($heldText, $locator));
    $assert(str_contains($heldText, 'Opaque source-unit ID: U-'.str_repeat('a', 64)));
    $assert(str_contains($heldText, 'Hold category: E_ANSWER_DATE_RECOGNITION_UNRESOLVED'));
    foreach (['FABRICATED_BODY_EXTRA_CANARY', 'FABRICATED_AUTHOR_EXTRA_CANARY',
        'FABRICATED_DATE_EXTRA_CANARY', 'FABRICATED_COUNTER_EXTRA_CANARY',
        'FABRICATED_PAYLOAD_EXTRA_CANARY', 'FABRICATED_REPLY_EXTRA_CANARY'] as $forbidden) {
        $assert(! str_contains($heldText, $forbidden));
    }
    $imported = ['unit_id' => str_repeat('b', 64), 'title' => $title, 'question_id' => 9001,
        'url' => 'http://localhost/quesvi/home?section=question&id=9001',
        'status' => 'verified-existing', 'verification' => 'source_mapping_matches'] + $extras;
    $importedText = qvRepairOwnerEntry($imported);
    $assert(str_contains($importedText, "Target Quesvi question ID: 9001\n"));
    $assert(str_contains($importedText, "Status: verified-existing\n"));
    foreach (['FABRICATED_BODY_EXTRA_CANARY', 'FABRICATED_AUTHOR_EXTRA_CANARY',
        'FABRICATED_DATE_EXTRA_CANARY', 'FABRICATED_COUNTER_EXTRA_CANARY',
        'FABRICATED_PAYLOAD_EXTRA_CANARY', 'FABRICATED_REPLY_EXTRA_CANARY'] as $forbidden) {
        $assert(! str_contains($importedText, $forbidden));
    }
    $assert(! str_contains($importedText, 'Private source locator:'));

    $unit = ['question_title_source' => 'Fabricated H1 question?',
        'source_span_coverage_verified' => true,
        'metadata' => ['H1' => [['raw' => 'Fabricated H1 question?']]]];
    $assert(qvRepairReliableTitle($unit, ['E_ANSWER_DATE_RECOGNITION_UNRESOLVED']) === 'Fabricated H1 question?');
    foreach (['E_BOUNDARY_UNSUPPORTED', 'E_UNIT_SOURCE_SPAN_UNASSIGNED', 'E_UNIT_UNASSIGNED_REGION',
        'E_QUESTION_CONTENT_SCOPE_UNRESOLVED', 'E_FILE_BOUNDARY_OR_COVERAGE_UNRESOLVED', 'E_METADATA_REPEATED'] as $unsafe) {
        $assert(qvRepairReliableTitle($unit, [$unsafe]) === null);
    }
    $unreliable = $unit; $unreliable['source_span_coverage_verified'] = false;
    $assert(qvRepairReliableTitle($unreliable, []) === null);
    $unreliable = $unit; $unreliable['metadata']['H1'][] = ['raw' => 'Another fabricated H1'];
    $assert(qvRepairReliableTitle($unreliable, []) === null);
    $unreliable = $unit; unset($unreliable['metadata']['H1']);
    $assert(qvRepairReliableTitle($unreliable, []) === null);
    $unreliable = $unit; $unreliable['question_title_source'] = 'Fabricated boundary label';
    $assert(qvRepairReliableTitle($unreliable, []) === null);
    $unreliable = $unit; $unreliable['question_title_source'] = $unreliable['metadata']['H1'][0]['raw'] = '   ';
    $assert(qvRepairReliableTitle($unreliable, []) === null);
    $reject(static fn () => qvRepairDescription('E_FABRICATED_UNKNOWN_DIAGNOSTIC'), 'E_REPAIR_HOLD_CODE');

    $key = str_repeat('K', 32); $nonce = str_repeat('N', 12); $tag = '';
    $payload = ['fixture_type' => 'fabricated_repair_canary', 'nested' => ['value' => 'not real source data']];
    $cipher = openssl_encrypt(serialize($payload), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
        $nonce, $tag, 'QuesviImportPrivate:v2', 16);
    $assert(is_string($cipher));
    $envelope = $nonce.$tag.$cipher;
    $assert(qvRepairDecrypt($envelope, $key) === $payload);
    $reject(static fn () => qvRepairDecrypt($envelope, str_repeat('W', 32)), 'E_REPAIR_STAGING');
    $damaged = $envelope; $damaged[strlen($damaged)-1] = chr(ord($damaged[strlen($damaged)-1]) ^ 1);
    $reject(static fn () => qvRepairDecrypt($damaged, $key), 'E_REPAIR_STAGING');
    $reject(static fn () => qvRepairDecrypt('short', $key), 'E_REPAIR_STAGING');
    $reject(static fn () => qvRepairDecrypt($envelope, 'short'), 'E_REPAIR_STAGING');

    while (ob_get_level() > 0) { ob_end_clean(); }
    echo json_encode(['status' => 'repair_preparation_canaries_verified', 'checks' => $checks,
        'real_source_access' => false, 'configuration_access' => false, 'database_access' => false], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    echo '{"status":"repair_preparation_canary_failed","code":"E_REPAIR_CANARY_FAILED","database_access":false}'.PHP_EOL;
    exit(1);
} finally { restore_error_handler(); }
