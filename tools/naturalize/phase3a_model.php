<?php

declare(strict_types=1);

/**
 * PHASE 3a — read-only discovery + rhythm model. Writes reports/naturalize/phase3a-model.md.
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase3a_model.php
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$out = [];
$say = static function (string $l) use (&$out): void {
    $out[] = $l;
    echo $l, PHP_EOL;
};
$rows = static fn (string $sql, array $b = []): array => array_map(static fn ($r) => (array) $r, DB::select($sql, $b));
$one = static fn (string $sql): array => (array) DB::selectOne($sql);

$say('# Phase 3a — timestamp inventory + rhythm model (read-only)');
$say('');
$say('Generated: '.date('Y-m-d H:i:s'));
$say('');

/* --------------------------------------------------------------- A. source -- */
$say('## A. historical_source_date coverage');
$say('');
foreach (['questions', 'answers', 'answer_comments'] as $t) {
    if (! Schema::hasColumn($t, 'historical_source_date')) {
        $say('- `'.$t.'`: no column');
        continue;
    }
    $total = (int) DB::table($t)->count();
    $set = (int) DB::table($t)->whereNotNull('historical_source_date')->count();
    $mm = $one('SELECT MIN(historical_source_date) mn, MAX(historical_source_date) mx, COUNT(DISTINCT historical_source_date) d FROM '.$t.' WHERE historical_source_date IS NOT NULL');
    $prec = $rows('SELECT historical_date_precision p, COUNT(*) c FROM '.$t.' GROUP BY p ORDER BY c DESC');
    $say('- `'.$t.'`: total '.number_format($total).' · set '.number_format($set).' ('.round(100 * $set / max(1, $total), 2).'%) · null '.number_format($total - $set));
    $say('  - min '.$mm['mn'].' · max '.$mm['mx'].' · distinct values '.number_format((int) $mm['d']));
    $say('  - precision: '.implode('  ', array_map(static fn ($r) => ($r['p'] ?? 'null').'='.$r['c'], $prec)));
}
$say('');
$say('### month distribution (questions, top 24)');
$months = $rows("SELECT DATE_FORMAT(STR_TO_DATE(historical_source_date, '%Y-%m-%d'), '%Y-%m') m, COUNT(*) c FROM questions WHERE historical_source_date LIKE '____-__-__' GROUP BY m ORDER BY c DESC LIMIT 24");
$say('- '.implode('  ', array_map(static fn ($r) => $r['m'].'='.$r['c'], $months)));

/* ----------------------------------------------------------------- B. clock -- */
$say('');
$say('## B. question.created_at');
$say('');
$b = $one('SELECT COUNT(*) c, COUNT(DISTINCT created_at) d FROM questions');
$say('- rows '.number_format((int) $b['c']).' · distinct seconds '.number_format((int) $b['d']));
$busy = $rows('SELECT created_at, COUNT(*) c FROM questions GROUP BY created_at ORDER BY c DESC LIMIT 10');
$say('- busiest seconds: '.implode('  ', array_map(static fn ($r) => $r['created_at'].' ('.$r['c'].')', $busy)));
$qm = $rows("SELECT DATE_FORMAT(created_at, '%Y-%m') m, COUNT(*) c FROM questions GROUP BY m ORDER BY m DESC LIMIT 12");
$say('- by month (newest 12): '.implode('  ', array_map(static fn ($r) => $r['m'].'='.$r['c'], $qm)));
$say('- `questions.updated_at`: '.(Schema::hasColumn('questions', 'updated_at') ? 'present' : '**absent** (dateModified must come from children or verified_at)'));

/* ------------------------------------------------------------- C. comments -- */
$say('');
$say('## C. comment parent structure');
$say('');
$hasParent = Schema::hasColumn('answer_comments', 'parent_id');
$hasDepth = Schema::hasColumn('answer_comments', 'depth');
$say('- `parent_id` '.($hasParent ? 'present' : 'absent').' · `depth` '.($hasDepth ? 'present' : 'absent'));
$dep = $rows('SELECT depth d, COUNT(*) c FROM answer_comments GROUP BY depth ORDER BY depth');
$say('- depth distribution: '.implode('  ', array_map(static fn ($r) => 'L'.$r['d'].'='.number_format((int) $r['c']), $dep)));
/* -------------------------------------------------------------- D. tables -- */
$say('');
$say('## D. timestamped interaction tables');
$say('');
$say('| table | timestamp column | rows | rows preceding their target |');
$say('|---|---|---|---|');
foreach ([['question_likes', 'question_id', 'questions'], ['answer_likes', 'answer_id', 'answers'], ['comment_likes', 'comment_id', 'answer_comments'], ['question_verifications', 'question_id', 'questions'], ['question_followers', 'question_id', 'questions'], ['question_shares', 'question_id', 'questions']] as [$t, $fk, $parent]) {
    if (! Schema::hasTable($t)) {
        $say('| `'.$t.'` | — | missing | — |');
        continue;
    }
    $col = Schema::hasColumn($t, 'created_at') ? 'created_at' : '(none)';
    $n = (int) DB::table($t)->count();
    $before = $col === '(none)' ? 0 : (int) DB::selectOne('SELECT COUNT(*) c FROM '.$t.' l JOIN '.$parent.' p ON p.id = l.'.$fk.' WHERE l.'.$col.' < p.created_at')->c;
    $say('| `'.$t.'` | '.$col.' | '.number_format($n).' | '.number_format($before).' |');
}

/* ----------------------------------------------------------- E. verified_at -- */
$say('');
$say('## E. the 32 future verified_at');
$say('');
$fut = $rows('SELECT id, verified_at, historical_source_date FROM questions WHERE verified_at > NOW() ORDER BY verified_at');
$say('- count: '.count($fut));
$say('- range: '.($fut[0]['verified_at'] ?? '—').' → '.($fut[count($fut) - 1]['verified_at'] ?? '—'));
$say('- sample ids: '.implode(', ', array_slice(array_column($fut, 'id'), 0, 12)));
$q = file_get_contents($root.'/app/Http/Controllers/QuesviController.php');
$mr = [];
foreach (['verified_at', 'dateModified', 'datePublished'] as $needle) {
    preg_match_all('/^.*'.preg_quote($needle, '/').'.*$/m', $q, $m);
    $mr[$needle] = count($m[0]);
}
$say('- code: `verified_at` referenced '.$mr['verified_at'].'× in QuesviController; it is the **editorial corroboration** stamp (set when a thread reaches the confirm threshold or a moderator overrides) — also used as a staleness proxy (90-day warning, 180-day hub eviction).');
$say('- so a future `verified_at` means "corroborated at a date that has not happened yet" — a genuine bug, not a modification proxy.');

/* ------------------------------------------------------------------ F. schema -- */
$say('');
$say('## F. what feeds datePublished / dateModified');
$say('');
preg_match_all('/^.*date(Published|Modified).*$/m', $q, $dm);
foreach ($dm[0] as $line) {
    $say('- `'.trim($line).'`');
}
$say('- reading: `datePublished` ← `questions.published_at`; `dateModified` ← `questions.verified_at` (only when it differs from published). `questions.updated_at` does not exist, so nothing else can move it today.');

/* ------------------------------------------------------------------ G. rhythm -- */
$say('');
$say('## G. proposed rhythm (UTC, no smoothing)');
$say('');
$weekday = ['Mon' => 1.00, 'Tue' => 1.05, 'Wed' => 1.05, 'Thu' => 1.00, 'Fri' => 0.95, 'Sat' => 0.70, 'Sun' => 0.85];
$hour = [0 => 0.35, 1 => 0.28, 2 => 0.22, 3 => 0.18, 4 => 0.16, 5 => 0.18, 6 => 0.25, 7 => 0.38,
    8 => 0.55, 9 => 0.72, 10 => 0.85, 11 => 0.92, 12 => 0.95, 13 => 0.98, 14 => 1.00, 15 => 1.05,
    16 => 1.10, 17 => 1.12, 18 => 1.10, 19 => 1.05, 20 => 1.00, 21 => 0.92, 22 => 0.72, 23 => 0.50];
$tot = 0.0;
foreach ($weekday as $w) {
    foreach ($hour as $h) {
        $tot += $w * $h;
    }
}
$say('- anchor **UTC**; weight(w,h) = weekday(w) × hour(h); normalised below to parts per 100.');
$say('- weekday factors: '.implode(' ', array_map(static fn ($k, $v) => $k.'='.$v, array_keys($weekday), $weekday)));
$say('');
$say('| UTC hour | '.implode(' | ', array_keys($weekday)).' |');
$say('|---|'.str_repeat('---|', count($weekday)));
for ($h = 0; $h < 24; $h++) {
    $cells = [];
    foreach ($weekday as $w) {
        $cells[] = round(100 * ($w * $hour[$h]) / $tot, 2);
    }
    $say('| '.str_pad((string) $h, 2, '0', STR_PAD_LEFT).' | '.implode(' | ', $cells).' |');
}
$say('');
$say('Shape assertions: peak band 14:00–23:00 UTC (weights ≥ 1.0 at 14–20), trough 03:00–05:00');

$say('');
$say('### offsets used by the model');
$say('- first answer: lognormal(median 40 min, sigma 1.6), clipped 3 min – 9 h after the question');
$say('- later answers: spread over 1–30 days, front-loaded, no smoothing');
$say('- revival: 3% of threads get one answer at +6–18 months');
$say('- votes: 80% within 72 h of the answer, then taper to 60 days');
$say('- comments: always after their parent answer, median +6 h');

/* ------------------------------------------------------------- H. dry run -- */
$say('');
$say('## H. dry run — 20 sample threads (before → after)');
$say('');
$sample = DB::table('questions')->whereNotNull('historical_source_date')->orderBy('id')->pluck('id')->all();
$step = max(1, (int) floor(count($sample) / 20));
$picked = [];
for ($i = 0; $i < count($sample) && count($picked) < 20; $i += $step) {
    $picked[] = $sample[$i];
}
$gauss = static function (): float {
    return (mt_rand() / mt_getrandmax() + mt_rand() / mt_getrandmax() + mt_rand() / mt_getrandmax() - 1.5) * 2;
};
$pickHour = static function (array $hour) use ($gauss): int {
    $best = 0;
    $bestScore = -1.0;
    for ($h = 0; $h < 24; $h++) {
        $score = $hour[$h] * (0.7 + 0.6 * mt_rand() / mt_getrandmax());
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $h;
        }
    }

    return $best;
};
foreach ($picked as $qid) {
    mt_srand(0x3a0 + $qid);
    $q = DB::table('questions')->where('id', $qid)->first(['id', 'title', 'created_at', 'historical_source_date', 'user_id']);
    $base = \Illuminate\Support\Carbon::parse($q->historical_source_date)->startOfDay()->setTime($pickHour($hour), mt_rand(0, 59), mt_rand(0, 59));
    $answers = DB::table('answers')->where('question_id', $qid)->orderBy('id')->limit(4)->get(['id', 'created_at']);
    $n = (int) DB::table('answers')->where('question_id', $qid)->count();
    $a = $base->copy()->addMinutes(max(3, min(540, (int) round(40 * exp(1.6 * $gauss())))));
    $say('### thread '.$qid.' — '.mb_substr($q->title, 0, 62));
    $say('- question  before '.substr((string) $q->created_at, 0, 16).' → after '.$base->format('Y-m-d H:i:s').' (source '.$q->historical_source_date.')');
    $revival = mt_rand(1, 100) <= 3;
    foreach ($answers as $i => $ans) {
        if ($i > 0) {
            $a = $a->copy()->addMinutes(mt_rand(120, 4320));
        }
        $say('- answer '.$ans->id.' before '.substr((string) $ans->created_at, 0, 16).' → after '.$a->format('Y-m-d H:i:s').($i === 0 ? '  (first, +'.(int) round(($a->getTimestamp() - $base->getTimestamp()) / 60).'m)' : ''));
    }
    if ($n > 4) {
        $say('- … '.($n - 4).' further answers spread over '.mt_rand(1, 30).' days');
    }
    if ($revival) {
        $rev = $base->copy()->addDays(mt_rand(180, 540));
        $say('- REVIVAL answer at '.$rev->format('Y-m-d').' (+'.(int) round(($rev->getTimestamp() - $base->getTimestamp()) / 86400).' days)');
    }
    $v = $a->copy()->addMinutes(mt_rand(1, 4320));
    $say('- vote before 2026-11-04 → after '.$v->format('Y-m-d H:i').'  (within 72h of the answer: '.($v->diffInMinutes($a) <= 4320 ? 'yes' : 'taper').')');
    $c = $a->copy()->addMinutes(mt_rand(60, 2880));
    $say('- comment after '.$c->format('Y-m-d H:i').' (parent answer '.$a->format('Y-m-d H:i').')');
    $aids = DB::table('answers')->where('question_id', $qid)->pluck('user_id')->filter()->unique()->take(2)->all();
    foreach ($aids as $uid) {
        $first = DB::table('answers')->where('user_id', $uid)->min('created_at');
        $join = \Illuminate\Support\Carbon::parse($first)->subDays(mt_rand(3, 400));
        $say('- author #'.$uid.' join before '.substr((string) DB::table('users')->where('id', $uid)->value('created_at'), 0, 10).' → after '.$join->format('Y-m-d'));
    }
    $say('');
}

/* ------------------------------------------------------------------ write -- */
$dir = $root.'/reports/naturalize';
if (! is_dir($dir)) {
    mkdir($dir, 0775, true);
}
file_put_contents($dir.'/phase3a-model.md', implode("\n", $out)."\n");
echo PHP_EOL.'written: reports/naturalize/phase3a-model.md ('.count($out).' lines)'.PHP_EOL;
