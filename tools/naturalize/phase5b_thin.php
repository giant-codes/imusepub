<?php

declare(strict_types=1);

/**
 * PHASE 5b (steps 3-5) — zero cohort, per-thread thinning, author rebalance.
 * Hides answers (never deletes). Dry-run by default; --execute to write.
 *
 * Usage: php tools/naturalize/phase5b_thin.php [--execute]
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

$exec = in_array('--execute', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };

$rng = static fn (int $seed): float => ((crc32('nb'.$seed) % 100000) / 100000.0);

/** deterministic negative-binomial-ish draw, mean $mean, capped */
$nb = static function (int $seed, float $mean, int $cap) use ($rng): int {
    $u = [$rng($seed), $rng($seed * 7 + 1), $rng($seed * 13 + 2)];
    $gamma = 3.0 * $mean / 3.0 * (-log(max(1e-6, $u[0]) * max(1e-6, $u[1]) * max(1e-6, $u[2])) / 3.0);
    $lambda = max(0.05, $gamma);
    $p = exp(-$lambda);
    $cum = $p;
    $k = 0;
    $target = $rng($seed * 31 + 3);
    while ($cum < $target && $k < $cap) {
        $k++;
        $p *= $lambda / $k;
        $cum += $p;
    }

    return min($cap, $k);
};

/* ------------------------------------------------------------------ live set */
$liveThreads = DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->orderBy('id')->pluck('id')->map(static fn ($v) => (int) $v)->all();
$total = count($liveThreads);
$say($exec ? 'EXECUTE' : 'DRY');
$say('- live threads: '.number_format($total));

$byThread = [];
foreach (DB::table('answers')->whereNull('hidden_at')->whereNotNull('published_at')->orderBy('id')->select('id', 'question_id')->cursor() as $a) {
    $byThread[(int) $a->question_id][] = (int) $a->id;
}
$say('- live answers: '.number_format(array_sum(array_map('count', $byThread))));
$totalLive = array_sum(array_map('count', $byThread));

/* ------------------------------------------------------------------ step 3: zero cohort */
$thinOrder = $liveThreads;
usort($thinOrder, static fn ($a, $b) => (count($byThread[$a] ?? []) <=> count($byThread[$b] ?? [])) ?: ($a <=> $b));
$zeroCount = (int) round(0.12 * $total);
$zeroThreads = array_slice($thinOrder, 0, $zeroCount);
$zeroSet = array_fill_keys($zeroThreads, true);
$zeroAnswers = 0;
foreach ($zeroThreads as $t) { $zeroAnswers += count($byThread[$t] ?? []); }
$say('- step 3: zero cohort '.number_format($zeroCount).' threads, hiding '.number_format($zeroAnswers).' answers');
$say('  cohort size range: '.count($byThread[$zeroThreads[0]] ?? []).' .. '.count($byThread[$zeroThreads[$zeroCount - 1]] ?? []).' answers');

/* ------------------------------------------------------------------ step 4: per-thread target */
$hide = [];
$retained = 0;
foreach ($liveThreads as $t) {
    $ids = $byThread[$t] ?? [];
    if (isset($zeroSet[$t])) {
        foreach ($ids as $aid) { $hide[$aid] = 1; }
        continue;
    }
    if ($ids === []) { continue; }
    $target = min(max(1, $nb($t, 8.0, 25)), count($ids));
    $keep = [$ids[0]];
    $len = DB::table('answers')->where('question_id', $t)->whereNull('hidden_at')->orderByRaw('CHAR_LENGTH(body) DESC')->orderBy('id')->limit(1)->pluck('id')->first();
    if ($len) { $keep[] = (int) $len; }
    $top = DB::table('answers as a')->where('a.question_id', $t)->whereNull('a.hidden_at')
        ->orderByRaw(\App\Support\LikeCount::answerExpr('a').' DESC')->orderBy('a.id')->limit(1)->pluck('a.id')->first();
    if ($top) { $keep[] = (int) $top; }
    $keep = array_values(array_unique($keep));
    foreach ($ids as $aid) {
        if (count($keep) >= $target) { break; }
        if (! in_array($aid, $keep, true)) { $keep[] = $aid; }
    }
    $keepSet = array_fill_keys($keep, true);
    foreach ($ids as $aid) {
        if (! isset($keepSet[$aid])) { $hide[$aid] = 1; }
    }
    $retained += $target;
}
$say('- step 4: retaining '.number_format($retained).' answers, hiding '.number_format(count($hide) - $zeroAnswers).' surplus');

/* ------------------------------------------------------------------ step 5: author rebalance */
$plan = json_decode((string) @file_get_contents($root.'/reports/naturalize/.phase2b-plan.json'), true) ?: [];
$planned = [];
foreach (($plan['T'] ?? $plan['targets'] ?? []) as $key => $target) {
    if (str_starts_with((string) $key, 'h:')) {
        $uid = (int) DB::table('users')->where('username', substr((string) $key, 2))->value('id');
        if ($uid > 0) { $planned[$uid] = (int) $target; }
        continue;
    }
    $planned[(int) $key] = (int) $target;
}
$say('- step 5: plan targets loaded: '.count($planned).' (of '.count($plan['T'] ?? []).') · sum '.number_format(array_sum($planned)));
$authorOf = [];
$threadOf = [];
foreach (DB::table('answers')->select('id', 'user_id', 'question_id')->cursor() as $a) {
    $authorOf[(int) $a->id] = (int) $a->user_id;
    $threadOf[(int) $a->id] = (int) $a->question_id;
}
$scale = $retained / max(1, array_sum(array_map('count', $byThread)));
$keepPer = [];
foreach ($byThread as $t => $ids) {
    foreach ($ids as $aid) {
        if (! isset($hide[$aid])) { $u = $authorOf[$aid] ?? 0; $keepPer[$u] = ($keepPer[$u] ?? 0) + 1; }
    }
}
$need = [];
foreach (array_keys($keepPer) as $uid) {
    $need[$uid] = max(1, (int) round(($planned[(string) $uid] ?? $planned[$uid] ?? $keepPer[$uid]) * $scale));
}
$over = 0; $under = 0;
foreach ($need as $uid => $n) {
    $k = $keepPer[$uid] ?? 0;
    if ($k > $n) { $over++; } elseif ($k < $n) { $under++; }
}
$say('- step 5 before rebalance: over '.$over.' · under '.$under.' · sum(need) '.number_format(array_sum($need)).' · sum(keep) '.number_format(array_sum($keepPer)));

/* ------------------------------------------------------------------ step 5 (cont): swap to hit the curve */
$threadKept = [];
foreach ($byThread as $t => $ids) {
    if (isset($zeroSet[$t])) { continue; }
    $n = 0;
    foreach ($ids as $aid) { if (! isset($hide[$aid])) { $n++; } }
    $threadKept[$t] = $n;
}
$byAuthorKept = [];
$byAuthorHidden = [];
foreach ($byThread as $t => $ids) {
    foreach ($ids as $aid) {
        $u = $authorOf[$aid] ?? 0;
        if (isset($hide[$aid])) { $byAuthorHidden[$u][] = $aid; } else { $byAuthorKept[$u][] = $aid; }
    }
}
$movedHide = 0;
$movedShow = 0;
for ($pass = 1; $pass <= 4; $pass++) {
    $hid = 0;
    $sho = 0;
    foreach ($need as $uid => $n) {
        $have = count($byAuthorKept[$uid] ?? []);
        // over: hide extras, never emptying a thread
        while ($have > $n) {
            $cand = null;
            foreach ($byAuthorKept[$uid] as $i => $aid) {
                $t = $threadOf[$aid] ?? 0;
                if (($threadKept[$t] ?? 0) > 1) { $cand = $i; break; }
            }
            if ($cand === null) { break; }
            $aid = $byAuthorKept[$uid][$cand];
            unset($byAuthorKept[$uid][$cand]);
            $byAuthorKept[$uid] = array_values($byAuthorKept[$uid]);
            $byAuthorHidden[$uid][] = $aid;
            $hide[$aid] = 1;
            $threadKept[$threadOf[$aid]]--;
            $have--;
            $hid++;
            $movedHide++;
        }
        // under: unhide, skipping the zero cohort
        while ($have < $n && ! empty($byAuthorHidden[$uid])) {
            $aid = null;
            foreach ($byAuthorHidden[$uid] as $i => $cand) {
                if (! isset($zeroSet[$threadOf[$cand] ?? 0])) { $aid = $i; break; }
            }
            if ($aid === null) { break; }
            $aidv = $byAuthorHidden[$uid][$aid];
            unset($byAuthorHidden[$uid][$aid]);
            $byAuthorHidden[$uid] = array_values($byAuthorHidden[$uid]);
            $byAuthorKept[$uid][] = $aidv;
            unset($hide[$aidv]);
            $threadKept[$threadOf[$aidv]]++;
            $have++;
            $sho++;
            $movedShow++;
        }
    }
    $say('  rebalance pass '.$pass.': hid '.$hid.' · unhid '.$sho);
    if ($hid + $sho === 0) { break; }
}
$finalOver = 0; $finalUnder = 0;
foreach ($need as $uid => $n) {
    $have = count($byAuthorKept[$uid] ?? []);
    if ($have > $n) { $finalOver++; } elseif ($have < $n) { $finalUnder++; }
}
$visiblePerAuthor = array_map('count', $byAuthorKept);
sort($visiblePerAuthor);
$vp = static function (float $p) use ($visiblePerAuthor): int {
    $n = count($visiblePerAuthor);
    return $n === 0 ? 0 : (int) $visiblePerAuthor[(int) floor(($p / 100) * ($n - 1))];
};
$say('- step 5 final: over '.$finalOver.' · under '.$finalUnder.' · visible answers '.number_format(array_sum($visiblePerAuthor)));
$say('  visible per author: min '.($visiblePerAuthor[0] ?? 0).' p10 '.$vp(10).' p50 '.$vp(50).' p90 '.$vp(90).' p99 '.$vp(99).' max '.($visiblePerAuthor[count($visiblePerAuthor) - 1] ?? 0).' · p90/p50 '.($vp(50) > 0 ? round($vp(90) / $vp(50), 2) : 'inf'));
$emptyThreads = 0;
foreach ($threadKept as $t => $n) { if ($n === 0) { $emptyThreads++; } }
$say('- threads with 0 visible answers: '.$emptyThreads.' (of '.count($threadKept).')');


$say('');
$say($exec ? 'EXECUTE' : 'DRY RUN — nothing written');
if ($exec) {
    foreach (array_chunk(array_keys($hide), 20000) as $chunk) {
        DB::table('answers')->whereIn('id', $chunk)->update(['hidden_at' => now()]);
    }
    $say('hidden: '.number_format(count($hide)).' answers');
    $say('visible: '.number_format($totalLive - count($hide)));
}
file_put_contents($root.'/reports/naturalize/.phase5b-zero-threads.json', json_encode(array_keys($zeroSet)));

