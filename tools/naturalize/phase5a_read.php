<?php

declare(strict_types=1);

/** PHASE 5a — read-only discovery for engagement redistribution. */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$out = [];
$say = static function (string $l) use (&$out): void { $out[] = $l; echo $l, PHP_EOL; };

$pct = static function (array $sorted, float $p): int {
    $n = count($sorted);

    return $n === 0 ? 0 : (int) $sorted[(int) floor(($p / 100) * ($n - 1))];
};

/* ---------------------------------------------------------------- A */
$say('## A. Answers per thread');
$say('');
$counts = DB::table('questions as q')->leftJoin('answers as a', 'a.question_id', '=', 'q.id')
    ->groupBy('q.id')->selectRaw('COUNT(a.id) c')->pluck('c')->map(static fn ($c) => (int) $c)->all();
sort($counts);
$t = count($counts);
$say('threads: '.number_format($t));
$say('');
$say('| metric | value |');
$say('|---|---|');
foreach ([0, 1, 10, 25, 50, 75, 90, 95, 99] as $p) {
    $say('| p'.$p.' | '.$pct($counts, $p).' |');
}
$say('| min | '.($counts[0] ?? 0).' |');
$say('| max | '.($counts[$t - 1] ?? 0).' |');
$say('| mean | '.round(array_sum($counts) / max(1, $t), 2).' |');
$say('');
$say('| threshold | threads |');
$say('|---|---|');
foreach ([0, 1, 3, 5, 10, 20] as $lim) {
    $say('| <= '.$lim.' answers | '.number_format(count(array_filter($counts, static fn ($c) => $c <= $lim))).' |');
}
$say('');
$say('exactly 0 answers: '.number_format(count(array_filter($counts, static fn ($c) => $c === 0))));
$say('7% of '.number_format($t).' = '.number_format((int) round(0.07 * $t)).' zero-answer threads needed');
$say('threads at <=3 answers (all could go zero without touching a busy thread): '.number_format(count(array_filter($counts, static fn ($c) => $c <= 3))));

/* ---------------------------------------------------------------- B */
$say('');
$say('## B. Comments per answer');
$say('');
$cCounts = DB::table('answers as a')->leftJoin('answer_comments as c', 'c.answer_id', '=', 'a.id')
    ->groupBy('a.id')->selectRaw('COUNT(c.id) c')->pluck('c')->map(static fn ($c) => (int) $c)->all();
sort($cCounts);
$cn = count($cCounts);
$say('answers: '.number_format($cn).' · mean comments per answer: '.round(array_sum($cCounts) / max(1, $cn), 2));
$say('');
$say('| bucket | answers |');
$say('|---|---|');
$buckets = ['0' => 0, '1-2' => 0, '3-9' => 0, '10-40' => 0, '40+' => 0];
foreach ($cCounts as $c) {
    if ($c === 0) { $buckets['0']++; } elseif ($c <= 2) { $buckets['1-2']++; } elseif ($c <= 9) { $buckets['3-9']++; } elseif ($c <= 40) { $buckets['10-40']++; } else { $buckets['40+']++; }
}
foreach ($buckets as $b => $n) { $say('| '.$b.' | '.number_format($n).' |'); }
$say('');
foreach ([5, 10, 15, 20, 25, 40, 60] as $lim) {
    $say('- answers over '.$lim.' comments: '.number_format(count(array_filter($cCounts, static fn ($c) => $c > $lim))));
}
$say('- p50 '.$pct($cCounts, 50).' · p90 '.$pct($cCounts, 90).' · p99 '.$pct($cCounts, 99).' · max '.($cCounts[$cn - 1] ?? 0));

/* ---------------------------------------------------------------- C */
$say('');
$say('## C. Vote display and storage');
$say('');
$say('LikeCount::questionExpr/answerExpr/commentExpr sums exactly three things:');
$say('  1. COUNT(*) of the native *_likes table (real clicks)');
$say('  2. SUM(like_count) of historical_*_like_baselines (the seeded floor)');
$say('  3. SUM(adjustment) of content_like_adjustments (moderator delta)');
$say('');
$say('| shape | native rows | baseline rows | baseline sum | adjustment rows |');
$say('|---|---|---|---|---|');
foreach ([['question_likes', 'historical_question_like_baselines', 'question'], ['answer_likes', 'historical_answer_like_baselines', 'answer'], ['comment_likes', 'historical_comment_like_baselines', 'comment']] as [$tbl, $baseline, $kind]) {
    $say('| '.$kind.' | '.number_format(DB::table($tbl)->count())
        .' | '.number_format(DB::table($baseline)->count())
        .' | '.number_format((int) DB::table($baseline)->sum('like_count'))
        .' | '.number_format(DB::table('content_like_adjustments')->where('content_type', $kind)->count()).' |');
}
$say('');
$say('Like toggle target (QaInteractionController): questionLike -> question_likes, answerLike -> answer_likes,');
$say('commentLike -> comment_likes. It only insertOrIgnore/delete on *_likes and re-reads the collapsed scalar.');
$say('=> rewriting historical_*_like_baselines.like_count cannot double-count: the 351 native rows live in a');
$say('   different table and are summed by COUNT(*), not by the baseline.');

/* ---------------------------------------------------------------- D */
$say('');
$say('## D. Answer body length');
$say('');
$len = DB::table('answers')->selectRaw('CHAR_LENGTH(body) l')->pluck('l')->map(static fn ($l) => (int) $l)->all();
sort($len);
$ln = count($len);
foreach (['<40' => 0, '40-119' => 0, '120-399' => 0, '400+' => 0] as $b => $x) { $acc[$b] = 0; }
foreach ($len as $l) {
    if ($l < 40) { $acc['<40']++; } elseif ($l < 120) { $acc['40-119']++; } elseif ($l < 400) { $acc['120-399']++; } else { $acc['400+']++; }
}
$say('| bucket | answers |');
$say('|---|---|');
foreach ($acc as $b => $n) { $say('| '.$b.' | '.number_format($n).' |'); }
$say('');
$say('p10 '.$pct($len, 10).' · p50 '.$pct($len, 50).' · p90 '.$pct($len, 90).' · mean '.round(array_sum($len) / max(1, $ln), 1));

/* ---------------------------------------------------------------- D2 */
$say('');
$say('## D2. Question body length (the sub-40 cohort the brief refers to)');
$say('');
$qlen = DB::table('questions')->selectRaw('CHAR_LENGTH(COALESCE(body, \'\')) l')->pluck('l')->map(static fn ($l) => (int) $l)->all();
sort($qlen);
$qn = count($qlen);
$qb = ['0' => 0, '1-39' => 0, '40-119' => 0, '120-399' => 0, '400+' => 0];
foreach ($qlen as $l) {
    if ($l === 0) { $qb['0']++; } elseif ($l < 40) { $qb['1-39']++; } elseif ($l < 120) { $qb['40-119']++; } elseif ($l < 400) { $qb['120-399']++; } else { $qb['400+']++; }
}
$say('| bucket | questions |');
$say('|---|---|');
foreach ($qb as $b => $n) { $say('| '.$b.' | '.number_format($n).' |'); }
$say('');
$say('questions under 40 chars total: '.number_format($qb['0'] + $qb['1-39']).' · p50 '.$pct($qlen, 50).' · mean '.round(array_sum($qlen) / max(1, $qn), 1));

file_put_contents($root.'/reports/naturalize/phase5a-read.md', implode("\n", $out)."\n");
echo PHP_EOL.'written: reports/naturalize/phase5a-read.md ('.count($out).' lines)'.PHP_EOL;
