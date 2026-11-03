<?php

declare(strict_types=1);

/**
 * Two-process, fabricated-only concurrency check in an approved isolated clone.
 * Never invokes the source scanner or the working importer. A failed run leaves
 * its opaque fixture recovery manifest in the private run directory.
 */

use App\DiscussionImport\HistoricalDiscussionRecovery;
use App\DiscussionImport\HistoricalDiscussionWriter;
use App\DiscussionImport\ImportFormatException;
use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ImportReadinessEvidence;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;
use Illuminate\Contracts\Console\Kernel;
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
$workers = [];
$manifestWritten = false;
$fixtureCommitted = false;
$cleanupVerified = false;
$checks = 0;
$stage = 'configuration';
$workerMode = ($argv[1] ?? null) === '--worker';
$emit = static function (array $result) use (&$finished): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $finished = true;
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
};
register_shutdown_function(static function () use (&$finished, $emit, $workerMode): void {
    $error = error_get_last();
    if (! $finished && is_array($error) && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $emit(['status' => $workerMode ? 'worker_failed' : 'isolated_target_concurrency_failed',
            'code' => 'E_CONCURRENCY_RUNTIME', 'target_ready' => false, 'commit_ready' => false]);
    }
});
set_error_handler(static function (): never {
    throw new RuntimeException('E_CONCURRENCY_RUNTIME');
});
$require = static function (bool $condition, string $code) use (&$checks): void {
    if (! $condition) {
        throw new RuntimeException($code);
    }
    $checks++;
};
$normal = static fn (string $path): string => strtolower(str_replace('\\', '/', rtrim($path, '\\/')));
$writePrivate = static function (string $path, string $bytes): void {
    $stream = fopen($path, 'xb');
    if (! is_resource($stream)) {
        throw new RuntimeException('E_CONCURRENCY_PRIVATE_STATE');
    }
    try {
        if (fwrite($stream, $bytes) !== strlen($bytes) || ! fflush($stream)) {
            throw new RuntimeException('E_CONCURRENCY_PRIVATE_STATE');
        }
    } finally {
        fclose($stream);
    }
};
$setEnvironment = static function (string $name, string $value): void {
    putenv($name.'='.$value);
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
};
$workerOutputSize = static function (array $worker) use ($require): void {
    $bytes = 0;
    foreach (['stdout', 'stderr'] as $name) {
        clearstatcache(true, $worker[$name]);
        $size = filesize($worker[$name]);
        $require(is_int($size) && $size >= 0, 'E_CONCURRENCY_WORKER_OUTPUT');
        $bytes += $size;
    }
    $require($bytes < 65536, 'E_CONCURRENCY_WORKER_OUTPUT');
};
// Closed diagnostic values only; worker text and exception messages never escape.
$diagnoseWorker = static function (array $worker): array {
    $result = ['status' => 'unavailable', 'outcome' => 'unavailable',
        'exit_code' => is_int($worker['exit'] ?? null) ? $worker['exit'] : -1, 'error_bytes' => 0];
    try {
        clearstatcache(true, $worker['stderr']);
        $errorBytes = filesize($worker['stderr']);
        if (is_int($errorBytes) && $errorBytes >= 0) { $result['error_bytes'] = $errorBytes; }
        clearstatcache(true, $worker['stdout']);
        $outputBytes = filesize($worker['stdout']);
        if ($outputBytes === 0) { $result['status'] = 'empty'; return $result; }
        if (! is_int($outputBytes) || $outputBytes < 0 || $outputBytes >= 65536) {
            $result['status'] = 'oversized'; return $result;
        }
        $decoded = json_decode((string) file_get_contents($worker['stdout']), true);
        $result['status'] = is_array($decoded) && in_array($decoded['status'] ?? null, ['worker_complete', 'worker_failed'], true)
            ? $decoded['status'] : 'unrecognized';
        if (is_array($decoded) && in_array($decoded['outcome'] ?? null, ['imported', 'idempotent_skip', 'safe_retry'], true)) {
            $result['outcome'] = $decoded['outcome'];
        }
    } catch (Throwable) { /* Keep only the closed fallback diagnostics. */ }
    return $result;
};

try {
    $require(PHP_SAPI === 'cli' && ($workerMode ? $argc === 7 : $argc === 2), 'E_CONCURRENCY_ARGUMENTS');
    $configArgument = $workerMode ? $argv[2] : $argv[1];
    $configPath = realpath($configArgument);
    $privateRoot = realpath((string) getenv('LOCALAPPDATA').'/QuesviImportPrivate');
    $require(is_string($configPath) && is_string($privateRoot) && is_file($configPath) && ! is_link($configArgument)
        && str_starts_with($normal($configPath), $normal($privateRoot).'/'), 'E_CONCURRENCY_CONFIG_BOUNDARY');
    $config = require $configPath;
    $require(is_array($config) && ($config['app']['env'] ?? null) === 'testing'
        && ($config['app']['debug'] ?? false) === false, 'E_CONCURRENCY_ENVIRONMENT');
    $default = $config['database']['default'] ?? null;
    $db = is_string($default) ? ($config['database']['connections'][$default] ?? null) : null;
    $require(is_array($db) && in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true)
        && is_string($db['host'] ?? null) && in_array(strtolower($db['host']), ['localhost', '127.0.0.1', '::1'], true)
        && is_string($db['database'] ?? null) && preg_match('/^quesvi_import_rehearsal_[a-z0-9_]+$/D', $db['database']) === 1
        && empty($db['url']) && empty($db['read']) && empty($db['write']) && empty($db['unix_socket']), 'E_CONCURRENCY_TARGET_IDENTITY');
    $require(($config['cache']['default'] ?? null) === 'array' && ($config['session']['driver'] ?? null) === 'array'
        && ($config['mail']['default'] ?? null) === 'array' && ($config['queue']['default'] ?? null) === 'sync', 'E_CONCURRENCY_ISOLATION');
    $configDirectory = dirname($configPath);
    $payload = null;
    if ($workerMode) {
        $payloadPath = realpath($argv[3]);
        $require(is_string($payloadPath) && ! is_link($argv[3])
            && str_starts_with($normal($payloadPath), $normal($configDirectory).'/'), 'E_CONCURRENCY_PAYLOAD_BOUNDARY');
        $payloadBytes = file_get_contents($payloadPath);
        $require(is_string($payloadBytes) && strlen($payloadBytes) < 1048576, 'E_CONCURRENCY_PAYLOAD');
        $payload = json_decode($payloadBytes, true, 128, JSON_THROW_ON_ERROR);
        $require(is_array($payload) && ($payload['fixture_type'] ?? null) === 'quesvi_synthetic_concurrency_v1'
            && is_array($payload['unit'] ?? null) && is_array($payload['eligibility'] ?? null)
            && is_string($payload['barrier_token'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $payload['barrier_token']) === 1,
            'E_CONCURRENCY_PAYLOAD');
        $workerId = $argv[6];
        $require(in_array($workerId, ['1', '2'], true), 'E_CONCURRENCY_WORKER_ID');
        $runDirectory = dirname($payloadPath);
        $barrierPath = $runDirectory.'/start.barrier';
        $readyPath = $runDirectory.'/worker-'.$workerId.'.ready';
        $require($normal($argv[4]) === $normal($barrierPath) && $normal($argv[5]) === $normal($readyPath), 'E_CONCURRENCY_PAYLOAD_BOUNDARY');
        $runtimeDirectory = $runDirectory.'/runtime-worker-'.$workerId;
    } else {
        $nonce = bin2hex(random_bytes(16));
        $runDirectory = $configDirectory.'/concurrency-'.$nonce;
        $require(mkdir($runDirectory, 0700), 'E_CONCURRENCY_PRIVATE_STATE');
        $runtimeDirectory = $runDirectory.'/runtime-parent';
    }
    foreach (['', '/storage', '/storage/framework', '/storage/framework/cache', '/storage/framework/cache/data',
        '/storage/framework/sessions', '/storage/framework/views', '/storage/logs'] as $suffix) {
        $path = $runtimeDirectory.$suffix;
        if (! is_dir($path) && ! mkdir($path, 0700, true)) {
            throw new RuntimeException('E_CONCURRENCY_PRIVATE_STATE');
        }
    }
    $require(ob_get_length() === 0, 'E_CONCURRENCY_OUTPUT_REJECTED');
    $setEnvironment('APP_CONFIG_CACHE', $configPath);
    $setEnvironment('APP_ENV', 'testing');
    $setEnvironment('APP_DEBUG', 'false');
    foreach (['APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php',
        'APP_ROUTES_CACHE' => 'routes.php', 'APP_EVENTS_CACHE' => 'events.php'] as $name => $filename) {
        $setEnvironment($name, $runtimeDirectory.'/'.$filename);
    }
    require dirname(__DIR__).'/vendor/autoload.php';
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->useStoragePath($runtimeDirectory.'/storage');
    $app->make(Kernel::class)->bootstrap();
    Log::swap(new Psr\Log\NullLogger());
    set_error_handler(static function (): never {
        throw new RuntimeException('E_CONCURRENCY_RUNTIME');
    });
    $require($app->environment('testing') && config('database.default') === $default, 'E_CONCURRENCY_ENVIRONMENT');
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    Queue::fake();
    Event::fake();
    $connection = DB::connection($default);
    $effective = $connection->getConfig();
    $require(in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
        && ($effective['host'] ?? null) === $db['host'] && (string) ($effective['port'] ?? '') === (string) ($db['port'] ?? '')
        && ($effective['database'] ?? null) === $db['database']
        && empty($effective['url']) && empty($effective['read']) && empty($effective['write']) && empty($effective['unix_socket']), 'E_CONCURRENCY_TARGET_IDENTITY');
    $connection->disableQueryLog();
    $connection->unsetEventDispatcher();
    $selected = $connection->selectOne('SELECT DATABASE() AS selected_database');
    $require(is_object($selected) && hash_equals($db['database'], (string) $selected->selected_database)
        && $connection->transactionLevel() === 0, 'E_CONCURRENCY_TARGET_IDENTITY');
    $writer = new HistoricalDiscussionWriter();
    $writer->assertLocalSchemaReady();
    // A connection-local timeout keeps a failed isolated race bounded; no global setting changes.
    $connection->statement('SET SESSION innodb_lock_wait_timeout = 5');
    $implementationFingerprint = ImportReadinessEvidence::implementationFingerprint();
    $schemaFingerprint = QuestionUnitEligibility::schemaFingerprint();

    if ($workerMode) {
        $require(is_string($payload['implementation_fingerprint'] ?? null)
            && hash_equals($implementationFingerprint, $payload['implementation_fingerprint'])
            && ($payload['eligibility']['schema_fingerprint'] ?? null) === $schemaFingerprint, 'E_CONCURRENCY_STALE_IMPLEMENTATION');
        $stage = 'worker_barrier';
        $writePrivate($readyPath, 'ready');
        $deadline = microtime(true) + 35;
        while (! is_file($barrierPath) && microtime(true) < $deadline) {
            usleep(10000);
            clearstatcache(true, $barrierPath);
        }
        $require(is_file($barrierPath) && hash_equals($payload['barrier_token'], (string) file_get_contents($barrierPath)), 'E_CONCURRENCY_BARRIER');
        $stage = 'worker_import';
        try {
            $result = $writer->importValidatedUnit($payload['unit'], $payload['eligibility'], $payload['batch_id'], (int) $payload['file_id']);
            $outcome = $result['status'] ?? null;
            $require(in_array($outcome, ['imported', 'idempotent_skip'], true), 'E_CONCURRENCY_WORKER_RESULT');
        } catch (ImportFormatException $failure) {
            if ($failure->safeCode !== 'E_IMPORT_TRANSACTION_ROLLED_BACK') {
                throw new RuntimeException('E_CONCURRENCY_WORKER_RESULT');
            }
            $outcome = 'safe_retry';
        }
        $require($connection->transactionLevel() === 0 && ob_get_length() === 0, 'E_CONCURRENCY_WORKER_RESULT');
        $emit(['status' => 'worker_complete', 'outcome' => $outcome]);
        exit(0);
    }

    $stage = 'fixture_preflight';
    $trackedTargets = ['users', 'questions', 'answers', 'answer_comments', 'question_likes', 'answer_likes',
        'comment_likes', 'historical_answer_like_baselines'];
    $engineTables = array_merge($trackedTargets, ['imported_discussion_authors', 'discussion_import_batches', 'discussion_import_files',
        'discussion_import_records', 'discussion_import_counters', 'discussion_import_units', 'discussion_import_batch_files', 'discussion_import_unit_conflicts']);
    foreach ($engineTables as $table) {
        $metadata = $connection->selectOne('SELECT ENGINE AS table_engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
        $require(is_object($metadata) && strtolower((string) $metadata->table_engine) === 'innodb', 'E_CONCURRENCY_ENGINE');
    }
    $placeholders = implode(',', array_fill(0, count($engineTables), '?'));
    $triggers = $connection->selectOne('SELECT COUNT(*) AS aggregate FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('.$placeholders.')', $engineTables);
    $require(is_object($triggers) && (int) $triggers->aggregate === 0, 'E_CONCURRENCY_TRIGGERS');
    $snapshot = static function () use ($connection, $trackedTargets): array {
        $counts = [];
        foreach ($trackedTargets as $table) {
            $counts[$table] = (int) $connection->table($table)->count();
        }
        return $counts;
    };
    $before = $snapshot();
    $identity = static fn (string $role): string => hash('sha256', 'fabricated-concurrency|'.$nonce.'|'.$role);
    $date = ['source' => '3 February 2025', 'original' => '3 February 2025', 'precision' => 'day'];
    $reply = static fn (string $answerId, ?string $author, string $status): array => [
        'answer_source_id' => $answerId, 'parent_reply_id' => null, 'parent_status' => 'direct_answer',
        'source_author' => $author, 'author_attribution_status' => $status, 'body' => 'Fabricated direct concurrency reply.',
        'date' => ['source' => '4 February 2025', 'original' => '4 February 2025', 'precision' => 'day'],
    ];
    $unit = ['question' => ['source_id' => '9001', 'title' => 'Fabricated simultaneous import question',
        'body' => 'Fabricated concurrency body.', 'source_author' => null, 'author_attribution_status' => 'absent', 'date' => $date],
        'answers' => [
            ['source_id' => '1', 'source_author' => 'Élodie 例示', 'author_attribution_status' => 'recognized',
                'body' => 'Fabricated Unicode concurrency answer.', 'date' => $date,
                'counters' => [['mapping' => 'historical_answer_like_baseline_candidate', 'value_decimal' => '11', 'raw' => '▲ 11']],
                'replies' => [$reply('1', null, 'recognition_unresolved')]],
            ['source_id' => '2', 'source_author' => null, 'author_attribution_status' => 'absent',
                'body' => 'Fabricated zero-baseline concurrency answer.', 'date' => $date,
                'counters' => [['mapping' => 'historical_answer_like_baseline_candidate', 'value_decimal' => '0', 'raw' => '▲ 0']],
                'replies' => [$reply('2', '@Synthetic Reply', 'recognized')]],
        ]];
    $eligibility = ['status' => 'source_validated', 'eligibility_version' => QuestionUnitEligibility::VERSION,
        'source_record_key' => $identity('unit'), 'source_sha256' => $identity('source-bytes'),
        'unit_fingerprint' => hash('sha256', json_encode($unit, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
        'profile_hash' => $identity('profile'), 'parser_version' => ProvisionalTextParser::VERSION,
        'profile_version' => ImportProfile::VERSION, 'schema_version' => QuestionUnitEligibility::SCHEMA_VERSION,
        'schema_fingerprint' => QuestionUnitEligibility::schemaFingerprint()];
    $manifestPath = $runDirectory.'/fixture-recovery.json';
    [$batchId, $fileId] = $connection->transaction(static function () use ($writer, $identity, $eligibility, $writePrivate, $manifestPath, &$manifestWritten): array {
        $batch = $writer->startBatch($identity('root'), $identity('profile'));
        $file = $writer->registerFile($batch, $identity('file'), $identity('source-bytes'), 512, 1, ['questions' => 1, 'answers' => 2, 'replies' => 2]);
        $writePrivate($manifestPath, json_encode(['fixture_type' => 'quesvi_synthetic_concurrency_v1', 'batch_id' => $batch,
            'file_id' => $file, 'source_unit_key' => $eligibility['source_record_key'], 'state' => 'recovery_pending'], JSON_THROW_ON_ERROR));
        $manifestWritten = true;
        return [$batch, $file];
    });
    $fixtureCommitted = true;
    $require($connection->transactionLevel() === 0, 'E_CONCURRENCY_FIXTURE_COMMIT');
    $barrierToken = $identity('barrier');
    $payloadPath = $runDirectory.'/fabricated-payload.json';
    $writePrivate($payloadPath, json_encode(['fixture_type' => 'quesvi_synthetic_concurrency_v1', 'unit' => $unit,
        'eligibility' => $eligibility, 'batch_id' => $batchId, 'file_id' => $fileId, 'barrier_token' => $barrierToken,
        'implementation_fingerprint' => $implementationFingerprint], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    $barrierPath = $runDirectory.'/start.barrier';

    $stage = 'workers';
    foreach (['1', '2'] as $workerId) {
        $readyPath = $runDirectory.'/worker-'.$workerId.'.ready';
        $stdoutPath = $runDirectory.'/worker-'.$workerId.'.stdout';
        $stderrPath = $runDirectory.'/worker-'.$workerId.'.stderr';
        $writePrivate($stdoutPath, '');
        $writePrivate($stderrPath, '');
        // Regular files avoid Windows anonymous-pipe reads blocking the barrier.
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $configPath, $payloadPath, $barrierPath, $readyPath, $workerId],
            [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
                1 => ['file', $stdoutPath, 'wb'], 2 => ['file', $stderrPath, 'wb']], $pipes, dirname(__DIR__), null,
            ['bypass_shell' => true, 'create_process_group' => true]);
        $require(is_resource($process), 'E_CONCURRENCY_PROCESS');
        $workers[] = ['process' => $process, 'stdout' => $stdoutPath, 'stderr' => $stderrPath,
            'ready' => $readyPath, 'output' => '', 'error' => '', 'exit' => null];
    }
    $deadline = microtime(true) + 25;
    do {
        $ready = true;
        foreach ($workers as &$worker) {
            $workerOutputSize($worker);
            clearstatcache(true, $worker['ready']);
            if (! is_file($worker['ready'])) {
                $ready = false;
                $state = proc_get_status($worker['process']);
                if (! $state['running']) { $worker['exit'] = (int) $state['exitcode']; }
                $require($state['running'], 'E_CONCURRENCY_WORKER_START');
            }
        }
        unset($worker);
        if (! $ready) {
            usleep(10000);
        }
    } while (! $ready && microtime(true) < $deadline);
    $require($ready, 'E_CONCURRENCY_BARRIER_TIMEOUT');
    $writePrivate($barrierPath, $barrierToken);
    $deadline = microtime(true) + 40;
    do {
        $running = false;
        foreach ($workers as &$worker) {
            $workerOutputSize($worker);
            if ($worker['exit'] === null) {
                $state = proc_get_status($worker['process']);
                if ($state['running']) {
                    $running = true;
                } else {
                    $worker['exit'] = (int) $state['exitcode'];
                }
            }
        }
        unset($worker);
        if ($running) {
            usleep(10000);
        }
    } while ($running && microtime(true) < $deadline);
    $require(! $running, 'E_CONCURRENCY_WORKER_TIMEOUT');
    $outcomes = ['imported' => 0, 'idempotent_skip' => 0, 'safe_retry' => 0];
    foreach ($workers as &$worker) {
        $closed = proc_close($worker['process']);
        $worker['process'] = null;
        if ($worker['exit'] === null || $worker['exit'] === -1) { $worker['exit'] = $closed; }
        $workerOutputSize($worker);
        $worker['output'] = (string) file_get_contents($worker['stdout']);
        $worker['error'] = (string) file_get_contents($worker['stderr']);
        $workerResult = json_decode(trim($worker['output']), true);
        $require($worker['error'] === '' && ($worker['exit'] === 0 || $closed === 0)
            && is_array($workerResult) && array_keys($workerResult) === ['status', 'outcome']
            && $workerResult['status'] === 'worker_complete' && isset($outcomes[$workerResult['outcome']]), 'E_CONCURRENCY_WORKER_OUTPUT');
        $outcomes[$workerResult['outcome']]++;
    }
    unset($worker);
    $require($outcomes['imported'] === 1 && array_sum($outcomes) === 2, 'E_CONCURRENCY_RESULT');

    $stage = 'receipt_verification';
    $require($connection->table('discussion_import_units')->where('source_unit_key', $eligibility['source_record_key'])->count() === 1, 'E_CONCURRENCY_DUPLICATE_UNIT');
    $receipt = $connection->table('discussion_import_units')->where('source_unit_key', $eligibility['source_record_key'])->first();
    $require(is_object($receipt) && $receipt->batch_id === $batchId && $receipt->status === 'imported' && $receipt->question_id !== null, 'E_CONCURRENCY_RECEIPT');
    $questionId = (int) $receipt->question_id;
    $answerIds = $connection->table('answers')->where('question_id', $questionId)->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    $require(count($answerIds) === 2 && $connection->table('questions')->where('id', $questionId)->count() === 1
        && $connection->table('answer_comments')->whereIn('answer_id', $answerIds)->count() === 2
        && $connection->table('discussion_import_records')->where('file_id', $fileId)->count() === 5, 'E_CONCURRENCY_DUPLICATE_TARGET');
    $baselines = $connection->table('historical_answer_like_baselines')->whereIn('answer_id', $answerIds)->orderBy('answer_id')->pluck('like_count')->map(static fn ($count): int => (int) $count)->all();
    $require($baselines === [11, 0], 'E_CONCURRENCY_BASELINES');
    $afterWorkers = $snapshot();
    foreach (['users', 'question_likes', 'answer_likes', 'comment_likes'] as $table) {
        $require($afterWorkers[$table] === $before[$table], 'E_CONCURRENCY_NATIVE_ACTIVITY');
    }
    $retry = $writer->importValidatedUnit($unit, $eligibility, $batchId, $fileId);
    $require(($retry['status'] ?? null) === 'idempotent_skip' && $snapshot() === $afterWorkers, 'E_CONCURRENCY_PARENT_RETRY');

    $stage = 'fixture_recovery';
    $writer->finishFile($fileId, ['questions' => 1, 'answers' => 2, 'replies' => 2]);
    $writer->finishBatch($batchId, ['questions' => 1, 'answers' => 2, 'replies' => 2, 'baselines' => 2]);
    $recovery = new HistoricalDiscussionRecovery($writer);
    $plan = $recovery->plan($batchId);
    $require($plan['safe_units'] === 1 && $plan['held_units'] === 0, 'E_CONCURRENCY_RECOVERY_PLAN');
    $recovered = $recovery->recover($batchId);
    $require($recovered['recovered_units'] === 1 && $recovered['held_units'] === 0
        && $recovered['questions_recovered'] === 1 && $recovered['answers_recovered'] === 2
        && $recovered['replies_recovered'] === 2 && $recovered['baselines_recovered'] === 2, 'E_CONCURRENCY_RECOVERY_RESULT');
    $require($snapshot() === $before, 'E_CONCURRENCY_UNRELATED_TARGETS');
    $receiptAfter = $connection->table('discussion_import_units')->where('source_unit_key', $eligibility['source_record_key'])->first();
    $require(is_object($receiptAfter) && $receiptAfter->status === 'recovered' && $receiptAfter->question_id === null
        && $connection->table('discussion_import_records')->where('file_id', $fileId)->where('status', 'recovered')->count() === 5,
        'E_CONCURRENCY_RECOVERY_AUDIT');
    $cleanupVerified = true;
    $writePrivate($runDirectory.'/fixture-recovered.json', json_encode(['fixture_type' => 'quesvi_synthetic_concurrency_v1',
        'batch_id' => $batchId, 'source_unit_key' => $eligibility['source_record_key'], 'state' => 'recovered_targets_audit_retained'], JSON_THROW_ON_ERROR));
    Http::assertNothingSent();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
    $checks += 5;
    $require(hash_equals($implementationFingerprint, ImportReadinessEvidence::implementationFingerprint())
        && hash_equals($schemaFingerprint, QuestionUnitEligibility::schemaFingerprint()), 'E_CONCURRENCY_STALE_IMPLEMENTATION');
    $require(ob_get_length() === 0, 'E_CONCURRENCY_OUTPUT_REJECTED');
    $emit(['status' => 'isolated_target_concurrency_passed', 'checks' => $checks,
        'implementation_fingerprint' => $implementationFingerprint,
        'schema_fingerprint' => $schemaFingerprint, 'worker_imports' => $outcomes['imported'],
        'worker_idempotent_skips' => $outcomes['idempotent_skip'], 'worker_safe_retries' => $outcomes['safe_retry'],
        'parent_retry' => 'idempotent_skip', 'concurrency' => 'passed', 'batch_recovery' => 'passed',
        'concurrency_verified' => true, 'recovery_verified' => true,
        'cleanup_verified' => true, 'synthetic_target_rows_retained' => 0, 'durable_audit_retained' => true,
        'native_activity_unchanged' => true, 'target_ready' => true, 'commit_ready' => false,
        'readiness_scope' => 'isolated_concurrency_and_recovery', 'working_database_access' => false, 'real_source_access' => false]);
} catch (Throwable $failure) {
    unset($worker);
    foreach ($workers as &$worker) {
        if (is_resource($worker['process'] ?? null)) {
            $state = proc_get_status($worker['process']);
            if ($state['running']) {
                proc_terminate($worker['process']);
            } elseif ($worker['exit'] === null || $worker['exit'] === -1) {
                $worker['exit'] = (int) $state['exitcode'];
            }
            $closed = proc_close($worker['process']);
            if ($worker['exit'] === null || $worker['exit'] === -1) { $worker['exit'] = $closed; }
            $worker['process'] = null;
        }
    }
    unset($worker);
    $code = $failure instanceof RuntimeException && preg_match('/^E_CONCURRENCY_[A-Z_]+$/D', $failure->getMessage()) === 1
        ? $failure->getMessage() : 'E_CONCURRENCY_CHECK_FAILED';
    $emit(['status' => $workerMode ? 'worker_failed' : 'isolated_target_concurrency_failed', 'code' => $code,
        'stage' => $stage, 'checks' => $checks, 'fixture_committed' => $fixtureCommitted,
        'private_recovery_manifest_written' => $manifestWritten, 'fixture_recovery_pending' => $fixtureCommitted && ! $cleanupVerified,
        'worker_diagnostics' => array_map($diagnoseWorker, $workers),
        'target_ready' => false, 'commit_ready' => false, 'working_database_access' => false, 'real_source_access' => false]);
    exit(1);
} finally {
    restore_error_handler();
}
