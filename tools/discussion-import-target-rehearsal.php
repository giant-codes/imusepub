<?php

declare(strict_types=1);

/**
 * Isolated target-engine rehearsal with fabricated records only.
 * Run only after connection permission, protected backup and isolated restore checks.
 * The supplied cached configuration must identify a private rehearsal database.
 * Import DDL remains in that isolated database; every fabricated row is rolled back.
 */

use App\DiscussionImport\HistoricalDiscussionWriter;
use App\DiscussionImport\HistoricalDiscussionRecovery;
use App\DiscussionImport\ImportFormatException;
use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;
use App\DiscussionImport\ImportReadinessEvidence;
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
$connection = null;
$checks = 0;
$migrationsApplied = 0;
$stage = 'configuration';

$emit = static function (array $result) use (&$finished): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $finished = true;
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
};
register_shutdown_function(static function () use (&$finished, $emit): void {
    $error = error_get_last();
    if (! $finished && is_array($error) && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $emit(['status' => 'isolated_target_rehearsal_failed', 'code' => 'E_REHEARSAL_RUNTIME',
            'working_database_access' => false, 'real_source_access' => false, 'target_ready' => false, 'commit_ready' => false]);
    }
});
set_error_handler(static function (): never {
    throw new RuntimeException('E_REHEARSAL_RUNTIME');
});

$require = static function (bool $condition, string $code) use (&$checks): void {
    if (! $condition) {
        throw new RuntimeException($code);
    }
    $checks++;
};
$normal = static fn (string $path): string => strtolower(str_replace('\\', '/', rtrim($path, '\\/')));
$setEnvironment = static function (string $name, string $value): void {
    putenv($name.'='.$value);
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
};

try {
    $require(PHP_SAPI === 'cli' && $argc === 2, 'E_REHEARSAL_ARGUMENTS');
    $configPath = realpath($argv[1]);
    $privateRoot = realpath((string) getenv('LOCALAPPDATA').'/QuesviImportPrivate');
    $require(is_string($configPath) && is_string($privateRoot) && is_file($configPath)
        && ! is_link($argv[1]) && str_starts_with($normal($configPath), $normal($privateRoot).'/'), 'E_REHEARSAL_CONFIG_BOUNDARY');
    $config = require $configPath;
    $require(is_array($config) && ($config['app']['env'] ?? null) === 'testing'
        && ($config['app']['debug'] ?? false) === false, 'E_REHEARSAL_ENVIRONMENT');
    $default = $config['database']['default'] ?? null;
    $db = is_string($default) ? ($config['database']['connections'][$default] ?? null) : null;
    $require(is_array($db) && in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true)
        && is_string($db['host'] ?? null)
        && in_array(strtolower($db['host']), ['localhost', '127.0.0.1', '::1'], true)
        && is_string($db['database'] ?? null)
        && preg_match('/^quesvi_import_rehearsal_[a-z0-9_]+$/D', $db['database']) === 1
        && empty($db['url']) && empty($db['read']) && empty($db['write']) && empty($db['unix_socket']), 'E_REHEARSAL_TARGET_IDENTITY');
    $require(($config['cache']['default'] ?? null) === 'array'
        && ($config['session']['driver'] ?? null) === 'array'
        && ($config['mail']['default'] ?? null) === 'array'
        && ($config['queue']['default'] ?? null) === 'sync', 'E_REHEARSAL_ISOLATION');
    $require(ob_get_length() === 0, 'E_REHEARSAL_OUTPUT_REJECTED');

    $runRoot = dirname($configPath);
    foreach (['storage', 'storage/framework', 'storage/framework/cache', 'storage/framework/cache/data',
        'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $directory) {
        $path = $runRoot.'/'.$directory;
        if (! is_dir($path) && ! mkdir($path, 0700, true)) {
            throw new RuntimeException('E_REHEARSAL_ISOLATION');
        }
    }
    $setEnvironment('APP_CONFIG_CACHE', $configPath);
    $setEnvironment('APP_ENV', 'testing');
    $setEnvironment('APP_DEBUG', 'false');
    foreach (['APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php',
        'APP_ROUTES_CACHE' => 'routes.php', 'APP_EVENTS_CACHE' => 'events.php'] as $name => $filename) {
        $setEnvironment($name, $runRoot.'/'.$filename);
    }

    require dirname(__DIR__).'/vendor/autoload.php';
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->useStoragePath($runRoot.'/storage');
    $app->make(Kernel::class)->bootstrap();
    // This command never passes caught errors to the console exception reporter.
    Log::swap(new Psr\Log\NullLogger());
    set_error_handler(static function (): never {
        throw new RuntimeException('E_REHEARSAL_RUNTIME');
    });
    $require($app->environment('testing') && config('database.default') === $default
        && config('database.connections.'.$default.'.database') === $db['database'], 'E_REHEARSAL_TARGET_IDENTITY');
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    Queue::fake();
    Event::fake();

    $stage = 'destination';
    $connection = DB::connection($default);
    $effective = $connection->getConfig();
    $require(in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
        && ($effective['host'] ?? null) === $db['host']
        && (string) ($effective['port'] ?? '') === (string) ($db['port'] ?? '')
        && ($effective['database'] ?? null) === $db['database']
        && empty($effective['url']) && empty($effective['read']) && empty($effective['write'])
        && empty($effective['unix_socket']), 'E_REHEARSAL_TARGET_IDENTITY');
    $connection->disableQueryLog();
    $connection->unsetEventDispatcher();
    $selected = $connection->selectOne('SELECT DATABASE() AS selected_database');
    $require(is_object($selected) && hash_equals($db['database'], (string) $selected->selected_database), 'E_REHEARSAL_TARGET_IDENTITY');
    $require($connection->transactionLevel() === 0, 'E_REHEARSAL_TRANSACTION_STATE');
    $implementationFingerprint = ImportReadinessEvidence::implementationFingerprint();
    $schemaFingerprint = QuestionUnitEligibility::schemaFingerprint();
    foreach (['questions', 'answers', 'answer_comments', 'users', 'migrations', 'question_likes', 'answer_likes', 'comment_likes'] as $table) {
        $require($connection->getSchemaBuilder()->hasTable($table), 'E_REHEARSAL_BASE_SCHEMA');
    }

    $stage = 'import_migrations';
    $migrationNames = ['2026_10_30_000000_add_private_discussion_import_support',
        '2026_10_30_001000_complete_historical_discussion_import'];
    $batch = (int) $connection->table('migrations')->max('batch') + 1;
    foreach ($migrationNames as $migrationName) {
        if (! $connection->table('migrations')->where('migration', $migrationName)->exists()) {
            $migration = require dirname(__DIR__).'/database/migrations/'.$migrationName.'.php';
            $migration->up();
            $connection->table('migrations')->insert(['migration' => $migrationName, 'batch' => $batch]);
            $migrationsApplied++;
        }
    }

    $trackedTables = ['users', 'questions', 'answers', 'answer_comments', 'question_likes', 'answer_likes', 'comment_likes',
        'imported_discussion_authors', 'discussion_import_batches', 'discussion_import_files', 'discussion_import_records',
        'discussion_import_counters', 'historical_answer_like_baselines', 'discussion_import_units',
        'discussion_import_batch_files', 'discussion_import_unit_conflicts'];
    foreach ($trackedTables as $table) {
        $require($connection->getSchemaBuilder()->hasTable($table), 'E_REHEARSAL_IMPORT_SCHEMA');
        $metadata = $connection->selectOne('SELECT ENGINE AS table_engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
        $require(is_object($metadata) && strtolower((string) $metadata->table_engine) === 'innodb', 'E_REHEARSAL_ENGINE');
    }
    $placeholders = implode(',', array_fill(0, count($trackedTables), '?'));
    $triggers = $connection->selectOne('SELECT COUNT(*) AS aggregate FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('.$placeholders.')', $trackedTables);
    $require(is_object($triggers) && (int) $triggers->aggregate === 0, 'E_REHEARSAL_DATABASE_TRIGGERS');
    $writer = new HistoricalDiscussionWriter();
    $writer->assertLocalSchemaReady();
    $snapshot = static function () use ($connection, $trackedTables): array {
        $counts = [];
        foreach ($trackedTables as $table) {
            $counts[$table] = (int) $connection->table($table)->count();
        }
        return $counts;
    };
    $originalCounts = $snapshot();

    $stage = 'fabricated_writer';
    $connection->beginTransaction();
    $nonce = bin2hex(random_bytes(16));
    $identity = static fn (string $role): string => hash('sha256', 'fabricated-target-rehearsal|'.$nonce.'|'.$role);
    $profileHash = $identity('profile');
    $batchId = $writer->startBatch($identity('root'), $profileHash);
    $fileId = $writer->registerFile($batchId, $identity('file'), $identity('source-bytes'), 512, 1,
        ['questions' => 1, 'answers' => 2, 'replies' => 2]);
    $date = ['source' => '3 February 2025', 'original' => '3 February 2025', 'precision' => 'day'];
    $reply = static fn (string $answerId, ?string $author, string $status, string $body): array => [
        'answer_source_id' => $answerId, 'parent_reply_id' => null, 'parent_status' => 'direct_answer',
        'source_author' => $author, 'author_attribution_status' => $status, 'body' => $body,
        'date' => ['source' => '4 February 2025', 'original' => '4 February 2025', 'precision' => 'day'],
    ];
    $unit = [
        'question' => ['source_id' => '9001', 'title' => 'Fabricated target-engine question',
            'body' => 'Fabricated question body for isolated rehearsal.', 'source_author' => 'Synthetic Asker',
            'author_attribution_status' => 'recognized', 'date' => $date, 'source_metadata' => ['fabricated' => true]],
        'answers' => [
            ['source_id' => '1', 'source_author' => 'Élodie 例示', 'author_attribution_status' => 'recognized',
                'body' => 'Fabricated Unicode answer body.', 'date' => $date,
                'counters' => [['mapping' => 'historical_answer_like_baseline_candidate', 'value_decimal' => '11', 'raw' => '▲ 11']],
                'replies' => [$reply('1', null, 'recognition_unresolved', 'Fabricated unresolved-author direct reply.')]],
            ['source_id' => '2', 'source_author' => null, 'author_attribution_status' => 'absent',
                'body' => 'Fabricated absent-author answer body.', 'date' => $date,
                'counters' => [['mapping' => 'historical_answer_like_baseline_candidate', 'value_decimal' => '0', 'raw' => '▲ 0']],
                'replies' => [$reply('2', '@Synthetic Reply', 'recognized', 'Fabricated recognized-author direct reply.')]],
        ],
    ];
    $eligibility = ['status' => 'source_validated', 'eligibility_version' => QuestionUnitEligibility::VERSION,
        'source_record_key' => $identity('unit'), 'source_sha256' => $identity('source-bytes'),
        'unit_fingerprint' => hash('sha256', json_encode($unit, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
        'profile_hash' => $profileHash, 'parser_version' => ProvisionalTextParser::VERSION,
        'profile_version' => ImportProfile::VERSION, 'schema_version' => QuestionUnitEligibility::SCHEMA_VERSION,
        'schema_fingerprint' => QuestionUnitEligibility::schemaFingerprint()];
    $result = $writer->importValidatedUnit($unit, $eligibility, $batchId, $fileId);
    $require($result === ['status' => 'imported', 'questions' => 1, 'answers' => 2, 'replies' => 2, 'baselines' => 2], 'E_REHEARSAL_WRITER_RESULT');
    $receipt = $connection->table('discussion_import_units')->where('source_unit_key', $eligibility['source_record_key'])->first();
    $require(is_object($receipt), 'E_REHEARSAL_RECEIPT');
    $questionId = (int) $receipt->question_id;
    $answers = $connection->table('answers')->where('question_id', $questionId)->orderBy('id')->get();
    $require($answers->count() === 2, 'E_REHEARSAL_RECORD_COUNTS');
    $question = $connection->table('questions')->where('id', $questionId)->first();
    $require(is_object($question) && $question->user_id === null && $question->audience === 'members'
        && $question->historical_source_date === $date['source'] && $question->historical_date_precision === 'day', 'E_REHEARSAL_VISIBILITY_DATES');
    $knownAuthor = $connection->table('imported_discussion_authors')->where('id', $answers[0]->imported_author_id)->value('display_name');
    $require($knownAuthor === 'Élodie 例示' && $answers[1]->user_id === null
        && $answers[1]->imported_author_id === null && $answers[1]->imported_author_status === 'absent', 'E_REHEARSAL_ATTRIBUTION');
    $answerIds = $answers->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    $replies = $connection->table('answer_comments')->whereIn('answer_id', $answerIds)->orderBy('id')->get();
    $require($replies->count() === 2 && $replies->every(static fn ($row): bool => $row->parent_id === null
        && (int) $row->depth === 0 && $row->user_id === null), 'E_REHEARSAL_REPLY_OWNERSHIP');
    $require($replies[0]->imported_author_id === null && $replies[0]->imported_author_status === 'recognition_unresolved', 'E_REHEARSAL_ATTRIBUTION');
    $baselines = $connection->table('historical_answer_like_baselines')->whereIn('answer_id', $answerIds)->orderBy('answer_id')->pluck('like_count')->map(static fn ($count): int => (int) $count)->all();
    $require($baselines === [11, 0], 'E_REHEARSAL_BASELINES');
    $afterImport = $snapshot();
    foreach (['users', 'question_likes', 'answer_likes', 'comment_likes'] as $table) {
        $require($afterImport[$table] === $originalCounts[$table], 'E_REHEARSAL_NATIVE_ACTIVITY');
    }

    $stage = 'idempotence';
    $retry = $writer->importValidatedUnit($unit, $eligibility, $batchId, $fileId);
    $require(($retry['status'] ?? null) === 'idempotent_skip' && $snapshot() === $afterImport, 'E_REHEARSAL_RETRY');

    $stage = 'later_edit_conflict';
    $connection->table('answers')->where('id', $answers[0]->id)->update(['body' => 'Fabricated later native edit.']);
    $conflict = false;
    try {
        $writer->importValidatedUnit($unit, $eligibility, $batchId, $fileId);
    } catch (ImportFormatException $failure) {
        $conflict = $failure->safeCode === 'E_IMPORT_SOURCE_CONFLICT';
    }
    $require($conflict && $snapshot() === $afterImport, 'E_REHEARSAL_EDIT_CONFLICT');
    $connection->table('answers')->where('id', $answers[0]->id)->update(['body' => $unit['answers'][0]['body']]);

    $stage = 'unit_rollback';
    $brokenUnit = $unit;
    $brokenUnit['answers'][1]['body'] = '';
    $brokenEligibility = $eligibility;
    $brokenEligibility['source_record_key'] = $identity('broken-unit');
    $brokenEligibility['unit_fingerprint'] = hash('sha256', json_encode($brokenUnit, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    $rolledBack = false;
    try {
        $writer->importValidatedUnit($brokenUnit, $brokenEligibility, $batchId, $fileId);
    } catch (ImportFormatException $failure) {
        $rolledBack = $failure->safeCode === 'E_IMPORT_REQUIRED_CONTENT';
    }
    $require($rolledBack && $snapshot() === $afterImport && $connection->transactionLevel() === 1, 'E_REHEARSAL_UNIT_ROLLBACK');
    $writer->finishFile($fileId, ['questions' => 1, 'answers' => 2, 'replies' => 2]);
    $writer->finishBatch($batchId, ['questions' => 1, 'answers' => 2, 'replies' => 2, 'baselines' => 2]);

    $stage = 'batch_recovery';
    $recovery = new HistoricalDiscussionRecovery($writer);
    $plan = $recovery->plan($batchId);
    $require($plan['safe_units'] === 1 && $plan['held_units'] === 0
        && $plan['questions_eligible'] === 1 && $plan['answers_eligible'] === 2
        && $plan['replies_eligible'] === 2 && $plan['baselines_eligible'] === 2, 'E_REHEARSAL_RECOVERY_PLAN');
    $stage = 'recovery_fixture_user';
    $fixtureUserId = $connection->table('users')->insertGetId([
        'username' => 'qvr_'.substr($nonce, 0, 16), 'email' => 'recovery-'.$nonce.'@example.invalid',
        'password' => password_hash('Synthetic-Recovery-Only-123!', PASSWORD_BCRYPT),
        'email_verified_at' => now(), 'created_at' => now(),
    ]);
    $stage = 'recovery_fixture_question';
    $unrelatedQuestionId = $connection->table('questions')->insertGetId([
        'user_id' => $fixtureUserId, 'title' => 'Unrelated fabricated recovery control',
        'body' => 'This fabricated native question must survive batch recovery.',
        'media_json' => null, 'edited_once' => 0, 'created_at' => now(),
        'audience' => 'members', 'published_at' => now(), 'hidden_at' => null,
    ]);
    $stage = 'recovery_native_dependency';
    $fixtureLike = ['user_id' => $fixtureUserId, 'answer_id' => $answerIds[0]];
    $connection->table('answer_likes')->insert($fixtureLike + ['created_at' => now()]);
    $heldPlan = $recovery->plan($batchId);
    $require($heldPlan['safe_units'] === 0 && $heldPlan['held_units'] === 1
        && ($heldPlan['reason_code_counts']['E_RECOVERY_NATIVE_DEPENDENCY'] ?? 0) === 1, 'E_REHEARSAL_RECOVERY_NATIVE_HOLD');
    $heldRecovery = $recovery->recover($batchId);
    $require($heldRecovery['recovered_units'] === 0 && $heldRecovery['held_units'] === 1
        && $connection->table('answer_likes')->where($fixtureLike)->exists()
        && $connection->table('questions')->where('id', $questionId)->exists(), 'E_REHEARSAL_RECOVERY_NATIVE_PRESERVED');
    // Remove only the exact like created by this fabricated scenario, never native data.
    $require($connection->table('answer_likes')->where($fixtureLike)->delete() === 1, 'E_REHEARSAL_RECOVERY_FIXTURE');
    $recovered = $recovery->recover($batchId);
    $require($recovered['recovered_units'] === 1 && $recovered['held_units'] === 0
        && $recovered['questions_recovered'] === 1 && $recovered['answers_recovered'] === 2
        && $recovered['replies_recovered'] === 2 && $recovered['baselines_recovered'] === 2, 'E_REHEARSAL_RECOVERY_RESULT');
    $require(! $connection->table('questions')->where('id', $questionId)->exists()
        && ! $connection->table('answers')->whereIn('id', $answerIds)->exists()
        && ! $connection->table('answer_comments')->whereIn('answer_id', $answerIds)->exists()
        && ! $connection->table('historical_answer_like_baselines')->whereIn('answer_id', $answerIds)->exists()
        && $connection->table('questions')->where('id', $unrelatedQuestionId)->where('user_id', $fixtureUserId)->exists(), 'E_REHEARSAL_RECOVERY_SCOPE');
    $recoveredReceipt = $connection->table('discussion_import_units')->where('source_unit_key', $eligibility['source_record_key'])->first();
    $require(is_object($recoveredReceipt) && $recoveredReceipt->question_id === null && $recoveredReceipt->status === 'recovered'
        && $connection->table('discussion_import_records')->where('file_id', $fileId)->where('status', 'recovered')->count() === 5
        && $connection->table('discussion_import_counters')->whereIn('import_record_id', $connection->table('discussion_import_records')->where('file_id', $fileId)->pluck('id'))->count() === 2,
        'E_REHEARSAL_RECOVERY_AUDIT');
    $recoveryRetry = $recovery->recover($batchId);
    $require($recoveryRetry['already_recovered_units'] === 1 && $recoveryRetry['recovered_units'] === 0, 'E_REHEARSAL_RECOVERY_RETRY');

    Http::assertNothingSent();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
    $checks += 5;
    $connection->rollBack();
    $require($connection->transactionLevel() === 0 && $snapshot() === $originalCounts, 'E_REHEARSAL_FINAL_ROLLBACK');
    $require(hash_equals($implementationFingerprint, ImportReadinessEvidence::implementationFingerprint())
        && hash_equals($schemaFingerprint, QuestionUnitEligibility::schemaFingerprint()), 'E_REHEARSAL_STALE_IMPLEMENTATION');
    $require(ob_get_length() === 0, 'E_REHEARSAL_OUTPUT_REJECTED');

    $emit(['status' => 'isolated_target_writer_checks_passed', 'checks' => $checks,
        'implementation_fingerprint' => $implementationFingerprint,
        'schema_fingerprint' => $schemaFingerprint,
        'import_migrations_applied_to_isolated_clone' => $migrationsApplied, 'tables_verified_innodb' => count($trackedTables),
        'fabricated_questions_exercised' => 1, 'fabricated_answers_exercised' => 2, 'fabricated_replies_exercised' => 2,
        'fabricated_baselines_exercised' => 2, 'synthetic_rows_retained' => 0, 'native_activity_changed' => false,
        'concurrency' => 'not_tested', 'batch_recovery' => 'tested_with_native_dependency_hold',
        'fabricated_questions_recovered' => 1, 'unrelated_fabricated_question_preserved' => true,
        'target_ready' => false, 'commit_ready' => false,
        'working_database_access' => false, 'real_source_access' => false]);
} catch (Throwable $failure) {
    if ($connection !== null) {
        try {
            while ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        } catch (Throwable) {
            // Never expose a database exception or its bindings.
        }
    }
    $code = $failure instanceof ImportFormatException ? $failure->safeCode
        : ($failure instanceof RuntimeException && preg_match('/^E_REHEARSAL_[A-Z_]+$/D', $failure->getMessage()) === 1
            ? $failure->getMessage() : 'E_REHEARSAL_CHECK_FAILED');
    $emit(['status' => 'isolated_target_rehearsal_failed', 'code' => $code, 'stage' => $stage, 'checks' => $checks,
        'database_error_number' => $failure instanceof PDOException ? (int) ($failure->errorInfo[1] ?? 0) : null,
        'import_migrations_applied_to_isolated_clone' => $migrationsApplied, 'target_ready' => false, 'commit_ready' => false,
        'isolated_schema_may_have_partial_ddl' => $stage === 'import_migrations',
        'concurrency' => 'not_tested', 'batch_recovery' => 'not_tested', 'working_database_access' => false, 'real_source_access' => false]);
    exit(1);
} finally {
    restore_error_handler();
}
