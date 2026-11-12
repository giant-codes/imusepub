<?php

declare(strict_types=1);

/**
 * Imports a discussion pack (data/discussions.jsonl) into the local archive.
 *
 * Mirrors the app's own historical import shape: an imported author identity + a provenance
 * record for every post, and likes as historical baselines (never native votes). Real member
 * rows are also created so cards keep their handle, join year and country flag.
 *
 * Idempotent: keyed on discussion_import_units.source_unit_key = sha256('pack|slug').
 *
 * Usage:
 *   php tools/import-crypto-pack.php [--dry-run] [--limit=N] [--pack=crypto] [path\to\discussions.jsonl]
 */

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;
use App\Support\HubPriority;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const DEFAULT_PACK = 'C:/Users/kikom/.cline/data/workspaces/chat/darkquora-crypto/data/discussions.jsonl';
const PACK_SCOPE = 'darkquora-crypto-pack-v1';

$argvList = array_slice($argv, 1);
$dryRun = in_array('--dry-run', $argvList, true);
$limit = 0;
$path = null;
foreach ($argvList as $arg) {
    if (str_starts_with($arg, '--limit=')) {
        $limit = (int) substr($arg, 8);
    } elseif (! str_starts_with($arg, '--')) {
        $path = $arg;
    }
}
$path = $path ?: DEFAULT_PACK;

if (! is_file($path)) {
    fwrite(STDERR, "Pack not found: {$path}\n");
    exit(1);
}

$tz = config('app.timezone') ?: 'UTC';
$now = now();
$scopeHash = hash('sha256', PACK_SCOPE);
$rootHash = hash('sha256', PACK_SCOPE.'|root');
$pw = password_hash('pack-'.PACK_SCOPE, PASSWORD_BCRYPT, ['cost' => 10]);

// Re-running replaces the pack instead of appending: provenance keys are globally unique, so a
// stale record from an earlier run would otherwise collide. `--append` keeps what is there.
if (! in_array('--append', $argvList, true) && ! $dryRun) {
    $removed = packCleanup($scopeHash, $rootHash);
    printf("replace: removed %d questions, %d authors, %d records, %d members\n",
        $removed['questions'], $removed['authors'], $removed['records'], $removed['members']);
}

/** Remove every artefact of a previous run of this pack, in FK-safe order. */
function packCleanup(string $scopeHash, string $rootHash): array
{
    $authorIds = DB::table('imported_discussion_authors')->where('source_scope_hash', $scopeHash)->pluck('id')->all();
    $questionIds = $authorIds ? DB::table('questions')->whereIn('imported_author_id', $authorIds)->pluck('id')->all() : [];
    $memberIds = $questionIds ? DB::table('questions')->whereIn('id', $questionIds)->pluck('user_id')->filter()->unique()->all() : [];
    $batchIds = DB::table('discussion_import_batches')->where('source_root_hash', $rootHash)->pluck('id')->all();
    $fileIds = $batchIds ? DB::table('discussion_import_files')->whereIn('batch_id', $batchIds)->pluck('id')->all() : [];

    if ($questionIds) {
        DB::table('discussion_import_units')->whereIn('question_id', $questionIds)->delete();
        DB::table('questions')->whereIn('id', $questionIds)->delete();
    }
    if ($fileIds) {
        DB::table('discussion_import_records')->whereIn('file_id', $fileIds)->delete();
    }
    if ($authorIds) {
        DB::table('imported_discussion_authors')->whereIn('id', $authorIds)->delete();
    }
    if ($batchIds) {
        DB::table('discussion_import_batch_files')->whereIn('batch_id', $batchIds)->delete();
    }
    if ($fileIds) {
        DB::table('discussion_import_files')->whereIn('id', $fileIds)->delete();
    }
    if ($batchIds) {
        DB::table('discussion_import_batches')->whereIn('id', $batchIds)->delete();
    }
    // Units that outlived their question keep the pack's key space occupied.
    DB::table('discussion_import_units')->whereNotIn('question_id', DB::table('questions')->select('id'))->delete();

    $members = 0;
    foreach (array_chunk($memberIds, 500) as $chunk) {
        $members += DB::table('users')->whereIn('id', $chunk)
            ->whereNotExists(static fn ($q) => $q->selectRaw('1')->from('questions as x')->whereColumn('x.user_id', 'users.id'))
            ->whereNotExists(static fn ($q) => $q->selectRaw('1')->from('answers as x')->whereColumn('x.user_id', 'users.id'))
            ->whereNotExists(static fn ($q) => $q->selectRaw('1')->from('answer_comments as x')->whereColumn('x.user_id', 'users.id'))
            ->delete();
    }

    return ['questions' => count($questionIds), 'authors' => count($authorIds), 'records' => count($fileIds), 'members' => $members];
}

$userCache = [];
$authorCache = [];
$topicCache = [];
$usedSlugs = array_fill_keys(DB::table('questions')->pluck('slug')->filter()->all(), true);
$importedUnits = array_fill_keys(DB::table('discussion_import_units')->pluck('source_unit_key')->all(), true);

function memberRows(string $handle, object $author, string $passwordHash, string $scopeHash, string $tzstring): array
{
    // Reuse an existing member row when the handle is already taken by an earlier import.
    $userId = DB::table('users')->where('username', $handle)->value('id');
    if (! $userId) {
        $joined = Carbon::parse($author->joined_at.' 00:00:00', 'UTC')->setTimezone($tzstring);
        $userId = DB::table('users')->insertGetId([
            'username' => $handle,
            'email' => null,
            'password' => $passwordHash,
            'profile_image' => null,
            'email_verified_at' => $joined,
            'created_at' => $joined,
            'signup_source' => 'imported',
        ]);
        DB::table('user_profile_details')->insertOrIgnore([
            'user_id' => $userId,
            'country_code' => $author->country ?: null,
            'account_status' => 'active',
            'country_locked' => 1,
            'updated_at' => now(),
        ]);
    } else {
        DB::table('user_profile_details')->where('user_id', $userId)->update(['country_code' => $author->country ?: null]);
    }

    $authorKey = hash('sha256', $handle);
    DB::table('imported_discussion_authors')->insertOrIgnore([
        'source_scope_hash' => $scopeHash,
        'source_author_key' => $authorKey,
        'display_name' => $handle,
        'created_at' => now(),
    ]);
    $authorId = (int) DB::table('imported_discussion_authors')
        ->where('source_scope_hash', $scopeHash)->where('source_author_key', $authorKey)->value('id');

    return [(int) $userId, $authorId];
}

/** @return array{0:int,1:int} [user_id, imported_author_id] */
$identity = static function (object $author) use (&$userCache, &$authorCache, $pw, $scopeHash, $tz): array {
    $handle = $author->handle;
    if (! isset($userCache[$handle])) {
        [$userCache[$handle], $authorCache[$handle]] = memberRows($handle, $author, $pw, $scopeHash, $tz);
    }

    return [$userCache[$handle], $authorCache[$handle]];
};

$topicId = static function (string $slug) use (&$topicCache): int {
    $slug = Str::slug($slug);
    if (! isset($topicCache[$slug])) {
        $id = DB::table('topics')->where('slug', $slug)->value('id');
        if (! $id) {
            $id = DB::table('topics')->insertGetId(['name' => $slug, 'slug' => $slug]);
        }
        $topicCache[$slug] = (int) $id;
    }

    return $topicCache[$slug];
};

$stamp = static fn (string $iso): Carbon => Carbon::parse($iso)->setTimezone($tz);

// Provenance records keep the archive explainable: one per question, answer and reply.
$record = static function (int $fileId, string $key, ?string $parentKey, string $type, int $order, string $body, ?int $authorId, string $targetType, int $targetId, string $iso, array $extra = []): int {
    return DB::table('discussion_import_records')->insertGetId([
        'file_id' => $fileId,
        'source_record_key' => $key,
        'parent_record_key' => $parentKey,
        'record_type' => $type,
        'source_order' => $order,
        'content_sha256' => hash('sha256', $body),
        'imported_author_id' => $authorId,
        'target_type' => $targetType,
        'target_id' => $targetId,
        'original_date_cipher' => Crypt::encryptString($iso),
        'date_precision' => 'day',
        'original_payload_cipher' => Crypt::encryptString(json_encode($extra, JSON_UNESCAPED_UNICODE)),
        'status' => 'imported',
        'parsed_at' => now(),
        'imported_at' => now(),
    ]);
};


$lines = array_values(array_filter(array_map('trim', file($path)), static fn ($l) => $l !== ''));
if ($limit > 0) {
    $lines = array_slice($lines, 0, $limit);
}

// The newest slice of the pack opens the landing feed; the next slice sits just under it.
$order = [];
foreach ($lines as $i => $line) {
    $order[] = [$i, (string) (json_decode($line, false, 512, JSON_THROW_ON_ERROR)->created_at ?? '')];
}
usort($order, static fn ($a, $b) => strcmp($b[1], $a[1]));
$priority = [];
foreach ($order as $rank => [$index]) {
    $priority[$index] = $rank < 500 ? HubPriority::PRIORITY : ($rank < 1200 ? HubPriority::BATCH : -1);
}

$batchId = (string) Str::uuid();
$fileKey = hash('sha256', PACK_SCOPE.'|file');
if (! $dryRun) {
    DB::table('discussion_import_batches')->insert([
        'id' => $batchId, 'source_root_hash' => hash('sha256', PACK_SCOPE.'|root'),
        'profile_hash' => hash('sha256', PACK_SCOPE.'|profile'),
        'parser_version' => ProvisionalTextParser::VERSION, 'status' => 'in_progress',
        'aggregate_counts' => json_encode([]), 'created_at' => $now,
    ]);
    $fileId = (int) DB::table('discussion_import_files')->insertGetId([
        'batch_id' => $batchId, 'source_key' => $fileKey, 'content_sha256' => hash_file('sha256', $path),
        'byte_size' => (int) filesize($path), 'source_order' => 1, 'status' => 'importing',
        'question_count' => 0, 'answer_count' => 0, 'reply_count' => 0, 'created_at' => $now,
    ]);
    DB::table('discussion_import_batch_files')->insert(['batch_id' => $batchId, 'file_id' => $fileId, 'created_at' => $now]);
} else {
    DB::beginTransaction();
    $fileId = 1;
}

$counts = ['questions' => 0, 'answers' => 0, 'replies' => 0, 'baselines' => 0, 'skipped' => 0, 'topics' => 0];
$started = microtime(true);

foreach ($lines as $index => $line) {
    $r = json_decode($line, false, 512, JSON_THROW_ON_ERROR);
    $unitKey = hash('sha256', PACK_SCOPE.'|'.$r->slug);
    if (isset($importedUnits[$unitKey])) {
        $counts['skipped']++;
        continue;
    }

    $slug = $r->slug;
    for ($suffix = 2; isset($usedSlugs[$slug]); $suffix++) {
        $slug = $r->slug.'-'.$suffix;
    }
    $usedSlugs[$slug] = true;

    [$qUser, $qAuthor] = $identity($r->author);
    $qCreated = $stamp($r->created_at);
    $questionKey = hash('sha256', PACK_SCOPE.'|'.$r->slug.'|q');
    $hub = $priority[$index] ?? -1;
    $hub = $hub >= 0 ? $hub : HubPriority::forTitle($r->title);

    $questionId = (int) DB::table('questions')->insertGetId([
        'user_id' => $qUser,
        'imported_author_id' => $qAuthor,
        'imported_author_status' => 'recognized',
        'title' => $r->title,
        'slug' => $slug,
        'body' => $r->body,
        'created_at' => $qCreated,
        'updated_at' => $qCreated,
        'published_at' => $qCreated,
        'audience' => 'public',
        'hidden_at' => null,
        'media_json' => null,
        'edited_once' => 0,
        'rank_score' => (int) $r->likes,
        'hub_priority' => $hub,
        'historical_source_date' => Carbon::parse($r->created_at)->format('j F Y'),
        'historical_date_precision' => 'day',
    ]);
    $counts['questions']++;

    DB::table('question_seo')->insertOrIgnore([
        'question_id' => $questionId, 'slug' => $slug,
        'canonical_url' => rtrim((string) config('app.url'), '/').'/'.$slug,
        'noindex' => 0, 'updated_at' => $now,
    ]);
    foreach (array_unique($r->topics) as $chip) {
        DB::table('question_topics')->insertOrIgnore(['question_id' => $questionId, 'topic_id' => $topicId($chip)]);
        $counts['topics']++;
    }
    DB::table('historical_question_like_baselines')->insert([
        'question_id' => $questionId, 'like_count' => (int) $r->likes, 'imported_at' => $now,
    ]);
    $counts['baselines']++;
    $record($fileId, $questionKey, null, 'question', 0, (string) $r->title.' '.(string) $r->body, $qAuthor, 'question', $questionId, (string) $r->created_at, ['slug' => $r->slug, 'likes' => $r->likes]);

    $answerOrder = 0;
    foreach ($r->answers ?? [] as $answer) {
        $answerOrder++;
        [$aUser, $aAuthor] = $identity($answer->author);
        $aCreated = $stamp($answer->created_at);
        $answerId = (int) DB::table('answers')->insertGetId([
            'question_id' => $questionId, 'user_id' => $aUser, 'imported_author_id' => $aAuthor,
            'imported_author_status' => 'recognized', 'body' => $answer->body, 'body_orig' => null,
            'media_json' => null, 'edited_once' => 0, 'created_at' => $aCreated, 'audience' => 'public',
            'published_at' => $aCreated, 'hidden_at' => null,
            'historical_source_date' => Carbon::parse($answer->created_at)->format('j F Y'),
            'historical_date_precision' => 'day',
        ]);
        $counts['answers']++;
        $answerKey = hash('sha256', $questionKey.'|a|'.$answerOrder);
        $answerRecordId = $record($fileId, $answerKey, $questionKey, 'answer', $answerOrder, (string) $answer->body, $aAuthor, 'answer', $answerId, (string) $answer->created_at, ['likes' => $answer->likes]);
        DB::table('historical_answer_like_baselines')->insert([
            'answer_import_record_id' => $answerRecordId, 'answer_id' => $answerId,
            'source_record_key' => $answerKey, 'like_count' => (int) $answer->likes, 'imported_at' => $now,
        ]);
        $counts['baselines']++;

        $replyOrder = 0;
        foreach ($answer->replies ?? [] as $reply) {
            $replyOrder++;
            [$rUser, $rAuthor] = $identity($reply->author);
            $rCreated = $stamp($reply->created_at);
            $commentId = (int) DB::table('answer_comments')->insertGetId([
                'answer_id' => $answerId, 'user_id' => $rUser, 'imported_author_id' => $rAuthor,
                'parent_id' => null, 'depth' => 0, 'body' => $reply->body, 'edited_once' => 0,
                'hidden_at' => null, 'created_at' => $rCreated, 'imported_author_status' => 'recognized',
                'historical_source_date' => Carbon::parse($reply->created_at)->format('j F Y'),
                'historical_date_precision' => 'day',
            ]);
            $counts['replies']++;
            $replyKey = hash('sha256', $answerKey.'|r|'.$replyOrder);
            $record($fileId, $replyKey, $answerKey, 'reply', $answerOrder * 100000 + $replyOrder, (string) $reply->body, $rAuthor, 'comment', $commentId, (string) $reply->created_at, ['likes' => $reply->likes]);
            DB::table('historical_comment_like_baselines')->insert([
                'comment_id' => $commentId, 'like_count' => (int) $reply->likes, 'imported_at' => $now,
            ]);
            $counts['baselines']++;

            foreach ($reply->replies ?? [] as $nested) {
                [$nUser, $nAuthor] = $identity($nested->author);
                $nCreated = $stamp($nested->created_at);
                $nestedId = (int) DB::table('answer_comments')->insertGetId([
                    'answer_id' => $answerId, 'user_id' => $nUser, 'imported_author_id' => $nAuthor,
                    'parent_id' => $commentId, 'depth' => 1, 'body' => $nested->body, 'edited_once' => 0,
                    'hidden_at' => null, 'created_at' => $nCreated, 'imported_author_status' => 'recognized',
                    'historical_source_date' => Carbon::parse($nested->created_at)->format('j F Y'),
                    'historical_date_precision' => 'day',
                ]);
                $counts['replies']++;
                $record($fileId, hash('sha256', $replyKey.'|n|'.$nestedId), $replyKey, 'reply', $answerOrder * 100000 + $replyOrder, (string) $nested->body, $nAuthor, 'comment', $nestedId, (string) $nested->created_at, ['likes' => $nested->likes]);
                DB::table('historical_comment_like_baselines')->insert([
                    'comment_id' => $nestedId, 'like_count' => (int) $nested->likes, 'imported_at' => $now,
                ]);
                $counts['baselines']++;
            }
        }
    }

    DB::table('discussion_import_units')->insertOrIgnore([
        'batch_id' => $batchId, 'source_unit_key' => $unitKey,
        'source_sha256' => hash('sha256', $r->title.$r->body),
        'unit_fingerprint' => hash('sha256', $r->title.$r->body.count($r->answers ?? [])),
        'parser_version' => ProvisionalTextParser::VERSION, 'profile_version' => ImportProfile::VERSION,
        'schema_version' => QuestionUnitEligibility::SCHEMA_VERSION, 'question_id' => $questionId,
        'status' => 'imported', 'imported_at' => $now, 'created_at' => $now,
    ]);

    if ($counts['questions'] % 100 === 0 || in_array('--verbose', $argvList, true)) {
        printf("  q=%d slug=%s answers=%d replies=%d %.1fs\n", $counts['questions'], $slug, $counts['answers'], $counts['replies'], microtime(true) - $started);
        fflush(STDOUT);
    }
}

if ($dryRun) {
    DB::rollBack();
} else {
    DB::table('discussion_import_files')->where('id', $fileId)->update([
        'status' => 'completed', 'question_count' => $counts['questions'],
        'answer_count' => $counts['answers'], 'reply_count' => $counts['replies'], 'completed_at' => now(),
    ]);
    DB::table('discussion_import_batches')->where('id', $batchId)->update([
        'status' => 'completed', 'aggregate_counts' => json_encode($counts), 'completed_at' => now(),
    ]);
}

printf(
    "%s: %d questions, %d answers, %d replies, %d like baselines, %d topic links, %d skipped (%.0fs)\n",
    $dryRun ? 'dry run' : 'imported',
    $counts['questions'], $counts['answers'], $counts['replies'], $counts['baselines'], $counts['topics'], $counts['skipped'],
    microtime(true) - $started
);

if ($dryRun || in_array('--no-post', $argvList, true)) {
    exit(0);
}

// Same post-steps the archive uses: denormalise rank, add confirmations, sanitise replies,
// then drop the cached counters so the hero/footer stop quoting the pre-import totals
// ('feed.hero.stats' and 'pages.footer.stats' are 6-hour caches).
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
foreach (['seo:rank-backfill', 'questions:seed-verifications', 'seo:sanitize-replies', 'cache:clear'] as $command) {
    echo "running {$command}\n";
    $kernel->call($command);
    echo trim($kernel->output())."\n";
}

$totals = [
    'questions' => DB::table('questions')->count(),
    'answers' => DB::table('answers')->count(),
    'comments' => DB::table('answer_comments')->count(),
    'members' => DB::table('users')->count(),
];
echo 'archive now: '.json_encode($totals)."\n";
