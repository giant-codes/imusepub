<?php

declare(strict_types=1);

/** Cleans only identified fabricated concurrency units in the exact rehearsal clone. */
use App\DiscussionImport\HistoricalDiscussionRecovery;
use App\DiscussionImport\HistoricalDiscussionWriter;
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
$lock = null;
$connection = null;
$seen = $cleaned = $recoveredCount = 0;
$stage = 'arguments';
$emit = static function (array $result) use (&$finished): void {
    while (ob_get_level() > 0) { ob_end_clean(); }
    $finished = true;
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL);
};
register_shutdown_function(static function () use (&$finished, $emit): void {
    if (! $finished) { $emit(['status' => 'fixture_cleanup_failed', 'code' => 'E_FIXTURE_RUNTIME']); }
});
set_error_handler(static function (): never { throw new RuntimeException('E_FIXTURE_RUNTIME'); });
$require = static function (bool $ok, string $code): void { if (! $ok) { throw new RuntimeException($code); } };
$normal = static fn (string $path): string => strtolower(str_replace('\\', '/', rtrim($path, '\\/')));
$readJson = static function (string $path) use ($require): array {
    $require(is_file($path) && ! is_link($path) && filesize($path) < 1048576, 'E_FIXTURE_MANIFEST');
    $value = json_decode((string) file_get_contents($path), true, 128, JSON_THROW_ON_ERROR);
    $require(is_array($value), 'E_FIXTURE_MANIFEST');
    return $value;
};
$setEnvironment = static function (string $key, string $value): void {
    putenv($key.'='.$value); $_ENV[$key] = $value; $_SERVER[$key] = $value;
};

try {
    $require(PHP_SAPI === 'cli' && $argc === 3 && $argv[2] === '--workers-stopped', 'E_FIXTURE_WORKERS_STOPPED_REQUIRED');
    $configPath = realpath($argv[1]);
    $privateRoot = 'c:/users/kikom/appdata/local/quesviimportprivate';
    $require(is_string($configPath) && ! is_link($argv[1])
        && preg_match('~^'.preg_quote($privateRoot, '~').'/backups/b-[a-f0-9]{24}/isolated-config-v-[a-f0-9]{24}\.php$~D', $normal($configPath)) === 1,
        'E_FIXTURE_CONFIG_BOUNDARY');
    $batchDirectory = dirname($configPath);
    $require(! is_link($batchDirectory), 'E_FIXTURE_CONFIG_BOUNDARY');
    $config = require $configPath;
    $require(is_array($config) && ($config['app']['env'] ?? null) === 'testing'
        && ($config['app']['debug'] ?? null) === false, 'E_FIXTURE_ENVIRONMENT');
    $default = $config['database']['default'] ?? null;
    $db = $config['database']['connections']['mysql'] ?? null;
    $require($default === 'mysql' && array_keys($config['database']['connections'] ?? []) === ['mysql']
        && is_array($db) && ($db['driver'] ?? null) === 'mysql'
        && in_array(strtolower((string) ($db['host'] ?? '')), ['localhost', '127.0.0.1', '::1'], true)
        && ($db['database'] ?? null) === 'quesvi_import_rehearsal_311eb8477d296e33'
        && empty($db['url']) && empty($db['read']) && empty($db['write']) && empty($db['unix_socket'])
        && empty($db['prefix']), 'E_FIXTURE_TARGET');
    $require(($config['cache']['default'] ?? null) === 'array' && ($config['session']['driver'] ?? null) === 'array'
        && ($config['mail']['default'] ?? null) === 'array' && ($config['queue']['default'] ?? null) === 'sync', 'E_FIXTURE_ISOLATION');
    $lockPath = $batchDirectory.'/fixture-cleanup.lock';
    $require(! is_link($lockPath), 'E_FIXTURE_CONFIG_BOUNDARY');
    $lock = fopen($lockPath, 'c+b');
    $require(is_resource($lock) && flock($lock, LOCK_EX | LOCK_NB), 'E_FIXTURE_BUSY');
    $runtime = $batchDirectory.'/fixture-cleanup-runtime';
    foreach (['', '/storage', '/storage/framework', '/storage/framework/cache', '/storage/framework/cache/data',
        '/storage/framework/views', '/storage/framework/sessions', '/storage/logs'] as $suffix) {
        $require(! is_link($runtime.$suffix), 'E_FIXTURE_CONFIG_BOUNDARY');
        if (! is_dir($runtime.$suffix)) { $require(mkdir($runtime.$suffix, 0700), 'E_FIXTURE_PRIVATE_STATE'); }
    }
    $setEnvironment('APP_CONFIG_CACHE', $configPath); $setEnvironment('APP_ENV', 'testing'); $setEnvironment('APP_DEBUG', 'false');
    foreach (['APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php',
        'APP_ROUTES_CACHE' => 'routes.php', 'APP_EVENTS_CACHE' => 'events.php'] as $key => $file) { $setEnvironment($key, $runtime.'/'.$file); }
    require dirname(__DIR__).'/vendor/autoload.php';
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->useStoragePath($runtime.'/storage');
    $app->make(Kernel::class)->bootstrap();
    Log::swap(new Psr\Log\NullLogger());
    set_error_handler(static function (): never { throw new RuntimeException('E_FIXTURE_RUNTIME'); });
    $require($app->environment('testing') && config('database.default') === 'mysql', 'E_FIXTURE_ENVIRONMENT');
    Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake(); Event::fake();
    $connection = DB::connection();
    $connection->disableQueryLog(); $connection->unsetEventDispatcher();
    $effective = $connection->getConfig();
    $require(($effective['driver'] ?? null) === 'mysql' && ($effective['host'] ?? null) === $db['host']
        && (string) ($effective['port'] ?? '') === (string) ($db['port'] ?? '')
        && ($effective['database'] ?? null) === $db['database'] && empty($effective['url'])
        && empty($effective['read']) && empty($effective['write']) && empty($effective['unix_socket']), 'E_FIXTURE_TARGET');
    $require($connection->selectOne('SELECT DATABASE() AS selected_database')->selected_database === $db['database']
        && $connection->transactionLevel() === 0, 'E_FIXTURE_TARGET');
    $writer = new HistoricalDiscussionWriter(); $writer->assertLocalSchemaReady();
    $recovery = new HistoricalDiscussionRecovery($writer);

    $date = ['source' => '3 February 2025', 'original' => '3 February 2025', 'precision' => 'day'];
    $reply = static fn (string $answerId, ?string $author, string $status): array => [
        'answer_source_id' => $answerId, 'parent_reply_id' => null, 'parent_status' => 'direct_answer',
        'source_author' => $author, 'author_attribution_status' => $status, 'body' => 'Fabricated direct concurrency reply.',
        'date' => ['source' => '4 February 2025', 'original' => '4 February 2025', 'precision' => 'day'],
    ];
    $expectedUnit = ['question' => ['source_id' => '9001', 'title' => 'Fabricated simultaneous import question',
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
    $expectedFingerprint = hash('sha256', json_encode($expectedUnit, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    $stage = 'fixture_identity';
    foreach (glob($batchDirectory.'/concurrency-*', GLOB_ONLYDIR) as $directory) {
        $require(preg_match('/^concurrency-([a-f0-9]{32})$/D', basename($directory), $match) === 1
            && ! is_link($directory) && $normal((string) realpath($directory)) === $normal($directory), 'E_FIXTURE_MANIFEST_BOUNDARY');
        if (! file_exists($directory.'/fixture-recovery.json') && ! file_exists($directory.'/fabricated-payload.json')) { continue; }
        $seen++;
        $manifest = $readJson($directory.'/fixture-recovery.json');
        $payload = $readJson($directory.'/fabricated-payload.json');
        $identity = static fn (string $role): string => hash('sha256', 'fabricated-concurrency|'.$match[1].'|'.$role);
        $batchId = $manifest['batch_id'] ?? null; $fileId = $manifest['file_id'] ?? null;
        $require(($manifest['fixture_type'] ?? null) === 'quesvi_synthetic_concurrency_v1'
            && ($payload['fixture_type'] ?? null) === 'quesvi_synthetic_concurrency_v1'
            && is_string($batchId) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $batchId) === 1
            && is_int($fileId) && $fileId > 0 && ($payload['batch_id'] ?? null) === $batchId && ($payload['file_id'] ?? null) === $fileId
            && ($manifest['source_unit_key'] ?? null) === $identity('unit')
            && ($payload['eligibility']['source_record_key'] ?? null) === $identity('unit')
            && ($payload['eligibility']['source_sha256'] ?? null) === $identity('source-bytes')
            && ($payload['eligibility']['profile_hash'] ?? null) === $identity('profile')
            && ($payload['eligibility']['unit_fingerprint'] ?? null) === $expectedFingerprint
            && ($payload['unit'] ?? null) === $expectedUnit, 'E_FIXTURE_IDENTITY');
        $batchRow = $connection->table('discussion_import_batches')->where('id', $batchId)->first();
        $fileRow = $connection->table('discussion_import_files')->where('id', $fileId)->first();
        $require(is_object($batchRow) && $batchRow->source_root_hash === $identity('root')
            && $batchRow->profile_hash === $identity('profile') && is_object($fileRow) && $fileRow->batch_id === $batchId
            && $fileRow->source_key === $identity('file') && $fileRow->content_sha256 === $identity('source-bytes'), 'E_FIXTURE_OWNERSHIP');
        $receipts = $connection->table('discussion_import_units')->where('batch_id', $batchId)->get();
        $require($receipts->count() <= 1, 'E_FIXTURE_OWNERSHIP');
        foreach ($receipts as $receipt) {
            $require($receipt->source_unit_key === $identity('unit') && $receipt->source_sha256 === $identity('source-bytes')
                && $receipt->unit_fingerprint === $expectedFingerprint, 'E_FIXTURE_OWNERSHIP');
        }
        $require($connection->table('discussion_import_files')->where('batch_id', $batchId)->count() === 1
            && $connection->table('discussion_import_records')->where('file_id', $fileId)->count() === $receipts->count()*5,
            'E_FIXTURE_OWNERSHIP');
        $marker = $directory.'/fixture-recovered.json';
        if (file_exists($marker)) {
            $recovered = $readJson($marker);
            $require(($recovered['fixture_type'] ?? null) === 'quesvi_synthetic_concurrency_v1'
                && ($recovered['batch_id'] ?? null) === $batchId && ($recovered['source_unit_key'] ?? null) === $identity('unit')
                && ($recovered['state'] ?? null) === 'recovered_targets_audit_retained'
                && $batchRow->status === 'recovered'
                && $receipts->every(static fn ($row): bool => $row->status === 'recovered' && $row->question_id === null), 'E_FIXTURE_RECOVERY_MARKER');
            continue;
        }
        $require(in_array($batchRow->status, ['in_progress', 'failed', 'completed', 'recovery_held', 'recovered'], true), 'E_FIXTURE_BATCH_STATUS');
        if ($batchRow->status === 'in_progress') {
            // The explicit argument acknowledges an external audit that both workers have exited.
            $require($connection->table('discussion_import_batches')->where('id', $batchId)->where('status', 'in_progress')
                ->update(['status' => 'failed']) === 1, 'E_FIXTURE_BATCH_STATUS');
        }
        $stage = 'fixture_recovery';
        $plan = $recovery->plan($batchId);
        $require($plan['held_units'] === 0 && $plan['units_total'] <= 1, 'E_FIXTURE_RECOVERY_HELD');
        $result = $recovery->recover($batchId);
        $require($result['held_units'] === 0 && $result['recovered_units'] <= 1
            && $result['units_total'] === $receipts->count(), 'E_FIXTURE_RECOVERY_HELD');
        $recoveredCount += $result['recovered_units'];
        $markerBytes = json_encode(['fixture_type' => 'quesvi_synthetic_concurrency_v1', 'batch_id' => $batchId,
            'source_unit_key' => $identity('unit'), 'state' => 'recovered_targets_audit_retained'], JSON_THROW_ON_ERROR);
        $stream = fopen($marker, 'xb');
        $require(is_resource($stream), 'E_FIXTURE_PRIVATE_STATE');
        try { $require(fwrite($stream, $markerBytes) === strlen($markerBytes) && fflush($stream), 'E_FIXTURE_PRIVATE_STATE'); }
        finally { fclose($stream); }
        $cleaned++;
        $stage = 'fixture_identity';
    }
    $require(ob_get_length() === 0, 'E_FIXTURE_OUTPUT_REJECTED');
    $emit(['status' => 'isolated_fabricated_fixture_cleanup_verified', 'runs_seen' => $seen,
        'runs_cleaned' => $cleaned, 'fabricated_units_recovered' => $recoveredCount,
        'working_database_access' => false, 'audit_retained' => true]);
} catch (Throwable $failure) {
    $code = $failure instanceof RuntimeException && preg_match('/^E_FIXTURE_[A-Z_]+$/D', $failure->getMessage()) === 1
        ? $failure->getMessage() : 'E_FIXTURE_CLEANUP_FAILED';
    $emit(['status' => 'fixture_cleanup_failed', 'code' => $code, 'stage' => $stage,
        'runs_seen' => $seen, 'runs_cleaned' => $cleaned, 'fabricated_units_recovered' => $recoveredCount,
        'working_database_access' => false]);
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
    restore_error_handler();
}
