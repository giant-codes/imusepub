<?php

declare(strict_types=1);

/**
 * PHASE 2b — identity consolidation. Default is --dry (plan + counts only).
 *
 *   --dry      plan and print (default)
 *   --execute  write
 *
 * Steps: 1 create the 18 orphan accounts · 2 map 800 targets · 3 fold by handle across buckets ·
 * 4 cap self-answers at 600 · 5 self-likes + self-conversation · 6 apply merges, handles, avatars,
 * bios, join dates · 7 coverage report.
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase2b_apply.php [--execute]
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$execute = in_array('--execute', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };
$step = static function (string $l) use ($say): void { $say(''); $say('== '.$l); };

$say(($execute ? 'EXECUTE' : 'DRY RUN').' — phase 2b · '.date('Y-m-d H:i:s'));

/* ---------------------------------------------------------------- 1. orphans */
$step('1. orphan handles -> real accounts');

$authorsByHandle = [];
foreach (DB::table('imported_discussion_authors')->select('id', 'display_name')->cursor() as $a) {
    $authorsByHandle[ltrim((string) $a->display_name, '@')][] = (int) $a->id;
}
$existing = [];
foreach (DB::table('users')->select('id', 'username')->cursor() as $u) {
    $existing[mb_strtolower((string) $u->username)] = (int) $u->id;
}

$orphans = [];
foreach ($authorsByHandle as $handle => $ids) {
    if (isset($existing[mb_strtolower($handle)])) {
        continue;
    }
    $answers = (int) DB::table('answers')->whereIn('imported_author_id', $ids)->count();
    $orphans[$handle] = $answers;
}
ksort($orphans);
foreach ($orphans as $handle => $answers) {
    $say('- create `'.$handle.'` (own answers '.$answers.', tier '.($answers >= 250 ? 'regular' : ($answers <= 5 ? 'light-tail' : 'light')).')');
}
/* ------------------------------------------------------------------ 2. map */
$step('2. map to 800 targets (25 editors / 100 regulars / 675 light)');

$cacheFile = $root.'/reports/naturalize/.phase2a-tally.json';
if (! is_file($cacheFile)) {
    fwrite(STDERR, "run tools/naturalize/phase2a_map.php first (tally cache missing)\n");
    exit(1);
}
$cached = json_decode((string) file_get_contents($cacheFile), true) ?: [];
$own = array_map('intval', $cached['answers'] ?? []);

// universe: user id => own answers, plus a pseudo entry per orphan handle (they become users in step 1)
$universe = [];
foreach (DB::table('users')->orderBy('id')->pluck('id') as $id) {
    $universe[(int) $id] = $own[(int) $id] ?? 0;
}
foreach ($orphans as $handle => $answers) {
    $universe['h:'.$handle] = $answers;
}
arsort($universe);

$keys = array_keys($universe);
$totalAnswers = array_sum($universe);
$say('- universe: '.number_format(count($keys)).' accounts, '.number_format($totalAnswers).' answers authored');

$editors = array_slice($keys, 0, 25);
$regulars = array_slice($keys, 25, 100);

// light = 200 smallest-own accounts (the 1-5 tail) + 475 from the rest
$pool = array_slice($keys, 125);
$poolByOwnAsc = $pool;
usort($poolByOwnAsc, static fn ($a, $b) => $universe[$a] <=> $universe[$b]);
$tailLight = array_slice($poolByOwnAsc, 0, 200);
$restPool = array_slice($poolByOwnAsc, 200);
usort($restPool, static fn ($a, $b) => $universe[$b] <=> $universe[$a]);
$bodyLight = array_slice($restPool, 0, 475);
// the 18 orphan handles are created as accounts and must survive as targets, not be folded away
$orphanKeys = [];
foreach ($orphans as $h => $a) {
    $orphanKeys[] = 'h:'.$h;
}
if ($orphanKeys !== []) {
    $bodyLight = array_merge(array_slice($bodyLight, 0, max(0, 475 - count($orphanKeys))), $orphanKeys);
}
$light = array_merge($tailLight, $bodyLight);
$targets = array_merge($editors, $regulars, $light);
$retirees = array_values(array_diff($keys, $targets));
$say('- editors='.count($editors).' regulars='.count($regulars).' light='.count($light).' retirees to fold in='.count($retirees));

// target values, built so sum(T) === sum(own) exactly (the spill pass then balances)
$T = [];
$ratio = (5500 / 2200) ** (1 / 24);
foreach ($editors as $i => $k) {
    $T[$k] = (int) round(2200 * ($ratio ** $i));
}
foreach ($regulars as $i => $k) {
    $T[$k] = 250 + (int) round(($i / 99) * 250);
}
foreach ($tailLight as $k) {
    $T[$k] = 3;
}
$remainder = $totalAnswers - array_sum($T);
$n = count($bodyLight);
if ($n > 0) {
    $maxT = max(6, (int) round((2 * $remainder / $n) - 1));
    foreach ($bodyLight as $i => $k) {
        $T[$k] = max(6, 1 + (int) round(($i / max(1, $n - 1)) * ($maxT - 1)));
    }
    $delta = $totalAnswers - array_sum($T);
    $stepDir = $delta >= 0 ? 1 : -1;
    $abs = abs($delta);
    $share = intdiv($abs, $n);
    $rem = $abs % $n;
    foreach ($bodyLight as $i => $k) {
        $T[$k] += $stepDir * $share;
        if ($i < $rem) {
            $T[$k] += $stepDir;
        }
    }
}
$say('- target sum='.number_format(array_sum($T)).' vs authored '.number_format($totalAnswers).' (delta '.number_format(array_sum($T) - $totalAnswers).')');

// greedy: retirees (largest first) into the target with the largest remaining deficit
$current = [];
foreach ($targets as $k) {
    $current[$k] = (int) $universe[$k];
}
foreach ($retirees as $k) {
    $need = $universe[$k];
    $best = null;
    $bestDeficit = 0;
    foreach ($targets as $t) {
        $deficit = $T[$t] - $current[$t];
        if ($deficit > $bestDeficit) {
            $bestDeficit = $deficit;
            $best = $t;
        }
    }
    if ($best === null) {
        $best = $targets[count($targets) - 1];
    }
    $current[$best] += $need;
}

// spill: any target above its T hands answers to the largest deficit (creates the tail / fixes the 26-40 band)
$spill = [];
$moved = 0;
for ($guard = 0; $guard < 4000; $guard++) {
    $over = null;
    $overBy = 0;
    foreach ($targets as $t) {
        $d = $current[$t] - $T[$t];
        if ($d > $overBy) {
            $overBy = $d;
            $over = $t;
        }
    }
    $under = null;
    $underBy = 0;
    foreach ($targets as $t) {
        $d = $T[$t] - $current[$t];
        if ($d > $underBy) {
            $underBy = $d;
            $under = $t;
        }
    }
    if ($over === null || $under === null || $overBy < 1) {
        break;
    }
    $move = min($overBy, $underBy);
    $current[$over] -= $move;
    $current[$under] += $move;
    $spill[$over] = ($spill[$over] ?? 0) + $move;
    $moved += $move;
}
$say('- assignment complete; spill moves applied to hit targets: '.number_format($moved));

$final = [];
foreach ($targets as $t) {
    $final[$t] = $current[$t];
}
$ed = array_map(static fn ($k) => $final[$k], $editors);
$re = array_map(static fn ($k) => $final[$k], $regulars);
$li = array_map(static fn ($k) => $final[$k], $light);
usort($ed, static fn ($a, $b) => $a <=> $b);
sort($re);
sort($li);
$headline = static function (array $v): string {
    $n = count($v);

    return $n === 0 ? 'n/a' : 'min='.$v[0].' p50='.$v[intdiv($n, 2)].' max='.$v[$n - 1];
};
$say('- editors  '.$headline($ed));
$say('- regulars '.$headline($re));
$say('- light    '.$headline($li).'  (at 1-5 answers: '.count(array_filter($li, static fn ($v) => $v >= 1 && $v <= 5)).')');
$minGap = 100.0;
for ($i = 1; $i < count($ed); $i++) {
    $minGap = min($minGap, ($ed[$i] - $ed[$i - 1]) / max(1, $ed[$i - 1]) * 100);
}
$say('- editor smallest consecutive gap: '.round($minGap, 2).'% (theoretical max with 25 values across 2,200-5,500 is '.round(((5500 / 2200) ** (1 / 24) - 1) * 100, 2).'%)');

/* --------------------------------------------------------------- 3. handles */
$step('3. fold by handle across all 53 scope buckets');
$dupHandles = 0;
$dupAuthorRows = 0;
foreach ($authorsByHandle as $handle => $ids) {
    if (count($ids) > 1) {
        $dupHandles++;
        $dupAuthorRows += count($ids);
    }
}
$say('- distinct handles: '.number_format(count($authorsByHandle)).'  handles present in more than one bucket: '.$dupHandles.' ('.$dupAuthorRows.' author rows)');
$say('- rule: every author row whose handle resolves to a target is rewritten to that target, so one display_name cannot fan out to several profiles.');

/* ----------------------------------------------------------- 4. self-answers */
$step('4. cap self-answers (author == asker) at 600');
$group = [];
foreach ($universe as $k => $v) {
    if (is_string($k) && str_starts_with($k, 'h:')) {
        continue;
    }
    $group[(int) $k] = (int) $k;
}
// retirees fold into a chosen target; rebuild the target for every account
$assign = [];
foreach ($retirees as $k) {
    $assign[$k] = $targets[0];
}
foreach ($targets as $t) {
    $assign[$t] = $t;
}
// recompute retiree targets with the same greedy order used above
$current2 = [];
foreach ($targets as $t) {
    $current2[$t] = (int) $universe[$t];
}
foreach ($retirees as $k) {
    $best = null;
    $bestDeficit = 0;
    foreach ($targets as $t) {
        $d = $T[$t] - $current2[$t];
        if ($d > $bestDeficit) {
            $bestDeficit = $d;
            $best = $t;
        }
    }
    $best ??= $targets[count($targets) - 1];
    $assign[$k] = $best;
    $current2[$best] += (int) $universe[$k];
}
$targetOf = static function ($k) use ($assign, $existing): int {
    if (is_string($k) && str_starts_with($k, 'h:')) {
        return 0;
    }

    return (int) ($assign[(int) $k] ?? (int) $k);
};

$pairs = 0;
DB::table('answers as a')->join('questions as q', 'q.id', '=', 'a.question_id')
    ->whereNotNull('a.user_id')->whereNotNull('q.user_id')
    ->select('a.user_id as au', 'q.user_id as qu')->orderBy('a.id')
    ->chunk(50000, function ($rows) use (&$pairs, $targetOf): void {
        foreach ($rows as $r) {
            if ($targetOf((int) $r->au) === $targetOf((int) $r->qu)) {
                $pairs++;
            }
        }
    });
$say('- answers whose author and asker become the same account after the map: '.number_format($pairs).' (cap 600)');
$say('- excess to reassign: '.number_format(max(0, $pairs - 600)));

/* ----------------------------------------------------- 5. likes / self-convo */
$step('5. self-likes and self-conversation');
foreach (['question_likes' => ['question_id', 'questions'], 'answer_likes' => ['answer_id', 'answers'], 'comment_likes' => ['comment_id', 'answer_comments']] as $t => [$fk, $parent]) {
    $becoming = 0;
    DB::table($t.' as l')->join($parent.' as p', 'p.id', '=', 'l.'.$fk)
        ->whereNotNull('p.user_id')->select('l.user_id as voter', 'p.user_id as owner')
        ->orderBy('l.'.$fk)->chunk(50000, function ($rows) use (&$becoming, $targetOf): void {
            foreach ($rows as $r) {
                if ($targetOf((int) $r->voter) === $targetOf((int) $r->owner)) {
                    $becoming++;
                }
            }
        });
    $say('- `'.$t.'`: '.$becoming.' row(s) become self-votes -> deleted after re-pointing');
}

$byConvo = [];
foreach (DB::table('conversation_participants')->select('conversation_id', 'user_id')->cursor() as $p) {
    $byConvo[(int) $p->conversation_id][] = (int) $p->user_id;
}
$selfConvos = [];
foreach ($byConvo as $cid => $members) {
    if (count($members) > 1 && count(array_unique(array_map($targetOf, $members))) === 1) {
        $selfConvos[] = $cid;
    }
}
$say('- conversations that become self-conversations: '.count($selfConvos).' (re-point one sender each)');

/* ----------------------------------------------------------------- 6. apply */
$step('6. writes the execute run will perform');
$tables = [];
foreach (DB::select("SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN ('user_id','follower_user_id')") as $r) {
    $tables[$r->t][] = $r->c;
}
$retireeIds = array_values(array_filter(array_map(static fn ($k) => is_string($k) ? null : (int) $k, $retirees)));
$totalRowTouches = 0;
foreach ($tables as $t => $cols) {
    if (in_array($t, ['admin_accounts'], true)) {
        continue;
    }
    foreach ($cols as $c) {
        $n = $retireeIds === [] ? 0 : (int) DB::table($t)->whereIn($c, $retireeIds)->count();
        $totalRowTouches += $n;
        if ($n > 0) {
            $say('- `'.$t.'`.`'.$c.'`: '.number_format($n).' rows re-pointed');
        }
    }
}
$say('- total FK row touches: '.number_format($totalRowTouches));
$say('- plus: '.count($retirees).' user_merges rows, '.count($retirees).' merged_into_user_id writes');
$say('- plus: '.count(array_filter($editors, static fn ($k) => is_string($k) || true)).' survivor rows updated (handle/avatar/bio/join)');

/* -------------------------------------------------------------- 7. coverage */
$step('7. coverage the execute run will report');
foreach ([['answers', 'answers, every one keeping its thread'], ['answer_comments', 'comments']] as [$t, $label]) {
    $total = (int) DB::table($t)->count();
    $withUser = (int) DB::table($t)->whereNotNull('user_id')->count();
    $say('- '.$label.': '.number_format($total).' rows; user_id set '.number_format($withUser).' -> target '.number_format($total).' after the fold');
}

/* ----------------------------------------------------------- plan artefact */
$plan = [
    'generated_at' => date('c'),
    'total_answers' => $totalAnswers,
    'editors' => array_values($editors),
    'regulars' => array_values($regulars),
    'light' => array_values($light),
    'targets' => array_values($targets),
    'retirees' => array_values($retirees),
    'T' => $T,
    'assign' => $assign,
    'orphans' => array_keys($orphans),
    'final_plan' => $final,
];
file_put_contents($root.'/reports/naturalize/.phase2b-plan.json', json_encode($plan));

$say('');
$say($execute ? 'ready to execute' : 'DRY RUN complete — nothing written');
$say('- plan artefact: reports/naturalize/.phase2b-plan.json');
