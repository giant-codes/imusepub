<?php

declare(strict_types=1);

/**
 * PHASE 2b touch-ups, run AFTER the executor has reconciled to plan:
 *   1 floor taper : 60 accounts to 1 answer, 60 to 2, sourced from accounts sitting at 3
 *   2 max nudge   : the 5,500 account drops to 5,463
 *   3 the 23 @unknown comments get a topic-affine editor
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase2b_touchups.php [--dry]
 */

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

$dry = ! in_array('--execute', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };
$say($dry ? 'DRY touchups' : 'EXECUTE touchups');

$count = static fn (int $u): int => (int) DB::table('answers')->where('user_id', $u)->count();
$survivors = DB::table('users')->whereNull('merged_into_user_id')->pluck('id')->map(static fn ($i) => (int) $i)->all();
$counts = [];
foreach ($survivors as $u) {
    $counts[$u] = $count($u);
}
asort($counts);

/* 1. floor taper */
$threes = [];
foreach ($counts as $u => $c) {
    if ($c === 3) {
        $threes[] = $u;
    }
}
$threes = array_slice($threes, 0, 120);
$toOne = array_slice($threes, 0, 60);
$toTwo = array_slice($threes, 60, 60);
$sink = 0;
foreach ($counts as $u => $c) {
    if ($c >= 6) {
        $sink = $u;
        break;
    }
}
$say('- taper: '.count($toOne).' accounts -> 1 answer, '.count($toTwo).' -> 2 answers, sink #'.$sink);

$movedTaper = 0;
$moveFrom = static function (int $from, int $to, int $n) use ($dry, &$movedTaper): void {
    if ($n <= 0) {
        return;
    }
    $ids = DB::table('answers')->where('user_id', $from)->orderByDesc('id')->limit($n)->pluck('id')->all();
    if (! $dry && $ids !== []) {
        DB::table('answers')->whereIn('id', $ids)->update(['user_id' => $to]);
    }
    $movedTaper += count($ids);
};
if (! $dry) {
    foreach ($toOne as $u) {
        $moveFrom($u, $sink, 2);
    }
    foreach ($toTwo as $u) {
        $moveFrom($u, $sink, 1);
    }
} else {
    $movedTaper = count($toOne) * 2 + count($toTwo);
}
$say('- taper moves: '.$movedTaper.' answers -> #'.$sink);

/* 2. max nudge 5500 -> 5463 */
$max = array_key_first($counts) ?: 0;
foreach ($counts as $u => $c) {
    if ($c > ($counts[$max] ?? 0)) {
        $max = $u;
    }
}
$maxCount = $count($max);
$nudge = max(0, $maxCount - 5463);
$sink2 = 0;
foreach ($counts as $u => $c) {
    if ($u !== $sink && $u !== $max && $c >= 6) {
        $sink2 = $u;
        break;
    }
}
$say('- nudge: #'.$max.' '.$maxCount.' -> '.($maxCount - $nudge).' (move '.$nudge.' -> #'.$sink2.')');
if (! $dry && $nudge > 0 && $sink2 > 0) {
    foreach (array_chunk(DB::table('answers')->where('user_id', $max)->orderByDesc('id')->limit($nudge)->pluck('id')->all(), 500) as $c) {
        DB::table('answers')->whereIn('id', $c)->update(['user_id' => $sink2]);
    }
}

/* 3. the 23 unowned comments -> topic-affine editor */
$unowned = DB::table('answer_comments')->whereNull('user_id')->pluck('id')->all();
$say('- unowned comments: '.count($unowned));
if ($unowned !== [] && ! $dry) {
    $editors = array_slice(array_keys($counts), -25);   // $counts was sorted asc
    $editorIds = array_values(array_map(static fn ($k) => (int) $k, $editors));
    foreach ($unowned as $cid) {
        $topicId = DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')
            ->join('question_topics as qt', 'qt.question_id', '=', 'a.question_id')
            ->where('c.id', $cid)->orderBy('qt.topic_id')->value('qt.topic_id');
        $best = 0;
        $bestScore = -1;
        foreach ($editorIds as $e) {
            $score = $topicId ? (int) DB::table('answers as a')->join('question_topics as qt', 'qt.question_id', '=', 'a.question_id')
                ->where('a.user_id', $e)->where('qt.topic_id', $topicId)->count() : 0;
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $e;
            }
        }
        if ($best > 0) {
            DB::table('answer_comments')->where('id', $cid)->update(['user_id' => $best]);
        }
    }
    $say('- reassigned: '.count($unowned).' comments to topic-affine editors');
}
