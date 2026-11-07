<?php

declare(strict_types=1);

/**
 * Give the humanised SEO batch full like floors: >25 on every question, answer and reply.
 *
 * Answers already carry 27..46 from the generator; this only fills the rows the importer does not
 * write (question and reply baselines). Deterministic and idempotent. Run after importing
 * unit-human-*.txt.
 *
 * Usage: php tools/finalise-human-likes.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);
$target = static fn (int $id): int => 284 + (crc32('dq-likes|'.$id) % 152); // 284..435

$titles = [];
foreach (file($root.'/tools/data/seo-specs.txt') ?: [] as $l) {
    $l = trim($l);
    if ($l === '' || $l[0] === '#') { continue; }
    $titles[] = explode('|', $l)[1];
}

$qids = DB::table('questions')->whereIn('title', $titles)->pluck('id')->map(fn ($i): int => (int) $i)->all();

$upsert = static function (string $table, string $fk, array $ids, callable $target, bool $dry): int {
    $n = 0;
    foreach (array_chunk($ids, 500) as $chunk) {
        $have = DB::table($table)->whereIn($fk, $chunk)->pluck('like_count', $fk);
        $inserts = [];
        foreach ($chunk as $id) {
            $id = (int) $id;
            $cur = $have[$id] ?? null;
            if ($cur === null) { $inserts[] = [$fk => $id, 'like_count' => $target($id), 'imported_at' => now()]; $n++; }
            elseif ((int) $cur < 284 && ! $dry) { DB::table($table)->where($fk, $id)->update(['like_count' => $target($id)]); $n++; }
            elseif ((int) $cur < 284) { $n++; }
        }
        if (! $dry && $inserts !== []) { DB::table($table)->insert($inserts); }
    }

    return $n;
};

$qCount = $upsert('historical_question_like_baselines', 'question_id', $qids, $target, $dry);

$answerIds = DB::table('answers')->whereIn('question_id', $qids)->pluck('id')->all();
$aCount = $upsert('historical_answer_like_baselines', 'answer_id', $answerIds, $target, $dry);

$commentIds = DB::table('answer_comments')->whereIn('answer_id', $answerIds)->pluck('id')->all();
$cCount = $upsert('historical_comment_like_baselines', 'comment_id', $commentIds, $target, $dry);

printf("%s questions=%d answers_touched=%d comments=%d (of %d/%d/%d)\n",
    $dry ? 'DRY' : 'DONE', count($qids), $aCount, $cCount, count($qids), count($answerIds), count($commentIds));
