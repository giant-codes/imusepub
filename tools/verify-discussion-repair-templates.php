<?php

declare(strict_types=1);

/** Fabricated templates only. Composer + a manually constructed SQLite memory capsule.
 * No application bootstrap, environment loader, cached config or working DB connection.
 */
use App\DiscussionImport\HistoricalDiscussionWriter;
use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;

require dirname(__DIR__).'/vendor/autoload.php';

ini_set('display_errors', '0');
ini_set('log_errors', '0');
set_error_handler(static function (): never { throw new RuntimeException('E_REPAIR_TEMPLATE_WARNING'); });
$checks = 0;
$stage = 'arguments';
$assert = static function (bool $ok) use (&$checks): void {
    if (! $ok) { throw new RuntimeException('E_REPAIR_TEMPLATE_ASSERTION'); }
    $checks++;
};

final class QuesviRepairTemplateContainer extends Container
{
    public function environment(string ...$names): string|bool
    {
        return $names === [] ? 'testing' : in_array('testing', $names, true);
    }
}

try {
    $assert(PHP_SAPI === 'cli' && $argc === 1);
    $profile = ImportProfile::fromJson((string) file_get_contents(dirname(__DIR__).'/docs/discussion-import/local-structural-import-profile.json'));
    $parser = new ProvisionalTextParser();
    $gate = new QuestionUnitEligibility();
    $paths = [
        '01-complete-question.txt' => [2, 3],
        '02-answer-ancillary-header.txt' => [1, 1],
        '03-supported-dates.txt' => [5, 5],
        '04-direct-reply-headers.txt' => [1, 3],
    ];
    $root = dirname(__DIR__).'/tests/Fixtures/discussion-repair-templates';
    $units = [];
    foreach ($paths as $file => [$answerCount, $replyCount]) {
        $stage = 'parser_and_source_gate';
        $bytes = (string) file_get_contents($root.'/'.$file);
        $analysis = $parser->parse($bytes);
        $assert(count($analysis['units']) === 1 && $analysis['outside'] === []);
        $unit = $analysis['units'][0];
        $eligibility = $gate->evaluate($unit, $analysis, hash('sha256', 'fabricated-repair-template|'.$file),
            hash('sha256', $bytes), 1, $profile->hash);
        $assert($eligibility['status'] === 'source_validated' && $eligibility['reasons'] === []);
        $assert($unit['source_span_coverage_verified'] === true && $analysis['round_trip_verified'] === true);
        $assert($unit['question_title_source'] === $unit['metadata']['H1'][0]['raw']);
        $assert(count($unit['answers']) === $answerCount);
        $assert($eligibility['record_counts']['replies'] === $replyCount);
        $assert($eligibility['record_counts']['baselines'] === $answerCount);
        $assert($unit['question_date']['status'] === 'calendar_valid' && $unit['question_date']['precision'] === 'day');
        foreach ($unit['answers'] as $answer) {
            $assert($answer['date']['status'] === 'calendar_valid' && $answer['date']['timezone'] === null
                && $answer['date']['timestamp'] === null && $answer['date']['precision'] === 'day');
            foreach ($answer['replies'] as $reply) {
                $assert($reply['date']['status'] === 'calendar_valid' && $reply['date']['timezone'] === null
                    && $reply['date']['timestamp'] === null && $reply['date']['precision'] === 'day');
                $assert($reply['answer_source_id'] === $answer['source_id'] && $reply['parent_reply_id'] === null
                    && $reply['parent_status'] === 'direct_answer' && trim($reply['body']) !== '');
            }
        }
        $units[$file] = [$unit, $eligibility, strlen($bytes)];
    }
    $ancillary = $units['02-answer-ancillary-header.txt'][0];
    $assert($ancillary['unknown_metadata'][0]['boundary_status'] === 'proven_metadata_prelude'
        && $ancillary['unknown_metadata'][0]['value'] === 'Fabricated private metadata value');
    $assert($ancillary['answers'][0]['ancillary_metadata'][0]['raw'] === 'fabricated-ancillary-tag');
    $assert($ancillary['question_body_source'] === 'This is fabricated visible question context.');
    $replyExample = $units['04-direct-reply-headers.txt'][0]['answers'][0]['replies'];
    $assert($replyExample[1]['body'] === "This is the first line of a fabricated reply body following a date-only reply header.\nThis is a continuation of that same fabricated direct reply.");
    $assert(str_contains($replyExample[0]['body'], '@Fabricated_Author')
        && str_contains($replyExample[2]['body'], 'contains — an internal em dash.'));

    $stage = 'date_forms';
    $dateForms = ['2025-02-03', '2025/02/03', '3 February 2025', 'February 3 2025', 'February 3, 2025'];
    $dateAnswers = $units['03-supported-dates.txt'][0]['answers'];
    foreach ($dateForms as $index => $value) {
        $assert($dateAnswers[$index]['date']['original'] === $value
            && $dateAnswers[$index]['date']['calendar'] === '2025-02-03'
            && $dateAnswers[$index]['replies'][0]['date']['original'] === $value);
        $questionVariant = preg_replace('/^Asked: .*$/m', 'Asked: '.$value,
            (string) file_get_contents($root.'/03-supported-dates.txt'));
        $analysis = $parser->parse($questionVariant);
        $assert($gate->evaluate($analysis['units'][0], $analysis, str_repeat('a', 64), hash('sha256', $questionVariant), 1, $profile->hash)['status'] === 'source_validated');
    }
    foreach (['03 February 2025', 'February 03 2025', 'February 03, 2025', '3 fEbRuArY 2025'] as $value) {
        $assert($parser->calendarDate($value)['calendar'] === '2025-02-03');
    }
    foreach (['2025-02-30', '2025/2/03', '3 Feb 2025', '2025-02-03 00:00:00', 'unknown'] as $value) {
        $assert($parser->calendarDate($value)['status'] !== 'calendar_valid');
    }

    $stage = 'sqlite_memory_only';
    $container = new QuesviRepairTemplateContainer();
    Container::setInstance($container);
    Facade::setFacadeApplication($container);
    $capsule = new Manager($container);
    $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true], 'sqlite');
    $container['config']['database.default'] = 'sqlite';
    $container->instance('db', $capsule->getDatabaseManager());
    $container->instance('encrypter', new Encrypter(str_repeat('r', 32), 'AES-256-CBC'));
    $connection = DB::connection();
    $assert($connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === ':memory:');
    $connection->disableQueryLog();
    $connection->unsetEventDispatcher();

    // Synthetic schema mirrors the writer's columns without importing app schema/config.
    $ddl = [
        'CREATE TABLE migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, migration TEXT, batch INTEGER)',
        'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT)',
        'CREATE TABLE questions (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, imported_author_id INTEGER, imported_author_status TEXT, title TEXT, body TEXT, media_json TEXT, edited_once INTEGER DEFAULT 0, created_at TEXT, audience TEXT, published_at TEXT, hidden_at TEXT, historical_source_date TEXT, historical_date_precision TEXT)',
        'CREATE TABLE answers (id INTEGER PRIMARY KEY AUTOINCREMENT, question_id INTEGER, user_id INTEGER, imported_author_id INTEGER, imported_author_status TEXT, body TEXT, media_json TEXT, edited_once INTEGER DEFAULT 0, created_at TEXT, audience TEXT, published_at TEXT, hidden_at TEXT, historical_source_date TEXT, historical_date_precision TEXT)',
        'CREATE TABLE answer_comments (id INTEGER PRIMARY KEY AUTOINCREMENT, answer_id INTEGER, user_id INTEGER, parent_id INTEGER, depth INTEGER DEFAULT 0, body TEXT, edited_once INTEGER DEFAULT 0, hidden_at TEXT, created_at TEXT, imported_author_id INTEGER, imported_author_status TEXT, historical_source_date TEXT, historical_date_precision TEXT)',
        'CREATE TABLE question_likes (user_id INTEGER, question_id INTEGER)',
        'CREATE TABLE answer_likes (user_id INTEGER, answer_id INTEGER)',
        'CREATE TABLE comment_likes (user_id INTEGER, comment_id INTEGER)',
        'CREATE TABLE imported_discussion_authors (id INTEGER PRIMARY KEY AUTOINCREMENT, source_scope_hash TEXT, source_author_key TEXT, display_name TEXT, created_at TEXT, UNIQUE (source_scope_hash, source_author_key))',
        'CREATE TABLE discussion_import_batches (id TEXT PRIMARY KEY, source_root_hash TEXT, profile_hash TEXT, parser_version TEXT, status TEXT, aggregate_counts TEXT, created_at TEXT, completed_at TEXT)',
        'CREATE TABLE discussion_import_files (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_id TEXT, source_key TEXT, content_sha256 TEXT, byte_size INTEGER, source_order INTEGER, status TEXT, question_count INTEGER DEFAULT 0, answer_count INTEGER DEFAULT 0, reply_count INTEGER DEFAULT 0, error_code TEXT, created_at TEXT, completed_at TEXT, UNIQUE (source_key, content_sha256))',
        'CREATE TABLE discussion_import_records (id INTEGER PRIMARY KEY AUTOINCREMENT, file_id INTEGER, source_record_key TEXT UNIQUE, parent_record_key TEXT, record_type TEXT, source_order INTEGER, content_sha256 TEXT, imported_author_id INTEGER, target_type TEXT, target_id INTEGER, original_date_cipher TEXT, date_precision TEXT, original_payload_cipher TEXT, status TEXT, error_code TEXT, parsed_at TEXT, imported_at TEXT)',
        'CREATE TABLE discussion_import_counters (id INTEGER PRIMARY KEY AUTOINCREMENT, import_record_id INTEGER, source_order INTEGER, marker_type TEXT, raw_value INTEGER, mapping_status TEXT, raw_marker_cipher TEXT, created_at TEXT, UNIQUE (import_record_id, source_order))',
        'CREATE TABLE historical_answer_like_baselines (id INTEGER PRIMARY KEY AUTOINCREMENT, answer_import_record_id INTEGER UNIQUE, answer_id INTEGER UNIQUE, source_record_key TEXT UNIQUE, like_count INTEGER, imported_at TEXT)',
        'CREATE TABLE discussion_import_units (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_id TEXT, source_unit_key TEXT UNIQUE, source_sha256 TEXT, unit_fingerprint TEXT, parser_version TEXT, profile_version TEXT, schema_version TEXT, question_id INTEGER, status TEXT, imported_at TEXT, created_at TEXT)',
        'CREATE TABLE discussion_import_batch_files (batch_id TEXT, file_id INTEGER, created_at TEXT, PRIMARY KEY (batch_id, file_id))',
        'CREATE TABLE discussion_import_unit_conflicts (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_id TEXT, source_unit_key TEXT, expected_fingerprint TEXT, observed_fingerprint TEXT, error_code TEXT, created_at TEXT, UNIQUE (batch_id, source_unit_key, error_code))',
    ];
    foreach ($ddl as $statement) { $connection->statement($statement); }
    DB::table('migrations')->insert([
        ['migration' => '2026_10_30_000000_add_private_discussion_import_support', 'batch' => 1],
        ['migration' => '2026_10_30_001000_complete_historical_discussion_import', 'batch' => 1],
    ]);
    $date = static fn (?array $value): ?array => $value === null ? null : [
        'source' => $value['original'], 'original' => $value['original'], 'calendar' => $value['calendar'], 'precision' => $value['precision'],
    ];
    $normalize = static function (array $unit) use ($date): array {
        $answers = [];
        foreach ($unit['answers'] as $answer) {
            $replies = [];
            foreach ($answer['replies'] as $reply) { $replies[] = array_merge($reply, ['date' => $date($reply['date'])]); }
            $answers[] = array_merge($answer, ['date' => $date($answer['date']), 'replies' => $replies]);
        }
        return ['question' => ['source_id' => $unit['source_id'], 'title' => $unit['question_title_source'],
            'body' => $unit['question_body_source'], 'source_author' => $unit['question_author_source'],
            'author_attribution_status' => $unit['question_author_attribution_status'], 'date' => $date($unit['question_date']),
            'source_metadata' => ['recognized' => $unit['metadata'], 'unrecognized' => $unit['unknown_metadata'] ?? [], 'boundary_label' => $unit['boundary_label_source']]],
            'answers' => $answers];
    };
    $writer = new HistoricalDiscussionWriter();
    $writer->assertLocalSchemaReady();
    $stage = 'synthetic_writer_and_retry';
    $retried = 0;
    foreach ($units as $file => [$sourceUnit, $eligibility, $byteSize]) {
        $connection->beginTransaction();
        $batch = $writer->startBatch(hash('sha256', 'fabricated-repair-root'), $profile->hash);
        $fileId = $writer->registerFile($batch, $eligibility['source_key'], $eligibility['source_sha256'], $byteSize, 1, $eligibility['record_counts']);
        $unit = $normalize($sourceUnit);
        $first = $writer->importValidatedUnit($unit, $eligibility, $batch, $fileId);
        $assert($first['status'] === 'imported');
        foreach ($eligibility['record_counts'] as $key => $count) { $assert($first[$key] === $count); }
        $counts = static fn (): array => array_map(static fn (string $table): int => DB::table($table)->count(),
            ['questions', 'answers', 'answer_comments', 'historical_answer_like_baselines', 'discussion_import_records', 'imported_discussion_authors']);
        $beforeRetry = $counts();
        $retry = $writer->importValidatedUnit($unit, $eligibility, $batch, $fileId);
        $assert($retry['status'] === 'idempotent_skip' && $counts() === $beforeRetry);
        $assert($retry['questions'] === 0 && $retry['answers'] === 0 && $retry['replies'] === 0 && $retry['baselines'] === 0);
        $retried++;
        $question = DB::table('questions')->first();
        $assert($question->title === $unit['question']['title'] && $question->body === $unit['question']['body']
            && $question->historical_source_date === $unit['question']['date']['source']
            && $question->historical_date_precision === 'day' && $question->audience === 'members' && $question->user_id === null);
        $answers = DB::table('answers')->orderBy('id')->get();
        foreach ($answers as $index => $row) {
            $answer = $unit['answers'][$index];
            $assert($row->body === $answer['body'] && $row->historical_source_date === $answer['date']['source']
                && $row->historical_date_precision === 'day' && $row->audience === 'members' && $row->user_id === null);
            $assert((int) DB::table('historical_answer_like_baselines')->where('answer_id', $row->id)->value('like_count') === (int) $answer['counters'][0]['value_decimal']);
            foreach (DB::table('answer_comments')->where('answer_id', $row->id)->orderBy('id')->get() as $replyIndex => $reply) {
                $assert($reply->body === $answer['replies'][$replyIndex]['body'] && $reply->parent_id === null
                    && (int) $reply->depth === 0 && $reply->user_id === null
                    && $reply->historical_source_date === $answer['replies'][$replyIndex]['date']['source']);
            }
        }
        foreach (['users', 'question_likes', 'answer_likes', 'comment_likes'] as $table) { $assert(DB::table($table)->count() === 0); }
        if ($file === '02-answer-ancillary-header.txt') {
            $payload = DB::table('discussion_import_records')->where('record_type', 'question')->value('original_payload_cipher');
            $private = json_decode(Crypt::decryptString($payload), true, 128, JSON_THROW_ON_ERROR);
            $assert($private['source_metadata']['unrecognized'][0]['value'] === 'Fabricated private metadata value');
            $payload = DB::table('discussion_import_records')->where('record_type', 'answer')->value('original_payload_cipher');
            $private = json_decode(Crypt::decryptString($payload), true, 128, JSON_THROW_ON_ERROR);
            $assert($private['ancillary_metadata'][0]['raw'] === 'fabricated-ancillary-tag');
        }
        $connection->rollBack();
        $assert($connection->transactionLevel() === 0 && DB::table('questions')->count() === 0
            && DB::table('discussion_import_units')->count() === 0 && DB::table('discussion_import_batches')->count() === 0);
    }
    $assert($connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === ':memory:');
    echo json_encode(['status' => 'fabricated_repair_templates_verified', 'templates' => count($paths),
        'accepted_date_families' => count($dateForms), 'writer_imports_exercised' => count($units), 'unchanged_retry_skips' => $retried,
        'checks' => $checks, 'parser_version' => ProvisionalTextParser::VERSION, 'profile_hash' => $profile->hash,
        'working_database_access' => false, 'real_source_access' => false, 'application_bootstrap' => false,
        'synthetic_database' => 'sqlite_memory', 'synthetic_rows_retained' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $failure) {
    echo json_encode(['status' => 'repair_template_verification_failed', 'code' => 'E_REPAIR_TEMPLATE_CHECK',
        'stage' => $stage, 'checks' => $checks, 'working_database_access' => false, 'real_source_access' => false], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(1);
} finally { restore_error_handler(); }
