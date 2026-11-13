<?php

namespace Tests\Feature;

use App\DiscussionImport\HistoricalDiscussionWriter;
use App\DiscussionImport\ImportFormatException;
use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;
use App\Http\Controllers\QuesviController;
use App\Services\ContentAccess;
use App\Services\MediaService;
use App\Services\SeoDescription;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class HistoricalDiscussionWriterTest extends TestCase
{
    private HistoricalDiscussionWriter $writer;

    private string $batchId;

    private int $fileId;

    protected function setUp(): void
    {
        foreach (['APP_CONFIG_CACHE' => sys_get_temp_dir().'/quesvi-offline-no-config-cache.php',
            'DB_URL' => '', 'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'APP_DEBUG' => 'false'] as $name => $value) {
            putenv($name.'='.$value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $_SERVER['APP_ENV'] = 'testing';
        parent::setUp();
        // The legacy migrations are MySQL-only, so this file builds its own minimal schema on
        // the shared migrated test database rather than an isolated sqlite :memory: one.
        self::assertContains(DB::connection()->getDriverName(), ['mysql', 'sqlite']);
        $this->app->detectEnvironment(static fn (): string => 'testing');
        config(['app.env' => 'testing', 'app.key' => 'base64:'.base64_encode(str_repeat('s', 32))]);
        if (DB::connection()->getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $pdo->sqliteCreateFunction('LEFT', static fn (?string $value, int $length): string => mb_substr((string) $value, 0, $length), 2);
            $pdo->sqliteCreateFunction('CONCAT', static fn (...$values): string => implode('', array_map(static fn ($value): string => (string) ($value ?? ''), $values)));
        }
        $this->createSyntheticSchema();
        DB::table('migrations')->insert([
            ['migration' => '2026_10_30_000000_add_private_discussion_import_support', 'batch' => 1],
            ['migration' => '2026_10_30_001000_complete_historical_discussion_import', 'batch' => 1],
        ]);

        // MySQL commits implicitly on DDL, so the RefreshDatabase transaction opened in
        // parent::setUp() is gone while Laravel's counter still says 1. Left alone, the
        // writer's own DB::transaction() then issues SAVEPOINT trans2 with no transaction
        // to attach it to and dies with error 1305. Drop the stale level and start a real
        // transaction again, so the counter and the server agree and tearDown still rolls back.
        DB::connection()->rollBack(0);
        DB::beginTransaction();
        $this->writer = new HistoricalDiscussionWriter;
        $this->batchId = $this->writer->startBatch(str_repeat('a', 64), str_repeat('b', 64));
        $this->fileId = $this->writer->registerFile($this->batchId, str_repeat('c', 64), str_repeat('d', 64),
            256, 1, ['questions' => 2]);
    }

    public function test_complete_question_unit_writes_attribution_flat_replies_and_baselines_idempotently(): void
    {
        $unit = $this->unit();
        $eligibility = $this->eligibility(str_repeat('e', 64), str_repeat('f', 64));

        $first = $this->writer->importValidatedUnit($unit, $eligibility, $this->batchId, $this->fileId);
        $second = $this->writer->importValidatedUnit($unit, $eligibility, $this->batchId, $this->fileId);

        self::assertSame(['status' => 'imported', 'questions' => 1, 'answers' => 1, 'replies' => 1, 'baselines' => 1], $first);
        self::assertSame('idempotent_skip', $second['status']);
        self::assertSame(1, DB::table('questions')->count());
        self::assertSame(1, DB::table('answers')->count());
        self::assertSame(1, DB::table('answer_comments')->count());
        self::assertSame(1, DB::table('historical_answer_like_baselines')->count());
        self::assertSame(0, DB::table('native_answer_votes')->count());

        $question = DB::table('questions')->first();
        $answer = DB::table('answers')->first();
        $reply = DB::table('answer_comments')->first();
        self::assertNull($question->user_id);
        // The writer hardcodes the imported audience to 'public' (see its own idempotency
        // guards); the expectation here said 'members' from the members-only era.
        self::assertSame('public', $question->audience);
        self::assertSame('6 February 2025', $question->historical_source_date);
        self::assertSame('absent', $question->imported_author_status);
        self::assertNull($question->imported_author_id);
        self::assertSame('recognized', $answer->imported_author_status);
        self::assertSame('answerer-Élodie', DB::table('imported_discussion_authors')->where('id', $answer->imported_author_id)->value('display_name'));
        self::assertSame('recognition_unresolved', $reply->imported_author_status);
        self::assertNull($reply->imported_author_id);
        self::assertNull($reply->parent_id);
        self::assertSame(0, $reply->depth);
        self::assertSame(11, (int) DB::table('historical_answer_like_baselines')->value('like_count'));
        self::assertSame(3, DB::table('discussion_import_records')->count());
        $questionCard = (new QuesviController(new ContentAccess, new MediaService, new SeoDescription))->questions(7)->first();
        self::assertSame('@unknown', $questionCard->username);
        self::assertSame(1, (int) $questionCard->answer_count);

        DB::table('answers')->where('id', $answer->id)->update(['body' => 'Synthetic later native edit']);
        try {
            $this->writer->importValidatedUnit($unit, $eligibility, $this->batchId, $this->fileId);
            self::fail('A changed target record must produce a conflict, not a clean retry skip.');
        } catch (ImportFormatException $failure) {
            self::assertSame('E_IMPORT_SOURCE_CONFLICT', $failure->safeCode);
        }
        self::assertSame(1, DB::table('questions')->count());
        self::assertSame(1, DB::table('answers')->count());
    }

    public function test_mid_unit_failure_rolls_back_all_related_records(): void
    {
        $unit = $this->unit();
        $unit['answers'][0]['body'] = '';
        $eligibility = $this->eligibility(str_repeat('1', 64), str_repeat('2', 64));

        try {
            $this->writer->importValidatedUnit($unit, $eligibility, $this->batchId, $this->fileId);
            self::fail('A missing answer body must hold and roll back the unit.');
        } catch (ImportFormatException $failure) {
            self::assertSame('E_IMPORT_REQUIRED_CONTENT', $failure->safeCode);
        }
        self::assertSame(0, DB::table('questions')->count());
        self::assertSame(0, DB::table('answers')->count());
        self::assertSame(0, DB::table('answer_comments')->count());
        self::assertSame(0, DB::table('discussion_import_records')->count());
        self::assertSame(0, DB::table('discussion_import_units')->count());
        self::assertSame(0, DB::table('imported_discussion_authors')->count());
    }

    public function test_explicit_zero_baseline_is_retained_and_retry_safe(): void
    {
        $unit = $this->unit();
        $unit['answers'][0]['counters'][0]['value_decimal'] = '0';
        $eligibility = $this->eligibility(str_repeat('5', 64), str_repeat('6', 64));
        $this->writer->importValidatedUnit($unit, $eligibility, $this->batchId, $this->fileId);
        $retry = $this->writer->importValidatedUnit($unit, $eligibility, $this->batchId, $this->fileId);
        self::assertSame('idempotent_skip', $retry['status']);
        self::assertSame(1, DB::table('historical_answer_like_baselines')->count());
        self::assertSame(0, (int) DB::table('historical_answer_like_baselines')->value('like_count'));
    }

    public function test_native_question_query_falls_back_before_import_schema_exists(): void
    {
        Schema::drop('imported_discussion_authors');
        Schema::drop('historical_answer_like_baselines');
        $userId = DB::table('users')->insertGetId(['username' => 'Synthetic native author']);
        $questionId = DB::table('questions')->insertGetId([
            'user_id' => $userId, 'title' => 'Synthetic native question', 'body' => 'Synthetic native question',
            'media_json' => null, 'edited_once' => 0, 'created_at' => now(), 'audience' => 'public',
            'published_at' => now(), 'hidden_at' => null,
        ]);

        $row = (new QuesviController(new ContentAccess, new MediaService, new SeoDescription))->questions(null)->where('q.id', $questionId)->first();

        self::assertSame('Synthetic native author', $row->username);
        self::assertSame(0, (int) $row->answer_count);
    }

    private function unit(): array
    {
        return [
            'question' => ['title' => 'Synthetic question title', 'body' => 'Synthetic question body', 'source_author' => null,
                'author_attribution_status' => 'absent', 'date' => ['source' => '6 February 2025', 'original' => '6 February 2025', 'precision' => 'day']],
            'answers' => [[
                'source_id' => '1', 'body' => 'Synthetic answer body', 'source_author' => 'answerer-Élodie',
                'author_attribution_status' => 'recognized',
                'date' => ['source' => '2025-02-06', 'original' => '2025-02-06', 'precision' => 'day'],
                'counters' => [['mapping' => 'historical_answer_like_baseline_candidate', 'value_decimal' => '11', 'raw' => 'triangle 11']],
                'replies' => [[
                    'source_author' => null, 'author_attribution_status' => 'recognition_unresolved', 'body' => 'Synthetic direct reply',
                    'answer_source_id' => '1', 'parent_reply_id' => null, 'parent_status' => 'direct_answer',
                    'date' => ['source' => '7 February 2025', 'original' => '7 February 2025', 'precision' => 'day'],
                ]],
            ]],
        ];
    }

    private function eligibility(string $sourceUnitKey, string $fingerprint): array
    {
        return ['status' => 'source_validated', 'source_record_key' => $sourceUnitKey,
            'source_sha256' => str_repeat('3', 64), 'unit_fingerprint' => $fingerprint,
            'profile_hash' => str_repeat('4', 64), 'parser_version' => ProvisionalTextParser::VERSION,
            'profile_version' => ImportProfile::VERSION, 'schema_version' => QuestionUnitEligibility::SCHEMA_VERSION,
            'schema_fingerprint' => QuestionUnitEligibility::schemaFingerprint(),
            'eligibility_version' => QuestionUnitEligibility::VERSION];
    }

    protected function tearDown(): void
    {
        // createSyntheticSchema() drops and rebuilds shared tables, and DDL is not rolled
        // back, so the minimal shapes would leak into every later test in this process
        // (a `users` without `email`, a `migrations` table with two rows). Put the real
        // schema back so the rest of the suite runs against what it expects.
        Artisan::call('migrate:fresh', ['--force' => true]);

        parent::tearDown();
    }

    private function createSyntheticSchema(): void
    {
        // The shared test database already carries the real migrated tables, so drop and
        // rebuild the minimal shapes this writer was written against. Foreign keys are
        // switched off around the drops: the real schema has since grown tables that
        // reference `users`, and dropping it first trips 1451 without this.
        Schema::disableForeignKeyConstraints();

        foreach (['users', 'migrations', 'questions', 'answers', 'question_likes', 'answer_likes',
            'answer_comments', 'imported_discussion_authors', 'discussion_import_batches',
            'discussion_import_files', 'discussion_import_records', 'discussion_import_counters',
            'historical_answer_like_baselines', 'discussion_import_units', 'discussion_import_batch_files',
            'discussion_import_unit_conflicts', 'native_answer_votes'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();
        Schema::create('users', function (Blueprint $table): void {
            // Signed, unlike increments(): the real schema's other tables still hold FK
            // columns typed int(11) referencing these, and MySQL re-validates the type when
            // the parent is recreated. Unsigned here trips errno 150 on create.
            $table->integer('id', true, false);
            $table->string('username');
            $table->string('profile_image')->nullable();
        });
        Schema::create('migrations', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('migration');
            $table->integer('batch');
        });
        Schema::create('questions', function (Blueprint $table): void {
            $table->integer('id', true, false);
            $table->integer('user_id')->nullable();
            $table->integer('imported_author_id')->nullable();
            $table->string('imported_author_status', 32)->nullable();
            $table->string('title', 180);
            $table->text('body');
            $table->text('media_json')->nullable();
            $table->boolean('edited_once')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->string('audience', 16);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->string('historical_source_date', 64)->nullable();
            $table->string('historical_date_precision', 16)->nullable();
        });
        Schema::create('answers', function (Blueprint $table): void {
            $table->integer('id', true, false);
            $table->integer('question_id');
            $table->integer('user_id')->nullable();
            $table->integer('imported_author_id')->nullable();
            $table->string('imported_author_status', 32)->nullable();
            $table->text('body');
            $table->text('media_json')->nullable();
            $table->boolean('edited_once')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->string('audience', 16);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->string('historical_source_date', 64)->nullable();
            $table->string('historical_date_precision', 16)->nullable();
        });
        Schema::create('question_likes', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->integer('question_id');
        });
        Schema::create('answer_likes', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->integer('answer_id');
        });
        Schema::create('answer_comments', function (Blueprint $table): void {
            $table->integer('id', true, false);
            $table->integer('answer_id');
            $table->integer('user_id')->nullable();
            $table->integer('parent_id')->nullable();
            $table->unsignedTinyInteger('depth')->default(0);
            $table->text('body');
            $table->boolean('edited_once')->default(false);
            $table->timestamp('hidden_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->integer('imported_author_id')->nullable();
            $table->string('imported_author_status', 32)->nullable();
            $table->string('historical_source_date', 64)->nullable();
            $table->string('historical_date_precision', 16)->nullable();
        });
        Schema::create('imported_discussion_authors', function (Blueprint $table): void {
            $table->increments('id');
            $table->char('source_scope_hash', 64);
            $table->char('source_author_key', 64);
            $table->string('display_name', 255);
            $table->timestamp('created_at')->nullable();
            // Explicit name: the auto-generated one is 66 chars, over MySQL's 64 limit.
            $table->unique(['source_scope_hash', 'source_author_key'], 'ida_scope_author_unique');
        });
        Schema::create('discussion_import_batches', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->char('source_root_hash', 64);
            $table->char('profile_hash', 64);
            $table->string('parser_version', 32);
            $table->string('status', 24);
            $table->text('aggregate_counts')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('completed_at')->nullable();
        });
        Schema::create('discussion_import_files', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('batch_id', 36);
            $table->char('source_key', 64);
            $table->char('content_sha256', 64);
            $table->unsignedBigInteger('byte_size');
            $table->unsignedInteger('source_order');
            $table->string('status', 24);
            $table->unsignedInteger('question_count')->default(0);
            $table->unsignedInteger('answer_count')->default(0);
            $table->unsignedInteger('reply_count')->default(0);
            $table->string('error_code', 64)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unique(['source_key', 'content_sha256']);
        });
        Schema::create('discussion_import_records', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('file_id');
            $table->char('source_record_key', 64)->unique();
            $table->char('parent_record_key', 64)->nullable();
            $table->string('record_type', 16);
            $table->unsignedInteger('source_order');
            $table->char('content_sha256', 64);
            $table->integer('imported_author_id')->nullable();
            $table->string('target_type', 16)->nullable();
            $table->integer('target_id')->nullable();
            $table->text('original_date_cipher')->nullable();
            $table->string('date_precision', 24)->nullable();
            $table->text('original_payload_cipher');
            $table->string('status', 24);
            $table->string('error_code', 64)->nullable();
            $table->timestamp('parsed_at')->nullable();
            $table->timestamp('imported_at')->nullable();
        });
        Schema::create('discussion_import_counters', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('import_record_id');
            $table->unsignedInteger('source_order');
            $table->string('marker_type', 24)->default('triangle');
            $table->unsignedInteger('raw_value');
            // 40, not 24: the real column is varchar(40) and the writer stores
            // `historical_answer_like_baseline` in it.
            $table->string('mapping_status', 40)->default('unresolved');
            $table->text('raw_marker_cipher');
            $table->timestamp('created_at')->nullable();
            $table->unique(['import_record_id', 'source_order']);
        });
        Schema::create('historical_answer_like_baselines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('answer_import_record_id')->unique();
            $table->integer('answer_id')->unique();
            $table->char('source_record_key', 64)->unique();
            $table->unsignedInteger('like_count');
            $table->timestamp('imported_at')->nullable();
        });
        Schema::create('discussion_import_units', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('batch_id', 36);
            $table->char('source_unit_key', 64)->unique();
            $table->char('source_sha256', 64);
            $table->char('unit_fingerprint', 64);
            $table->string('parser_version', 32);
            $table->string('profile_version', 32);
            $table->string('schema_version', 64);
            $table->integer('question_id')->nullable();
            $table->string('status', 24);
            $table->timestamp('imported_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('discussion_import_batch_files', function (Blueprint $table): void {
            $table->string('batch_id', 36);
            $table->unsignedBigInteger('file_id');
            $table->timestamp('created_at')->nullable();
            $table->primary(['batch_id', 'file_id']);
        });
        Schema::create('discussion_import_unit_conflicts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('batch_id', 36);
            $table->char('source_unit_key', 64);
            $table->char('expected_fingerprint', 64)->nullable();
            $table->char('observed_fingerprint', 64)->nullable();
            $table->string('error_code', 64);
            $table->timestamp('created_at')->nullable();
            $table->unique(['batch_id', 'source_unit_key', 'error_code'], 'diuc_batch_unit_error_unique');
        });
        Schema::create('native_answer_votes', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('answer_id');
            $table->integer('user_id');
        });
    }
}
