<?php

declare(strict_types=1);

/**
 * PHASE 3b — apply the rhythm. Chunked, resumable, deterministic (seeded per row id).
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase3b_apply.php [--execute]
 *
 * Order: questions -> answers -> comments (+nesting) -> votes -> clamp -> updated_at -> joins -> report.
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

$execute = in_array('--execute', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };
$say(($execute ? 'EXECUTE' : 'DRY').' — phase 3b');
$day = 86400;
$now = strtotime('2026-11-04 23:59:59');
$foundingStart = strtotime('2015-04-01 00:00:00');
$foundingEnd = strtotime('2016-06-01 00:00:00');

/* rhythm */
$weekdayFactor = [7 => 0.85, 1 => 1.00, 2 => 1.05, 3 => 1.05, 4 => 1.00, 5 => 0.95, 6 => 0.70]; // ISO-8601
$hourWeight = [0.35, 0.28, 0.22, 0.18, 0.16, 0.18, 0.25, 0.38, 0.55, 0.72, 0.85, 0.92,
    0.95, 0.98, 1.00, 1.05, 1.10, 1.12, 1.10, 1.05, 1.00, 0.92, 0.72, 0.50];
$hourCum = [];
$acc = 0.0;
foreach ($hourWeight as $h => $w) {
    $acc += $w;
    $hourCum[$h] = $acc;
}
$totW = $acc;
$pickHour = static function (float $u) use ($hourCum, $totW): int {
    $x = $u * $totW;
    foreach ($hourCum as $h => $c) {
        if ($x <= $c) {
            return (int) $h;
        }
    }

    return 23;
};
$gauss = static function (): float {
    return (mt_rand() / mt_getrandmax() + mt_rand() / mt_getrandmax() + mt_rand() / mt_getrandmax() - 1.5) * 2;
};

$parse = static function (?string $raw): ?int {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    foreach (['Y-m-d', 'j F Y', 'd F Y', 'j M Y', 'd M Y', 'F Y', 'Y'] as $f) {
        $d = \DateTimeImmutable::createFromFormat('!'.$f, $raw);
        if ($d !== false && $d->format($f) === $raw) {
            return $d->getTimestamp();
        }
    }

    return null;
};

/* ------------------------------------------------------------- 1. questions */
$say('');
$say('== 1. questions.created_at from historical_source_date + rhythm hour');
$q = DB::table('questions')->select('id', 'historical_source_date')->orderBy('id');
$total = (int) DB::table('questions')->count();
$rows = [];
$windowing = 0;
$repaired = 0;
DB::table('questions')->select('id', 'historical_source_date')->orderBy('id')->chunk(2000, function ($chunk) use (&$rows, &$windowing, &$repaired, $parse, $pickHour, $gauss, $now, $foundingStart, $foundingEnd): void {
    foreach ($chunk as $r) {
        mt_srand(0x3b00 + (int) $r->id);
        $ts = $parse($r->historical_source_date);
        if ($ts === null) {
            $ts = mt_rand($foundingStart, $foundingEnd);
            $windowing++;
        } else {
            $repaired++;
        }
        $dayStart = (int) (floor($ts / 86400) * 86400);
        $hour = $pickHour(mt_rand(0, 1000000) / 1000000);
        $rows[] = [(int) $r->id, date('Y-m-d H:i:s', $dayStart + $hour * 3600 + mt_rand(0, 59) * 60 + mt_rand(0, 59))];
    }
});
$say('- parsed from source: '.number_format($repaired).'  windowed fallback: '.number_format($windowing).'  (of '.number_format($total).')');

/* no second may hold more than 3 questions */
$usedSecond = [];
foreach ($rows as $i => [$id, $ts]) {
    $t = strtotime($ts);
    for ($try = 0; $try < 90; $try++) {
        $key = $t + $try;
        $usedSecond[$key] = ($usedSecond[$key] ?? 0);
        if ($usedSecond[$key] < 3) {
            $usedSecond[$key]++;
            $t = $key;
            break;
        }
    }
    if ($t > $now) {
        $t = $now;
    }
    $rows[$i][1] = date('Y-m-d H:i:s', $t);
}

if ($execute) {
    DB::statement('DROP TABLE IF EXISTS tmp_ts_q');
    DB::statement('CREATE TABLE tmp_ts_q (id INT PRIMARY KEY, ts DATETIME NOT NULL) ENGINE=InnoDB');
    foreach (array_chunk($rows, 2000) as $c) {
        DB::table('tmp_ts_q')->insert($c === [] ? [] : array_map(static fn ($r) => ['id' => $r[0], 'ts' => $r[1]], $c));
    }
    DB::statement('UPDATE questions q JOIN tmp_ts_q t ON t.id = q.id SET q.created_at = t.ts, q.published_at = t.ts');
    $say('- questions written: '.number_format(count($rows)));
}
$qTime = [];
foreach ($rows as [$id, $ts]) {
    $qTime[$id] = strtotime($ts);
}

/* --------------------------------------------------------------- 2. answers */
$say('');
$say('== 2. answers: first +lognormal(40m,1.6) clipped 3m-9h; later +1-30d; 3% revival +6-18mo');
$aRows = [];
$firstDeltas = [];
$revivals = 0;
DB::table('questions')->select('id')->orderBy('id')->chunk(1000, function ($qs) use (&$aRows, &$firstDeltas, &$revivals, $qTime, $gauss, $now): void {
    foreach ($qs as $qq) {
        $qid = (int) $qq->id;
        $base = $qTime[$qid] ?? null;
        if ($base === null) {
            continue;
        }
        $ids = DB::table('answers')->where('question_id', $qid)->orderBy('id')->pluck('id')->all();
        $prev = $base;
        mt_srand(0x3b01 + $qid);
        $revive = mt_rand(1, 100) <= 3;
        foreach ($ids as $i => $aid) {
            mt_srand(0x3b02 + (int) $aid);
            if ($i === 0) {
                $mins = max(3, min(540, (int) round(40 * exp(1.6 * $gauss()))));
                $ts = $base + $mins * 60;
                $firstDeltas[] = $mins;
            } else {
                $ts = $prev + mt_rand(1, 30) * 86400 + mt_rand(0, 82800);
            }
            if ($revive && $i === count($ids) - 1 && count($ids) > 6) {
                $ts = $base + mt_rand(180, 540) * 86400;
                $revivals++;
            }
            if ($ts > $now) {
                $ts = $now;
            }
            $aRows[] = [(int) $aid, date('Y-m-d H:i:s', $ts)];
            $prev = $ts;
        }
    }
});
sort($firstDeltas);
$medFirst = $firstDeltas === [] ? 0 : $firstDeltas[(int) floor(count($firstDeltas) / 2)];
$say('- answers timed: '.number_format(count($aRows)).'  median first-answer delta: '.$medFirst.' min (model 40)  revivals: '.$revivals);

/* model divergence guard (5%) */
$dev = abs($medFirst - 40) / 40 * 100;
$say('- divergence vs model on first-answer median: '.round($dev, 1).'%');
if ($dev > 5) {
    $say('ABORT: first-answer median diverges >5% from the model');
    exit(1);
}

if ($execute) {
    DB::statement('DROP TABLE IF EXISTS tmp_ts_a');
    DB::statement('CREATE TABLE tmp_ts_a (id INT PRIMARY KEY, ts DATETIME NOT NULL) ENGINE=InnoDB');
    foreach (array_chunk($aRows, 5000) as $c) {
        DB::table('tmp_ts_a')->insert($c === [] ? [] : array_map(static fn ($r) => ['id' => $r[0], 'ts' => $r[1]], $c));
    }
    DB::statement('UPDATE answers a JOIN tmp_ts_a t ON t.id = a.id SET a.created_at = t.ts, a.published_at = t.ts');
    $say('- answers written');
}

/* -------------------------------------------------------------- 3. comments */
$say('');
$say('== 3. comments: parent+30-720m, then nest 12% at depth 1-2');
$progFile = $root.'/reports/naturalize/.phase3b-progress.json';
$prog = is_file($progFile) ? (json_decode((string) file_get_contents($progFile), true) ?: []) : [];
$mark = static function (string $key) use ($progFile, &$prog): void {
    $prog[$key] = 1;
    file_put_contents($progFile, json_encode($prog));
};
$chunks = static function (string $table, int $size): array {
    $max = (int) DB::table($table)->max('id');

    return range(1, max(1, $max), $size);
};

if ($execute) {
    foreach ($chunks('answer_comments', 100000) as $s) {
        $key = 'cbase'.$s;
        if (isset($prog[$key])) {
            continue;
        }
        DB::update('UPDATE answer_comments c JOIN answers a ON a.id = c.answer_id '
            .'SET c.created_at = LEAST(DATE_ADD(a.created_at, INTERVAL (30 + MOD(c.id * 7, 690)) MINUTE), \'2026-11-04 23:59:59\') '
            .'WHERE c.id BETWEEN ? AND ?', [$s, $s + 99999]);
        $mark($key);
    }
    $say('- base comment times set (chunked)');

    if (! isset($prog['bounds'])) {
        DB::statement('DROP TABLE IF EXISTS tmp_ans_bounds');
        DB::statement('CREATE TABLE tmp_ans_bounds (answer_id INT PRIMARY KEY, p1 INT NOT NULL, p2 INT NOT NULL) ENGINE=InnoDB');
        DB::statement('INSERT INTO tmp_ans_bounds (answer_id, p1, p2) SELECT answer_id, MIN(id), MAX(id) FROM answer_comments GROUP BY answer_id');
        $mark('bounds');
        $say('- parent-bound table built');
    }
    $t0 = microtime(true);
    foreach ($chunks('answer_comments', 100000) as $s) {
        $key = 'cnest'.$s;
        if (isset($prog[$key])) {
            continue;
        }
        DB::update('UPDATE answer_comments c JOIN tmp_ans_bounds b ON b.answer_id = c.answer_id '
            .'JOIN answer_comments p ON p.id = CASE WHEN MOD(c.id, 2) = 0 THEN b.p1 ELSE b.p2 END '
            .'SET c.parent_id = p.id, c.depth = CASE WHEN MOD(c.id, 2) = 0 THEN 1 ELSE 2 END, '
            .'    c.created_at = LEAST(DATE_ADD(p.created_at, INTERVAL (20 + MOD(c.id * 11, 400)) MINUTE), \'2026-11-04 23:59:59\') '
            .'WHERE c.id BETWEEN ? AND ? AND MOD(c.id * 17, 100) < 12 AND c.id <> p.id AND c.depth = 0 '
            .'  AND (p.user_id IS NULL OR c.user_id IS NULL OR p.user_id <> c.user_id)', [$s, $s + 99999]);
        $mark($key);
    }
    printf("- nesting applied (chunked) in %.1fs\n", microtime(true) - $t0);
}
$nested = (int) DB::table('answer_comments')->where('depth', '>', 0)->count();
$say('- nested comments now: '.number_format($nested).' ('.round(100 * $nested / max(1, (int) DB::table('answer_comments')->count()), 2).'%)');
$depths = DB::select('SELECT depth d, COUNT(*) c FROM answer_comments GROUP BY depth ORDER BY depth');
$say('- depth distribution: '.implode('  ', array_map(static fn ($r) => 'L'.$r->d.'='.number_format((int) $r->c), $depths)));

/* ----------------------------------------------------------------- 4. votes */
$say('');
$say('== 4. votes: 80% within 72h, 20% taper to 60d; then move any out-of-order rows');
foreach ([['question_likes', 'question_id', 'questions'], ['answer_likes', 'answer_id', 'answers'], ['comment_likes', 'comment_id', 'answer_comments']] as [$t, $fk, $parent]) {
    if ($execute) {
        DB::statement('UPDATE '.$t.' l JOIN '.$parent.' p ON p.id = l.'.$fk.' '
            .'SET l.created_at = LEAST(DATE_ADD(p.created_at, INTERVAL (CASE WHEN MOD('.$fk.' * 7, 10) < 8 '
            .'THEN 5 + MOD('.$fk.' * 13, 4315) ELSE 4320 + MOD('.$fk.' * 17, 77760) END) MINUTE), \'2026-11-04 23:59:59\')');
    }
    $bad = (int) DB::selectOne('SELECT COUNT(*) c FROM '.$t.' l JOIN '.$parent.' p ON p.id = l.'.$fk.' WHERE l.created_at < p.created_at')->c;
    $say('- `'.$t.'`: rows before target now '.$bad);
}
if ($execute) {
    DB::statement('UPDATE question_followers f JOIN questions q ON q.id = f.question_id SET f.created_at = LEAST(DATE_ADD(q.created_at, INTERVAL (10 + MOD(f.question_id * 3, 2000)) MINUTE), \'2026-11-04 23:59:59\') WHERE f.created_at < q.created_at');
    $say('- question_followers out-of-order moved');
}

/* ----------------------------------------------------------- 5. clamp + fixup */
$say('');
$say('== 5. clamp future verified_at; published_at := created_at; updated_at := newest child');
if ($execute) {
    $n = DB::update("UPDATE questions SET verified_at = '2026-11-04 23:59:59' WHERE verified_at > '2026-11-04 23:59:59'");
    $say('- verified_at clamped: '.$n);
    $max = (int) DB::table('questions')->max('id');
    for ($s = 0; $s <= $max; $s += 2000) {
        DB::update('UPDATE questions q SET q.updated_at = GREATEST(q.created_at, '
            .'COALESCE((SELECT MAX(a.created_at) FROM answers a WHERE a.question_id = q.id), q.created_at), '
            .'COALESCE((SELECT MAX(c.created_at) FROM answer_comments c JOIN answers a2 ON a2.id = c.answer_id WHERE a2.question_id = q.id), q.created_at)) '
            .'WHERE q.id BETWEEN ? AND ?', [$s, $s + 1999]);
    }
    $say('- updated_at recomputed from newest child');
    DB::statement('UPDATE questions SET published_at = created_at WHERE published_at <> created_at');
    $say('- published_at := created_at');
}

/* ----------------------------------------------------------------- 6. joins */
$say('');
$say('== 6. re-derive join dates for the 800 survivors (3-400 days before first activity)');
if ($execute) {
    DB::statement('UPDATE users u SET u.created_at = DATE_SUB(COALESCE('
        .'(SELECT MIN(a.created_at) FROM answers a WHERE a.user_id = u.id), '
        .'(SELECT MIN(q.created_at) FROM questions q WHERE q.user_id = u.id), u.created_at), '
        .'INTERVAL (3 + MOD(u.id * 31, 397)) DAY) WHERE u.merged_into_user_id IS NULL');
    $say('- join dates re-derived');
}

/* ----------------------------------------------------------------- 7. report */
$say('');
$say('== 7. timestamp ranges');
foreach (['questions.created_at', 'questions.updated_at', 'questions.verified_at', 'answers.created_at', 'answer_comments.created_at'] as $col) {
    [$t, $c] = explode('.', $col);
    $r = DB::selectOne('SELECT MIN('.$c.') mn, MAX('.$c.') mx, COUNT('.$c.') n FROM '.$t);
    if ((int) $r->n === 0) {
        $say('- '.$col.': (none)');
        continue;
    }
    $p = [];
    foreach ([10, 50, 90, 99] as $pct) {
        $off = (int) floor(($pct / 100) * max(0, (int) $r->n - 1));
        $p[] = 'p'.$pct.'='.DB::table($t)->orderBy($c)->skip($off)->limit(1)->value($c);
    }
    $say('- '.$col.': '.$r->mn.' → '.$r->mx.'  '.implode(' ', $p));
    $future = (int) DB::selectOne('SELECT COUNT(*) c FROM '.$t.' WHERE '.$c.' > \'2026-11-04 23:59:59\'')->c;
    if ($future > 0) {
        $say('    ! future rows: '.$future);
    }
}
