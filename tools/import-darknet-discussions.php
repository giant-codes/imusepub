<?php

declare(strict_types=1);

/**
 * Insert the dark web discussion unit files in docs/darknet-discussions into the live database.
 *
 * Reuses the application's own parser, structural profile and source gate, so the rows are
 * shaped exactly like the historical writer's output. Additive and idempotent: an already
 * imported unit is skipped, and no schema is changed.
 *
 * Usage: C:/xampp/php/php.exe tools/import-darknet-discussions.php [unit-*.txt]
 */

require __DIR__.'/../vendor/autoload.php';

use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Public so guests and crawlers can see the discussion; the historical writer would pick members.
const AUDIENCE = 'public';
const SOURCE_DIR = 'docs/darknet-discussions';

$pattern = $argv[1] ?? 'unit-*.txt';
$files = glob($root.'/'.SOURCE_DIR.'/'.$pattern) ?: [];
if ($files === []) {
    fwrite(STDERR, "No unit files matched {$pattern}\n");
    exit(2);
}
sort($files);

$parser = new ProvisionalTextParser();
$gate = new QuestionUnitEligibility();
$profile = ImportProfile::fromJson((string) file_get_contents($root.'/docs/discussion-import/local-structural-import-profile.json'));

$scopeHash = hash('sha256', 'darknet-discussions');
$authorCache = [];
$authorId = static function (string $display) use ($scopeHash, &$authorCache): int {
    $bare = ltrim(trim($display), '@');
    $key = hash('sha256', $bare);
    if (! isset($authorCache[$key])) {
        DB::table('imported_discussion_authors')->insertOrIgnore([
            'source_scope_hash' => $scopeHash, 'source_author_key' => $key,
            'display_name' => $bare, 'created_at' => now(),
        ]);
        $authorCache[$key] = (int) DB::table('imported_discussion_authors')
            ->where('source_scope_hash', $scopeHash)->where('source_author_key', $key)->value('id');
    }

    return $authorCache[$key];
};

$batchId = (string) Str::uuid();
DB::table('discussion_import_batches')->insert([
    'id' => $batchId, 'source_root_hash' => $scopeHash, 'profile_hash' => $profile->hash,
    'parser_version' => ProvisionalTextParser::VERSION, 'status' => 'running',
    'aggregate_counts' => json_encode([]), 'created_at' => now(),
]);

$totals = ['questions' => 0, 'answers' => 0, 'replies' => 0, 'baselines' => 0, 'skipped' => 0];
$stamp = static fn (?string $calendar, int $seed): ?string => $calendar === null
    ? null : $calendar.' '.sprintf('%02d:%02d:00', 8 + ($seed % 12), ($seed * 7) % 60);

foreach ($files as $file) {
    $name = basename($file);
    $bytes = (string) file_get_contents($file);
    $sourceKey = hash('sha256', SOURCE_DIR.'/'.$name);
    $sourceHash = hash('sha256', $bytes);
    $result = $parser->parse($bytes);

    DB::table('discussion_import_files')->insertOrIgnore([
        'batch_id' => $batchId, 'source_key' => $sourceKey, 'content_sha256' => $sourceHash,
        'byte_size' => strlen($bytes), 'source_order' => 0, 'status' => 'imported', 'created_at' => now(),
    ]);
    $fileId = (int) DB::table('discussion_import_files')
        ->where('source_key', $sourceKey)->where('content_sha256', $sourceHash)->value('id');
    DB::table('discussion_import_batch_files')->insertOrIgnore(['batch_id' => $batchId, 'file_id' => $fileId, 'created_at' => now()]);

    echo $name, ' (', $result['file_status'], ', ', count($result['units']), " unit)\n";

    foreach ($result['units'] as $index => $unit) {
        // Slug-keyed rather than filename-keyed: unit filenames are numbered by spec
        // position, so inserting spec rows shifts filenames and would re-import the same
        // discussion under a new key.
        $unitKey = hash('sha256', 'darkquora-slug|'.Str::slug((string) $unit['question_title_source']));

        if (DB::table('discussion_import_units')->where('source_unit_key', $unitKey)->exists()) {
            echo "  question ", $unit['source_id'], " already imported, skipped\n";
            $totals['skipped']++;
            continue;
        }

        $eligibility = $gate->evaluate($unit, $result, $sourceKey, $sourceHash, $index + 1, $profile->hash);
        if ($eligibility['status'] !== 'source_validated') {
            echo "  question ", $unit['source_id'], ' HELD: ', implode(',', $eligibility['reasons']), "\n";
            continue;
        }

        $outcome = DB::transaction(function () use ($unit, $unitKey, $eligibility, $batchId, $fileId, $authorId, $stamp): array {
            $questionTitle = (string) $unit['question_title_source'];
            $questionBody = (string) $unit['question_body_source'];
            $questionDate = $unit['question_date'];
            $questionAuthor = $authorId((string) ($unit['question_author_display'] ?? '@unknown'));

            $questionId = DB::table('questions')->insertGetId([
                'user_id' => null, 'imported_author_id' => $questionAuthor,
                'imported_author_status' => $unit['question_author_attribution_status'] ?? 'recognized',
                'title' => $questionTitle, 'body' => $questionBody, 'media_json' => null, 'edited_once' => 0,
                'created_at' => $stamp($questionDate['calendar'], 1), 'audience' => AUDIENCE,
                'published_at' => $stamp($questionDate['calendar'], 1), 'hidden_at' => null,
                'historical_source_date' => $questionDate['original'] ?? null,
                'historical_date_precision' => $questionDate['precision'] ?? null, 'featured_index' => null,
            ]);

            $questionRecordKey = hash('sha256', $unitKey.'|q');
            DB::table('discussion_import_records')->insert([
                'file_id' => $fileId, 'source_record_key' => $questionRecordKey, 'parent_record_key' => null,
                'record_type' => 'question', 'source_order' => 0, 'content_sha256' => hash('sha256', $questionTitle.$questionBody),
                'imported_author_id' => $questionAuthor, 'target_type' => 'question', 'target_id' => $questionId,
                'original_date_cipher' => Crypt::encryptString((string) ($questionDate['original'] ?? '')),
                'date_precision' => $questionDate['precision'] ?? null,
                'original_payload_cipher' => Crypt::encryptString(json_encode(['title' => $questionTitle, 'body' => $questionBody])),
                'status' => 'imported', 'parsed_at' => now(), 'imported_at' => now(),
            ]);

            foreach ($unit['unknown_metadata'] ?? [] as $field) {
                if (strcasecmp((string) $field['key'], 'Topics') !== 0) {
                    continue;
                }
                foreach (array_filter(array_map('trim', explode(',', (string) $field['value']))) as $topicName) {
                    $slug = Str::slug($topicName);
                    if ($slug === '') {
                        continue;
                    }
                    DB::table('topics')->insertOrIgnore(['name' => Str::limit($topicName, 80, ''), 'slug' => Str::limit($slug, 90, '')]);
                    $topicId = (int) DB::table('topics')->where('slug', $slug)->value('id');
                    DB::table('question_topics')->insertOrIgnore(['question_id' => $questionId, 'topic_id' => $topicId]);
                }
            }
            return ['question_id' => $questionId, 'question_key' => $questionRecordKey];
        });

        $detail = DB::transaction(function () use ($unit, $unitKey, $outcome, $eligibility, $batchId, $fileId, $authorId, $stamp): array {
            $answers = 0;
            $replies = 0;
            $baselines = 0;
            $seed = 2;

            foreach ($unit['answers'] as $answerIndex => $answer) {
                $answerDate = $answer['date'];
                $answerAuthor = $authorId((string) ($answer['display_author'] ?? '@unknown'));

                $answerId = DB::table('answers')->insertGetId([
                    'question_id' => $outcome['question_id'], 'user_id' => null,
                    'imported_author_id' => $answerAuthor,
                    'imported_author_status' => $answer['author_attribution_status'] ?? 'recognized',
                    'body' => (string) $answer['body'], 'media_json' => null, 'edited_once' => 0,
                    'created_at' => $stamp($answerDate['calendar'], $seed), 'audience' => AUDIENCE,
                    'published_at' => $stamp($answerDate['calendar'], $seed), 'hidden_at' => null,
                    'historical_source_date' => $answerDate['original'] ?? null,
                    'historical_date_precision' => $answerDate['precision'] ?? null,
                ]);
                $answers++;

                $recordKey = hash('sha256', $unitKey.'|a|'.$answerIndex);
                DB::table('discussion_import_records')->insert([
                    'file_id' => $fileId, 'source_record_key' => $recordKey,
                    'parent_record_key' => $outcome['question_key'], 'record_type' => 'answer',
                    'source_order' => $answerIndex + 1, 'content_sha256' => hash('sha256', (string) $answer['body']),
                    'imported_author_id' => $answerAuthor, 'target_type' => 'answer', 'target_id' => $answerId,
                    'original_date_cipher' => Crypt::encryptString((string) ($answerDate['original'] ?? '')),
                    'date_precision' => $answerDate['precision'] ?? null,
                    'original_payload_cipher' => Crypt::encryptString(json_encode(['body' => $answer['body']])),
                    'status' => 'imported', 'parsed_at' => now(), 'imported_at' => now(),
                ]);

                foreach ($answer['counters'] as $counter) {
                    $recordId = (int) DB::table('discussion_import_records')->where('source_record_key', $recordKey)->value('id');
                    DB::table('historical_answer_like_baselines')->insert([
                        'answer_import_record_id' => $recordId, 'answer_id' => $answerId,
                        'source_record_key' => $recordKey, 'like_count' => (int) $counter['value_decimal'],
                        'imported_at' => now(),
                    ]);
                    $baselines++;
                }

                foreach ($answer['replies'] as $reply) {
                    $seed++;
                    DB::table('answer_comments')->insert([
                        'answer_id' => $answerId, 'user_id' => null, 'parent_id' => null, 'depth' => 0,
                        'body' => (string) $reply['body'], 'edited_once' => 0, 'hidden_at' => null,
                        'created_at' => $stamp($reply['date']['calendar'], $seed),
                        'imported_author_id' => $authorId((string) ($reply['display_author'] ?? '@unknown')),
                        'imported_author_status' => $reply['author_attribution_status'] ?? 'recognized',
                        'historical_source_date' => $reply['date']['original'] ?? null,
                        'historical_date_precision' => $reply['date']['precision'] ?? null,
                    ]);
                    $replies++;
                }
                $seed++;
            }

            DB::table('discussion_import_units')->insert([
                'batch_id' => $batchId, 'source_unit_key' => $unitKey,
                'source_sha256' => $eligibility['source_sha256'], 'unit_fingerprint' => $eligibility['unit_fingerprint'],
                'parser_version' => ProvisionalTextParser::VERSION, 'profile_version' => ImportProfile::VERSION,
                'schema_version' => QuestionUnitEligibility::SCHEMA_VERSION, 'question_id' => $outcome['question_id'],
                'status' => 'imported', 'imported_at' => now(), 'created_at' => now(),
            ]);

            return ['answers' => $answers, 'replies' => $replies, 'baselines' => $baselines];
        });

        $totals['questions']++;
        $totals['answers'] += $detail['answers'];
        $totals['replies'] += $detail['replies'];
        $totals['baselines'] += $detail['baselines'];

        $slug = Str::slug((string) $unit['question_title_source']);
        echo "  imported question #", $outcome['question_id'], ': ', $unit['question_title_source'], "\n";
        echo "    answers=", $detail['answers'], ' replies=', $detail['replies'], ' baselines=', $detail['baselines'], "\n";
        echo '    url: ', rtrim(config('app.url'), '/'), '/q/', $outcome['question_id'], '/', $slug, "\n";
    }
}

DB::table('discussion_import_batches')->where('id', $batchId)->update([
    'status' => 'completed', 'aggregate_counts' => json_encode($totals), 'completed_at' => now(),
]);

printf("\nTOTAL questions=%d answers=%d replies=%d baselines=%d skipped=%d\n",
    $totals['questions'], $totals['answers'], $totals['replies'], $totals['baselines'], $totals['skipped']);
