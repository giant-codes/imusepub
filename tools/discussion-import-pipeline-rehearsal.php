<?php

declare(strict_types=1);

/** Actual scanner -> eligibility -> guarded LocalDiscussionImport -> writer rehearsal.
 * Only its freshly-created fabricated source/state and an approved isolated clone are used.
 * No source scanner points at real files. Every fabricated database write is rolled back.
 */
use App\DiscussionImport\HistoricalDiscussionWriter;
use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ImportReadinessEvidence;
use App\DiscussionImport\LocalDiscussionImport;
use App\DiscussionImport\PrivateStructuralScan;
use App\DiscussionImport\QuestionUnitEligibility;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

ini_set('display_errors', '0');
ini_set('log_errors', '0');
ob_start();
$finished = false;
$connection = null;
$checks = 0;
$stage = 'configuration';
$emit = static function (array $result) use (&$finished): void {
    while (ob_get_level() > 0) { ob_end_clean(); }
    $finished = true;
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
};
register_shutdown_function(static function () use (&$finished, $emit): void {
    $error = error_get_last();
    if (! $finished && is_array($error) && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $emit(['status' => 'isolated_target_pipeline_failed', 'code' => 'E_PIPELINE_RUNTIME', 'pipeline_verified' => false,
            'working_database_access' => false, 'real_source_access' => false]);
    }
});
set_error_handler(static function (): never { throw new RuntimeException('E_PIPELINE_RUNTIME'); });
$require = static function (bool $condition, string $code) use (&$checks): void {
    if (! $condition) { throw new RuntimeException($code); }
    $checks++;
};
$normal = static fn (string $path): string => strtolower(str_replace('\\', '/', rtrim($path, '\\/')));
$setEnvironment = static function (string $name, string $value): void {
    putenv($name.'='.$value); $_ENV[$name] = $value; $_SERVER[$name] = $value;
};
$privateWrite = static function (string $path, string $bytes): void {
    $stream = fopen($path, 'xb');
    if (! is_resource($stream)) { throw new RuntimeException('E_PIPELINE_PRIVATE_STATE'); }
    try {
        if (fwrite($stream, $bytes) !== strlen($bytes) || ! fflush($stream)) { throw new RuntimeException('E_PIPELINE_PRIVATE_STATE'); }
    } finally { fclose($stream); }
};

try {
    $require(PHP_SAPI === 'cli' && $argc === 2, 'E_PIPELINE_ARGUMENTS');
    $configPath = realpath($argv[1]);
    $privateRoot = realpath((string) getenv('LOCALAPPDATA').'/QuesviImportPrivate');
    $require(is_string($configPath) && is_string($privateRoot) && ! is_link($argv[1])
        && str_starts_with($normal($configPath), $normal($privateRoot).'/'), 'E_PIPELINE_CONFIG_BOUNDARY');
    $configuration = require $configPath;
    $require(is_array($configuration) && ($configuration['app']['env'] ?? null) === 'testing'
        && ($configuration['app']['debug'] ?? false) === false, 'E_PIPELINE_ENVIRONMENT');
    $default = $configuration['database']['default'] ?? null;
    $db = is_string($default) ? ($configuration['database']['connections'][$default] ?? null) : null;
    $require(is_array($db) && in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true)
        && is_string($db['host'] ?? null) && in_array(strtolower($db['host']), ['localhost', '127.0.0.1', '::1'], true)
        && is_string($db['database'] ?? null) && preg_match('/^quesvi_import_rehearsal_[a-z0-9_]+$/D', $db['database']) === 1
        && empty($db['url']) && empty($db['read']) && empty($db['write']) && empty($db['unix_socket']), 'E_PIPELINE_TARGET_IDENTITY');
    $require(($configuration['cache']['default'] ?? null) === 'array' && ($configuration['session']['driver'] ?? null) === 'array'
        && ($configuration['mail']['default'] ?? null) === 'array' && ($configuration['queue']['default'] ?? null) === 'sync', 'E_PIPELINE_ISOLATION');
    $batchDirectory = dirname($configPath);
    $evidence = [];
    $evidenceHashes = [];
    foreach (['backup' => 'backup-result.json', 'writer' => 'target-rehearsal-result.json', 'concurrency' => 'concurrency-result.json'] as $name => $filename) {
        $path = realpath($batchDirectory.'/'.$filename);
        $require(is_string($path) && dirname($path) === $batchDirectory && ! is_link($batchDirectory.'/'.$filename), 'E_PIPELINE_EVIDENCE_BOUNDARY');
        $json = file_get_contents($path);
        $evidence[$name] = json_decode((string) $json, true, 128, JSON_THROW_ON_ERROR);
        $evidenceHashes[$name] = hash('sha256', (string) $json);
        $require(is_array($evidence[$name]), 'E_PIPELINE_EVIDENCE_REQUIRED');
    }
    $backup = $evidence['backup'];
    $require(($backup['status'] ?? null) === 'backup_restore_verified', 'E_PIPELINE_BACKUP_REQUIRED');
    foreach (['backup_verified', 'isolated_restore_verified', 'source_integrity_verified', 'code_media_verified', 'private_temporary_files_removed'] as $flag) {
        $require(($backup[$flag] ?? false) === true, 'E_PIPELINE_BACKUP_REQUIRED');
    }
    $require(($backup['isolated_config_sha256'] ?? null) === hash_file('sha256', $configPath)
        && $normal((string) ($backup['isolated_config_cache'] ?? '')) === $normal($configPath), 'E_PIPELINE_CONFIG_EVIDENCE');
    foreach ([['database_archive_path', 'database.qenc', 'database_dump_encrypted_sha256'],
        ['project_archive_path', 'project-media.qenc', 'project_archive_encrypted_sha256']] as [$pathKey, $fallback, $hashKey]) {
        $archive = realpath((string) ($backup[$pathKey] ?? $batchDirectory.'/'.$fallback));
        $require(is_string($archive) && dirname($archive) === $batchDirectory && ! is_link($archive)
            && hash_file('sha256', $archive) === ($backup[$hashKey] ?? null), 'E_PIPELINE_BACKUP_CHANGED');
    }
    $require(($evidence['writer']['status'] ?? null) === 'isolated_target_writer_checks_passed'
        && ($evidence['writer']['batch_recovery'] ?? null) === 'tested_with_native_dependency_hold'
        && ($evidence['writer']['synthetic_rows_retained'] ?? -1) === 0
        && ($evidence['concurrency']['concurrency_verified'] ?? false) === true
        && ($evidence['concurrency']['recovery_verified'] ?? false) === true
        && ($evidence['concurrency']['cleanup_verified'] ?? false) === true, 'E_PIPELINE_PRIOR_REHEARSAL_REQUIRED');
    require dirname(__DIR__).'/vendor/autoload.php';
    $implementationFingerprint = ImportReadinessEvidence::implementationFingerprint();
    $schemaFingerprint = QuestionUnitEligibility::schemaFingerprint();
    foreach (['writer', 'concurrency'] as $name) {
        $require(($evidence[$name]['implementation_fingerprint'] ?? null) === $implementationFingerprint
            && ($evidence[$name]['schema_fingerprint'] ?? null) === $schemaFingerprint, 'E_PIPELINE_STALE_REHEARSAL');
    }
    $require(ob_get_length() === 0, 'E_PIPELINE_OUTPUT_REJECTED');
    $runDirectory = $batchDirectory.'/pipeline-'.bin2hex(random_bytes(16));
    foreach (['', '/source', '/state', '/runtime', '/runtime/storage', '/runtime/storage/framework',
        '/runtime/storage/framework/cache', '/runtime/storage/framework/cache/data', '/runtime/storage/framework/sessions',
        '/runtime/storage/framework/views', '/runtime/storage/logs'] as $suffix) {
        if (! is_dir($runDirectory.$suffix) && ! mkdir($runDirectory.$suffix, 0700, true)) { throw new RuntimeException('E_PIPELINE_PRIVATE_STATE'); }
    }
    $setEnvironment('APP_CONFIG_CACHE', $configPath); $setEnvironment('APP_ENV', 'testing'); $setEnvironment('APP_DEBUG', 'false');
    foreach (['APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php',
        'APP_ROUTES_CACHE' => 'routes.php', 'APP_EVENTS_CACHE' => 'events.php'] as $name => $filename) {
        $setEnvironment($name, $runDirectory.'/runtime/'.$filename);
    }
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->useStoragePath($runDirectory.'/runtime/storage');
    $app->make(Kernel::class)->bootstrap();
    Log::swap(new Psr\Log\NullLogger());
    set_error_handler(static function (): never { throw new RuntimeException('E_PIPELINE_RUNTIME'); });
    $require($app->environment('testing') && config('database.default') === $default, 'E_PIPELINE_ENVIRONMENT');
    Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake(); Event::fake();
    $connection = DB::connection($default);
    $effective = $connection->getConfig();
    $require(in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
        && ($effective['host'] ?? null) === $db['host'] && ($effective['database'] ?? null) === $db['database']
        && (string) ($effective['port'] ?? '') === (string) ($db['port'] ?? '')
        && empty($effective['url']) && empty($effective['read']) && empty($effective['write']) && empty($effective['unix_socket']), 'E_PIPELINE_TARGET_IDENTITY');
    $connection->disableQueryLog(); $connection->unsetEventDispatcher();
    $selected = $connection->selectOne('SELECT DATABASE() AS selected_database');
    $require(is_object($selected) && hash_equals($db['database'], (string) $selected->selected_database)
        && $connection->transactionLevel() === 0, 'E_PIPELINE_TARGET_IDENTITY');
    $writer = new HistoricalDiscussionWriter(); $writer->assertLocalSchemaReady();
    $trackedTables = ['users', 'questions', 'answers', 'answer_comments', 'question_likes', 'answer_likes', 'comment_likes',
        'imported_discussion_authors', 'discussion_import_batches', 'discussion_import_files', 'discussion_import_records',
        'discussion_import_counters', 'historical_answer_like_baselines', 'discussion_import_units',
        'discussion_import_batch_files', 'discussion_import_unit_conflicts'];
    foreach ($trackedTables as $table) {
        $row = $connection->selectOne('SELECT ENGINE AS table_engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
        $require(is_object($row) && strtolower((string) $row->table_engine) === 'innodb', 'E_PIPELINE_ENGINE');
    }
    $triggerRow = $connection->selectOne('SELECT COUNT(*) AS aggregate FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('.implode(',', array_fill(0, count($trackedTables), '?')).')', $trackedTables);
    $require(is_object($triggerRow) && (int) $triggerRow->aggregate === 0, 'E_PIPELINE_TRIGGERS');
    $snapshot = static function () use ($connection, $trackedTables): array {
        $counts = []; foreach ($trackedTables as $table) { $counts[$table] = (int) $connection->table($table)->count(); } return $counts;
    };
    $before = $snapshot();
    $profile = ImportProfile::fromJson(file_get_contents(dirname(__DIR__).'/docs/discussion-import/local-structural-import-profile.json'));

    $stage = 'fabricated_scanner';
    $canary = 'FABRICATED_PIPELINE_CANARY_'.bin2hex(random_bytes(12));
    $text = "QUESTION 9001 — fabricated boundary one 😀\r\nH1: Fabricated H1 title one 😀\r\nAsked: 3 February 2025\r\nFixtureField: ".$canary."\r\nAsked by: Synthetic Asker\r\nFabricated context one.\r\nNote: visible question context.\r\nAnswer 1 — Élodie Example — ▲ 11 — 2025-02-03 — fabricated header extra one\r\nFabricated answer one.\r\n@@Malformed — Fabricated unresolved direct reply. — 2025-02-04\r\nQUESTION 9001 — fabricated boundary two ï\r\nH1: Fabricated H1 title two ï\r\nAsked: 4 February 2025\r\nFabricated context two.\r\nAnswer 1 — ▲ 0 — 2025/02/04 — fabricated header extra two\r\nFabricated absent-author answer.\r\nbare_reply — Fabricated recognized direct reply. — 2025-02-05\r\n";
    $encoded = iconv('UTF-8', 'UTF-16LE', $text);
    $require(is_string($encoded), 'E_PIPELINE_FIXTURE_ENCODING');
    $sourcePath = $runDirectory.'/source/'.$canary.'.txt';
    $sourceBytes = "\xFF\xFE".$encoded;
    $privateWrite($sourcePath, $sourceBytes);
    $sourceHash = hash('sha256', $sourceBytes);
    $scanner = new PrivateStructuralScan();
    $scan = $scanner->run($runDirectory.'/source', $runDirectory.'/state', 0, $profile->hash);
    $require(($scan['counts']['question_candidates'] ?? -1) === 2
        && ($scan['counts']['question_units_source_validated'] ?? -1) === 2
        && ($scan['counts']['answer_candidates'] ?? -1) === 2 && ($scan['counts']['reply_candidates'] ?? -1) === 2
        && ($scan['source_integrity_verified'] ?? false) === true, 'E_PIPELINE_SOURCE_VALIDATION');

    $stage = 'isolated_gate_evidence';
    $targetFingerprint = hash('sha256', implode('|', [$connection->getDriverName(), strtolower((string) $effective['host']),
        (string) ($effective['port'] ?? ''), (string) $effective['database']]));
    $gates = ['evidence_scope' => 'isolated_fabricated_pipeline', 'profile_hash' => $profile->hash,
        'schema_fingerprint' => $schemaFingerprint, 'implementation_fingerprint' => $implementationFingerprint,
        'target_fingerprint' => $targetFingerprint];
    $verified = [
        'fresh_backup_verified' => ($backup['backup_verified'] ?? false) === true,
        'isolated_restore_verified' => ($backup['isolated_restore_verified'] ?? false) === true,
        'target_engine_rehearsal_verified' => ($evidence['writer']['status'] ?? null) === 'isolated_target_writer_checks_passed',
        'target_concurrency_verified' => ($evidence['concurrency']['concurrency_verified'] ?? false) === true,
        'batch_recovery_verified' => ($evidence['concurrency']['recovery_verified'] ?? false) === true,
        'side_effects_suppressed' => ($evidence['concurrency']['native_activity_unchanged'] ?? false) === true
            && ($evidence['writer']['native_activity_changed'] ?? true) === false,
        'import_schema_reviewed' => ($evidence['writer']['schema_fingerprint'] ?? null) === $schemaFingerprint
            && ($evidence['concurrency']['schema_fingerprint'] ?? null) === $schemaFingerprint,
        'pending_migrations_audited' => ($backup['migrations_executed'] ?? -1) === 0
            && in_array($evidence['writer']['import_migrations_applied_to_isolated_clone'] ?? -1, [0, 1, 2], true),
    ];
    $evidenceHash = hash('sha256', json_encode($evidenceHashes, JSON_THROW_ON_ERROR));
    foreach ($verified as $gate => $passed) {
        $require($passed, 'E_PIPELINE_GATE_EVIDENCE'); $gates[$gate] = $passed; $gates[$gate.'_evidence_hash'] = $evidenceHash;
    }
    $key = file_get_contents($runDirectory.'/state/private.key');
    $require(is_string($key) && strlen($key) === 32, 'E_PIPELINE_PRIVATE_KEY');
    $nonce = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt(serialize($gates), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'QuesviImportPrivate:v2');
    $require(is_string($cipher), 'E_PIPELINE_GATE_ENCRYPTION');
    $privateWrite($runDirectory.'/state/safety-gates.enc', $nonce.$tag.$cipher);

    $stage = 'real_commit_service';
    $connection->beginTransaction();
    $service = new LocalDiscussionImport($scanner, $writer);
    $first = $service->commit($runDirectory.'/source', $runDirectory.'/state', $profile);
    $require(($first['status'] ?? null) === 'import_batch_complete' && ($first['units_imported'] ?? -1) === 2
        && ($first['questions_imported'] ?? -1) === 2 && ($first['answers_imported'] ?? -1) === 2
        && ($first['replies_imported'] ?? -1) === 2 && ($first['baselines_imported'] ?? -1) === 2
        && ($first['blocked_units'] ?? -1) === 0 && ($first['failed_or_rolled_back_units'] ?? -1) === 0, 'E_PIPELINE_COMMIT_COUNTS');
    $require(($first['recognized_attributions_imported'] ?? -1) === 3 && ($first['absent_attributions_imported'] ?? -1) === 2
        && ($first['recognition_unresolved_attributions_imported'] ?? -1) === 1, 'E_PIPELINE_ATTRIBUTION_COUNTS');
    $receipts = $connection->table('discussion_import_units')->where('batch_id', $first['batch_id'])->orderBy('id')->get();
    $require($receipts->count() === 2 && $receipts[0]->source_unit_key !== $receipts[1]->source_unit_key, 'E_PIPELINE_OCCURRENCE_IDENTITY');
    $questionIds = $receipts->pluck('question_id')->map(static fn ($id): int => (int) $id)->all();
    $questions = $connection->table('questions')->whereIn('id', $questionIds)->orderBy('id')->get();
    $require($questions->count() === 2 && $questions[0]->title === 'Fabricated H1 title one 😀'
        && $questions[1]->title === 'Fabricated H1 title two ï'
        && $questions[0]->body === "Fabricated context one.\nNote: visible question context."
        && $questions[0]->historical_source_date === '3 February 2025' && $questions[1]->historical_source_date === '4 February 2025'
        && $questions->every(static fn ($row): bool => $row->user_id === null && $row->audience === 'members'
            && $row->historical_date_precision === 'day'), 'E_PIPELINE_TITLE_BODY_DATES');
    $answers = $connection->table('answers')->whereIn('question_id', $questionIds)->orderBy('id')->get();
    $answerIds = $answers->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    $require($answers->count() === 2 && $answers[0]->historical_source_date === '2025-02-03'
        && $answers[1]->historical_source_date === '2025/02/04' && $answers[1]->imported_author_status === 'absent', 'E_PIPELINE_ANSWER_DATES');
    $replies = $connection->table('answer_comments')->whereIn('answer_id', $answerIds)->orderBy('id')->get();
    $require($replies->count() === 2 && (int) $replies[0]->answer_id === $answerIds[0] && (int) $replies[1]->answer_id === $answerIds[1]
        && $replies->every(static fn ($row): bool => $row->parent_id === null && (int) $row->depth === 0 && $row->user_id === null)
        && $replies[0]->imported_author_status === 'recognition_unresolved', 'E_PIPELINE_FLAT_REPLIES');
    $baselines = $connection->table('historical_answer_like_baselines')->whereIn('answer_id', $answerIds)->orderBy('answer_id')->pluck('like_count')->map(static fn ($count): int => (int) $count)->all();
    $require($baselines === [11, 0], 'E_PIPELINE_BASELINES');
    $questionRecord = $connection->table('discussion_import_records')->where('target_type', 'question')->where('target_id', $questionIds[0])->first();
    $privateQuestion = json_decode(Crypt::decryptString($questionRecord->original_payload_cipher), true, 128, JSON_THROW_ON_ERROR);
    $answerRecord = $connection->table('discussion_import_records')->where('target_type', 'answer')->where('target_id', $answerIds[0])->first();
    $privateAnswer = json_decode(Crypt::decryptString($answerRecord->original_payload_cipher), true, 128, JSON_THROW_ON_ERROR);
    $require(($privateQuestion['source_metadata']['unrecognized'][0]['value'] ?? null) === $canary
        && ($privateQuestion['source_metadata']['unrecognized'][0]['boundary_status'] ?? null) === 'proven_metadata_prelude'
        && ($privateQuestion['source_metadata']['boundary_label'] ?? null) === 'fabricated boundary one 😀'
        && ($privateAnswer['ancillary_metadata'][0]['raw'] ?? null) === 'fabricated header extra one', 'E_PIPELINE_PRIVATE_PROVENANCE');
    $afterFirst = $snapshot();
    $retry = $service->commit($runDirectory.'/source', $runDirectory.'/state', $profile);
    $require(($retry['units_imported'] ?? -1) === 0 && ($retry['questions_imported'] ?? -1) === 0
        && ($retry['answers_imported'] ?? -1) === 0 && ($retry['replies_imported'] ?? -1) === 0
        && ($retry['baselines_imported'] ?? -1) === 0 && ($retry['idempotent_skips'] ?? -1) === 2
        && ($retry['failed_or_rolled_back_units'] ?? -1) === 0, 'E_PIPELINE_RETRY');
    $afterRetry = $snapshot();
    foreach (['users', 'questions', 'answers', 'answer_comments', 'question_likes', 'answer_likes', 'comment_likes',
        'historical_answer_like_baselines', 'discussion_import_units', 'discussion_import_records', 'discussion_import_counters', 'imported_discussion_authors'] as $table) {
        $require($afterRetry[$table] === $afterFirst[$table], 'E_PIPELINE_RETRY_DUPLICATES');
    }
    foreach (['users', 'question_likes', 'answer_likes', 'comment_likes'] as $table) {
        $require($afterRetry[$table] === $before[$table], 'E_PIPELINE_NATIVE_ACTIVITY');
    }
    $connection->rollBack();
    $require($connection->transactionLevel() === 0 && $snapshot() === $before, 'E_PIPELINE_FINAL_ROLLBACK');
    $require(hash_file('sha256', $sourcePath) === $sourceHash, 'E_PIPELINE_SOURCE_INTEGRITY');
    foreach (glob($runDirectory.'/state/*') as $artifact) {
        $require(! str_contains((string) file_get_contents($artifact), $canary), 'E_PIPELINE_REDACTION');
    }
    Http::assertNothingSent(); Mail::assertNothingSent(); Mail::assertNothingQueued(); Notification::assertNothingSent(); Queue::assertNothingPushed();
    $checks += 5;
    $require(hash_equals($implementationFingerprint, ImportReadinessEvidence::implementationFingerprint())
        && hash_equals($schemaFingerprint, QuestionUnitEligibility::schemaFingerprint()) && ob_get_length() === 0, 'E_PIPELINE_STALE_OR_OUTPUT');
    $emit(['status' => 'isolated_target_pipeline_checks_passed', 'pipeline_verified' => true, 'checks' => $checks,
        'implementation_fingerprint' => $implementationFingerprint, 'schema_fingerprint' => $schemaFingerprint,
        'fabricated_questions_exercised' => 2, 'fabricated_answers_exercised' => 2, 'fabricated_replies_exercised' => 2,
        'fabricated_baselines_exercised' => 2, 'unchanged_retry_skips' => 2, 'synthetic_rows_retained' => 0,
        'source_integrity_verified' => true, 'target_clone_only' => true, 'target_ready' => true, 'commit_ready' => false,
        'working_database_access' => false, 'real_source_access' => false]);
} catch (Throwable $failure) {
    if ($connection !== null) {
        try { while ($connection->transactionLevel() > 0) { $connection->rollBack(); } } catch (Throwable) {}
    }
    $code = $failure instanceof RuntimeException && preg_match('/^E_PIPELINE_[A-Z_]+$/D', $failure->getMessage()) === 1
        ? $failure->getMessage() : 'E_PIPELINE_CHECK_FAILED';
    $emit(['status' => 'isolated_target_pipeline_failed', 'pipeline_verified' => false, 'code' => $code,
        'stage' => $stage, 'checks' => $checks, 'target_clone_only' => true, 'target_ready' => false, 'commit_ready' => false,
        'working_database_access' => false, 'real_source_access' => false]);
    exit(1);
} finally { restore_error_handler(); }
