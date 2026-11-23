<?php

declare(strict_types=1);

/**
 * Post-import pass for the bank cluster: links each imported author to a real account, pins
 * every date to the ship date, gives questions and replies a like baseline, scores rank,
 * corroborates roughly one question in four and writes the SEO row.
 *
 * Deterministic and idempotent: rerunning changes nothing, and adding a later batch keeps the
 * numbers already assigned to earlier slugs.
 *
 * Usage: C:/xampp/php/php.exe tools/finalise-bank-cluster.php
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$titles = require __DIR__.'/data/bank-cluster-titles.php';
$metas = [];
foreach (glob(__DIR__.'/data/bank-cluster-specs-*.php') ?: [] as $file) {
    foreach ((require $file) as $slug => $spec) {
        $metas[$slug] = $spec['meta'];
    }
}

$slugs = array_keys($titles);
$questions = DB::table('questions')->whereIn('slug', $slugs)->get(['id', 'slug', 'title']);
if ($questions->isEmpty()) {
    fwrite(STDERR, "no bank-cluster questions found; run the generator and the importer first\n");
    exit(1);
}
$idList = implode(',', array_map('intval', $questions->pluck('id')->all()));

// 1. Link every imported author to an existing account (username == handle).
$linked = 0;
$linked += DB::update("UPDATE questions x JOIN imported_discussion_authors ia ON ia.id = x.imported_author_id JOIN users u ON u.username = TRIM(LEADING '@' FROM ia.display_name) SET x.user_id = u.id WHERE x.id IN ($idList)");
$linked += DB::update("UPDATE answers x JOIN imported_discussion_authors ia ON ia.id = x.imported_author_id JOIN users u ON u.username = TRIM(LEADING '@' FROM ia.display_name) SET x.user_id = u.id WHERE x.question_id IN ($idList)");
$linked += DB::update("UPDATE answer_comments x JOIN answers a ON a.id = x.answer_id JOIN imported_discussion_authors ia ON ia.id = x.imported_author_id JOIN users u ON u.username = TRIM(LEADING '@' FROM ia.display_name) SET x.user_id = u.id WHERE a.question_id IN ($idList)");
echo "author rows linked to accounts: {$linked}\n";

// 2. Every date is the ship date, a minute apart so ordering is stable and readable.
$stamp = static fn (int $offset): string => date('Y-m-d H:i:s', mktime(9, $offset % 60, 0, 11, 13, 2026));
foreach ($questions->values() as $i => $question) {
    DB::table('questions')->where('id', $question->id)->update([
        'published_at' => $stamp($i), 'created_at' => $stamp($i), 'updated_at' => $stamp($i), 'audience' => 'public',
    ]);
    DB::table('answers')->where('question_id', $question->id)->update(['published_at' => $stamp($i), 'created_at' => $stamp($i), 'audience' => 'public']);
    DB::update("UPDATE answer_comments c JOIN answers a ON a.id = c.answer_id SET c.created_at = '".$stamp($i)."' WHERE a.question_id = ".$question->id);
}
echo "dates pinned to 2026-11-13\n";

// 3. Question likes: unique 57-900 from a fixed shuffle, so later batches never move earlier ones.
$pool = range(57, 900);
mt_srand(20261113);
shuffle($pool);
$qLikes = [];
foreach ($slugs as $i => $slug) {
    $qLikes[$slug] = $pool[$i % count($pool)];
}
$hashLike = static fn (string $seed, int $lo, int $hi): int => $lo + (int) (hexdec(substr(hash('sha256', $seed), 0, 8)) % ($hi - $lo + 1));

foreach ($questions->values() as $i => $question) {
    $like = $qLikes[$question->slug];
    DB::table('historical_question_like_baselines')->updateOrInsert(['question_id' => $question->id], ['like_count' => $like, 'imported_at' => now()]);

    $commentIds = DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')->where('a.question_id', $question->id)->pluck('c.id');
    $rows = [];
    foreach ($commentIds as $commentId) {
        $rows[] = ['comment_id' => (int) $commentId, 'like_count' => $hashLike('cmt|'.$commentId, 57, 200), 'imported_at' => now()];
    }
    foreach (array_chunk($rows, 400) as $chunk) {
        DB::table('historical_comment_like_baselines')->upsert($chunk, ['comment_id'], ['like_count']);
    }

    // 4. Rank clears the like count and stays inside the view band; corroborate one in four.
    $verified = $i % 4 === 0;
    DB::table('questions')->where('id', $question->id)->update([
        'rank_score' => $like + 380,
        // Above the 0-5 bands used by earlier batches, so this batch leads the default feed
        // instead of sitting behind ~10k older threads. Hub blocks order by this first.
        'hub_priority' => 6,
        'verified_at' => $verified ? '2026-11-13 09:00:00' : null,
        'verify_score' => $verified ? 10 : $hashLike('vs|'.$question->slug, 6, 9),
    ]);

    // 5. SEO row so the meta description is the authored one and the slug is not noindexed.
    DB::table('question_seo')->updateOrInsert(['question_id' => $question->id], [
        'seo_title' => $question->title,
        'meta_description' => $metas[$question->slug] ?? null,
        'slug' => $question->slug,
        'noindex' => 0,
        'updated_at' => now(),
    ]);
}

printf("questions=%d corroborated=%d\n", count($questions), (int) ceil(count($questions) / 4));
$orphans = DB::table('questions')->whereIn('id', $questions->pluck('id')->all())->whereNull('user_id')->count();
printf("questions still without a linked account: %d\n", $orphans);

