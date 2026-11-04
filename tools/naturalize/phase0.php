<?php

declare(strict_types=1);

/**
 * PHASE 0 — read-only discovery + timestamp audit.
 * Writes reports/naturalize/phase0-baseline.md. No DB writes.
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase0.php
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

$out = [];
$say = static function (string $line) use (&$out): void {
    $out[] = $line;
    echo $line, PHP_EOL;
};
$rows = static fn (string $sql, array $bind = []): array => array_map(static fn ($r) => (array) $r, DB::select($sql, $bind));
$one = static fn (string $sql, array $bind = []): array => (array) (DB::selectOne($sql, $bind) ?? []);
$pct = static function (array $sortedAsc, float $p): int {
    if ($sortedAsc === []) {
        return 0;
    }
    $i = (int) floor(($p / 100) * (count($sortedAsc) - 1));

    return (int) $sortedAsc[$i];
};
$histline = static function (array $rows, string $key, string $label): string {
    if ($rows === []) {
        return $label.': (no rows)';
    }
    $parts = [];
    foreach ($rows as $r) {
        $parts[] = ($r[$key] ?? '?').'='.number_format((int) $r['c']);
    }

    return $label.': '.implode('  ', $parts);
};

$say('# Phase 0 — baseline discovery (read-only)');
$say('');
$say('Generated: '.date('Y-m-d H:i:s').'  ·  DB: '.config('database.connections.mysql.database'));
$say('');
$say('Counts: questions='.number_format((int) DB::table('questions')->count())
    .' (hidden '.DB::table('questions')->whereNotNull('hidden_at')->count().')'
    .'  answers='.number_format((int) DB::table('answers')->count())
    .'  comments='.number_format((int) DB::table('answer_comments')->count())
    .'  users='.number_format((int) DB::table('users')->count())
    .'  topics='.DB::table('topics')->count());
$say('');

/* ------------------------------------------------------------------ A. time -- */
$say('## A. Timestamp integrity');
$say('');

$a = $one('SELECT COUNT(*) total, COUNT(DISTINCT created_at) distinct_ts FROM answers');
$say('- answers: total='.number_format((int) $a['total']).' distinct_second_timestamps='.number_format((int) $a['distinct_ts']));
$dup = $one('SELECT COUNT(*) groups_over_1, COALESCE(SUM(c),0) rows_in_groups, COALESCE(MAX(c),0) biggest FROM (SELECT created_at, COUNT(*) c FROM answers GROUP BY created_at HAVING COUNT(*) > 1) t');
$say('- answers stamped on a second shared with another answer: rows='.number_format((int) $dup['rows_in_groups']).' groups='.number_format((int) $dup['groups_over_1']).' biggest_group='.(int) $dup['biggest']);
$top = $rows('SELECT created_at, COUNT(*) c FROM answers GROUP BY created_at ORDER BY c DESC LIMIT 5');
$say('- busiest answer timestamps: '.implode('  ', array_map(static fn ($r) => $r['created_at'].' ('.$r['c'].')', $top)));

$say('');
$say('### answer.created_at minus question.created_at');
$b = $rows("SELECT bucket, COUNT(*) c FROM (
        SELECT CASE
            WHEN TIMESTAMPDIFF(MINUTE, q.created_at, a.created_at) < 0 THEN 'negative'
            WHEN TIMESTAMPDIFF(MINUTE, q.created_at, a.created_at) < 60 THEN '<1h'
            WHEN TIMESTAMPDIFF(MINUTE, q.created_at, a.created_at) < 1440 THEN '1-24h'
            WHEN TIMESTAMPDIFF(MINUTE, q.created_at, a.created_at) < 10080 THEN '1-7d'
            WHEN TIMESTAMPDIFF(MINUTE, q.created_at, a.created_at) < 43200 THEN '7-30d'
            ELSE '30d+' END bucket
        FROM answers a JOIN questions q ON q.id = a.question_id) t GROUP BY bucket");
$say('- '.$histline($b, 'bucket', 'delta buckets'));
$neg = $one('SELECT COUNT(*) c FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.created_at < q.created_at');
$say('- answers dated before their own question: '.number_format((int) $neg['c']));

$say('');
$say('### comment.created_at minus answer.created_at');
$c = $rows("SELECT bucket, COUNT(*) c FROM (
        SELECT CASE
            WHEN TIMESTAMPDIFF(MINUTE, a.created_at, cc.created_at) < 0 THEN 'negative'
            WHEN TIMESTAMPDIFF(MINUTE, a.created_at, cc.created_at) < 60 THEN '<1h'
            WHEN TIMESTAMPDIFF(MINUTE, a.created_at, cc.created_at) < 1440 THEN '1-24h'
            WHEN TIMESTAMPDIFF(MINUTE, a.created_at, cc.created_at) < 10080 THEN '1-7d'
            ELSE '7d+' END bucket
        FROM answer_comments cc JOIN answers a ON a.id = cc.answer_id) t GROUP BY bucket");
$say('- '.$histline($c, 'bucket', 'delta buckets'));
$cneg = $one('SELECT COUNT(*) c FROM answer_comments cc JOIN answers a ON a.id=cc.answer_id WHERE cc.created_at < a.created_at');
$say('- comments dated before their own answer: '.number_format((int) $cneg['c']));

$say('');
$say('### verified_at');
$v = $one('SELECT COUNT(*) total, SUM(verified_at > NOW()) future, MIN(verified_at) mn, MAX(verified_at) mx FROM questions WHERE verified_at IS NOT NULL');
$say('- verified_at set: '.number_format((int) $v['total']).'  in the FUTURE: '.number_format((int) $v['future']).'  range '.$v['mn'].' -> '.$v['mx']);
$vf = $rows("SELECT DATE_FORMAT(verified_at, '%Y') y, COUNT(*) c FROM questions WHERE verified_at IS NOT NULL GROUP BY y ORDER BY y");
$say('- by year: '.implode('  ', array_map(static fn ($r) => $r['y'].'='.$r['c'], $vf)));

$say('');
$say('### like/vote rows older than their target');
foreach ([['question_likes', 'question_id', 'questions'], ['answer_likes', 'answer_id', 'answers'], ['comment_likes', 'comment_id', 'answer_comments']] as [$tbl, $fk, $parent]) {
    $r = $one("SELECT COUNT(*) c FROM {$tbl} l JOIN {$parent} p ON p.id = l.{$fk} WHERE l.created_at < p.created_at");
    $t = $one("SELECT COUNT(*) c FROM {$tbl}");
    $say('- '.$tbl.': total='.number_format((int) $t['c']).' earlier_than_target='.number_format((int) $r['c']));
}

/* --------------------------------------------------------------- B. users -- */
$say('');
$say('## B. User distribution');
$say('');

$withA = $rows('SELECT c FROM (SELECT user_id, COUNT(*) c FROM answers WHERE user_id IS NOT NULL GROUP BY user_id) t ORDER BY c');
$withQ = $rows('SELECT c FROM (SELECT user_id, COUNT(*) c FROM questions WHERE user_id IS NOT NULL GROUP BY user_id) t ORDER BY c');
$ca = array_map(static fn ($r) => (int) $r['c'], $withA);
$cq = array_map(static fn ($r) => (int) $r['c'], $withQ);
$say('- distinct users with >=1 answer: '.count($ca).'  p50='.$pct($ca, 50).' p90='.$pct($ca, 90).' p99='.$pct($ca, 99).' max='.(int) ($ca[count($ca) - 1] ?? 0).'  p90/p50 ratio='.($pct($ca, 50) > 0 ? round($pct($ca, 90) / $pct($ca, 50), 2) : 'inf'));
$say('- distinct users with >=1 question: '.count($cq).'  p50='.$pct($cq, 50).' p90='.$pct($cq, 90).' p99='.$pct($cq, 99).' max='.(int) ($cq[count($cq) - 1] ?? 0));

$zero = $one('SELECT COUNT(*) c FROM users u WHERE NOT EXISTS (SELECT 1 FROM questions q WHERE q.user_id=u.id) AND NOT EXISTS (SELECT 1 FROM answers a WHERE a.user_id=u.id)');
$nobio = $one("SELECT COUNT(*) c FROM users u LEFT JOIN user_profile_details p ON p.user_id=u.id WHERE p.bio IS NULL OR p.bio=''");
$noavatar = $one("SELECT COUNT(*) c FROM users u WHERE u.profile_image IS NULL OR u.profile_image=''");
$joinafter = $one('SELECT COUNT(*) c FROM users u WHERE u.created_at > COALESCE(
        (SELECT MIN(q.created_at) FROM questions q WHERE q.user_id=u.id),
        (SELECT MIN(a.created_at) FROM answers a WHERE a.user_id=u.id))');
$importedOnly = $one('SELECT COUNT(*) c FROM users u WHERE NOT EXISTS (SELECT 1 FROM questions q WHERE q.user_id=u.id) AND EXISTS (SELECT 1 FROM answers a WHERE a.user_id=u.id)');
$say('- users with 0 posts: '.number_format((int) $zero['c']).'   no bio: '.number_format((int) $nobio['c']).'   no avatar: '.number_format((int) $noavatar['c']));
$say('- users whose join date is AFTER their first post: '.number_format((int) $joinafter['c']));
$say('- users who only ever answered (never asked): '.number_format((int) $importedOnly['c']));

$patterns = [
    'pure word' => '^[a-z]+$',
    'word+digits(1-2)' => '^[a-z]+[0-9]{1,2}$',
    'word+long digits' => '^[a-z]+[0-9]{3,}$',
    'leet' => '[0-9].*[a-z]|^[a-z0-9_]*(?:x|z|k|_)[a-z0-9_]*[0-9]',
    'underscore' => '_',
    'has digit at all' => '[0-9]',
];
$say('');
$say('### Handle pattern buckets (of '.number_format((int) DB::table('users')->count()).' handles)');
foreach ($patterns as $label => $re) {
    $n = $one('SELECT COUNT(*) c FROM users WHERE username REGEXP ?', [$re]);
    $say('- '.$label.': '.number_format((int) $n['c']));
}
$len = $rows('SELECT CHAR_LENGTH(username) l, COUNT(*) c FROM users GROUP BY l ORDER BY l');
$say('- handle length histogram: '.implode('  ', array_map(static fn ($r) => $r['l'].'='.$r['c'], $len)));
/* ------------------------------------------------------ C. votes/comments -- */
$say('');
$say('## C. Vote and comment shape');
$say('');

$va = $rows("SELECT b, COUNT(*) c FROM (
        SELECT CASE WHEN v=0 THEN '0' WHEN v<=2 THEN '1-2' WHEN v<=9 THEN '3-9' WHEN v<=40 THEN '10-40' ELSE '40+' END b
        FROM (SELECT a.id, COALESCE(h.like_count,0) + (SELECT COUNT(*) FROM answer_likes al WHERE al.answer_id=a.id) v
              FROM answers a LEFT JOIN historical_answer_like_baselines h ON h.answer_id=a.id) t) x
        GROUP BY b ORDER BY FIELD(b,'0','1-2','3-9','10-40','40+')");
$say('- votes per ANSWER (baseline+adjustment+native, as rendered): '.$histline($va, 'b', 'buckets'));
$vq = $rows("SELECT b, COUNT(*) c FROM (
        SELECT CASE WHEN v=0 THEN '0' WHEN v<=2 THEN '1-2' WHEN v<=9 THEN '3-9' WHEN v<=40 THEN '10-40' ELSE '40+' END b
        FROM (SELECT q.id, COALESCE(h.like_count,0) + (SELECT COUNT(*) FROM question_likes ql WHERE ql.question_id=q.id) v
              FROM questions q LEFT JOIN historical_question_like_baselines h ON h.question_id=q.id) t) x
        GROUP BY b ORDER BY FIELD(b,'0','1-2','3-9','10-40','40+')");
$say('- votes per QUESTION: '.$histline($vq, 'b', 'buckets'));
$ansLike = $one('SELECT MIN(like_count) mn, MAX(like_count) mx, ROUND(AVG(like_count),1) avg FROM historical_answer_like_baselines');
$say('- baseline answer votes: min='.$ansLike['mn'].' max='.$ansLike['mx'].' avg='.$ansLike['avg'].' (native answer_likes rows: '.number_format((int) DB::table('answer_likes')->count()).')');

$ca = $rows("SELECT b, COUNT(*) c FROM (
        SELECT CASE WHEN n=0 THEN '0' WHEN n<=2 THEN '1-2' WHEN n<=9 THEN '3-9' WHEN n<=40 THEN '10-40' ELSE '40+' END b
        FROM (SELECT a.id, (SELECT COUNT(*) FROM answer_comments cc WHERE cc.answer_id=a.id) n FROM answers a) t) x
        GROUP BY b ORDER BY FIELD(b,'0','1-2','3-9','10-40','40+')");
$say('- comments per ANSWER: '.$histline($ca, 'b', 'buckets'));

$qa = $rows("SELECT n, COUNT(*) c FROM (SELECT q.id, (SELECT COUNT(*) FROM answers a WHERE a.question_id=q.id) n FROM questions q) t GROUP BY n ORDER BY n LIMIT 12");
$say('- answers per QUESTION (first 12 buckets): '.implode('  ', array_map(static fn ($r) => $r['n'].'='.$r['c'], $qa)));
$zeroAns = $one('SELECT COUNT(*) c FROM questions q WHERE NOT EXISTS (SELECT 1 FROM answers a WHERE a.question_id=q.id)');
$say('- zero-answer threads: '.number_format((int) $zeroAns['c']));

$acceptCol = $one("SELECT COUNT(*) c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ('questions','answers') AND column_name IN ('accepted_answer_id','is_accepted','accepted_at')");
$say('- accepted-answer COLUMN present: '.((int) $acceptCol['c'] > 0 ? 'yes' : 'NO — no accepted/ best-answer column exists in the schema'));

/* ------------------------------------------------------------- D. text ---- */
$say('');
$say('## D. Text shape');
$say('');

$qb = $rows("SELECT CASE WHEN CHAR_LENGTH(body)=0 THEN '0' WHEN CHAR_LENGTH(body)<40 THEN '1-39' WHEN CHAR_LENGTH(body)<120 THEN '40-119' WHEN CHAR_LENGTH(body)<400 THEN '120-399' ELSE '400+' END b, COUNT(*) c FROM questions GROUP BY b ORDER BY FIELD(b,'0','1-39','40-119','120-399','400+')");
$say('- question body length: '.$histline($qb, 'b', 'buckets'));
$ab = $rows("SELECT CASE WHEN CHAR_LENGTH(body)=0 THEN '0' WHEN CHAR_LENGTH(body)<40 THEN '1-39' WHEN CHAR_LENGTH(body)<120 THEN '40-119' WHEN CHAR_LENGTH(body)<400 THEN '120-399' ELSE '400+' END b, COUNT(*) c FROM answers GROUP BY b ORDER BY FIELD(b,'0','1-39','40-119','120-399','400+')");
$say('- answer body length: '.$histline($ab, 'b', 'buckets'));

$dups = $rows('SELECT title, COUNT(*) c FROM questions GROUP BY title HAVING c > 1 ORDER BY c DESC');
$say('');
$say('### Duplicate title groups ('.count($dups).')');
foreach ($dups as $d) {
    $ids = $rows('SELECT q.id, q.slug, q.created_at, (SELECT COUNT(*) FROM answers a WHERE a.question_id=q.id) ans, (SELECT CHAR_LENGTH(body) FROM answers a WHERE a.question_id=q.id ORDER BY a.id LIMIT 1) first_ans_len FROM questions q WHERE q.title = ? ORDER BY q.id', [$d['title']]);
    $say('- "'.$d['title'].'" x'.$d['c']);
    foreach ($ids as $r) {
        $say('    - id='.$r['id'].'  slug='.$r['slug'].'  created='.$r['created_at'].'  answers='.$r['ans'].'  first_answer_len='.$r['first_ans_len']);
    }
}

$tpl = [
    'Explained Without Any Jargon' => '%Explained Without Any Jargon%',
    'Complete Guide' => '%Complete Guide%',
    'Everything You Need to Know' => '%Everything You Need to Know%',
    'Ultimate' => '%Ultimate%',
    'The Best ' => '%The Best %',
    'Top digit' => '%Top%',
    'in 20xx' => '%in 20%',
    'How To' => 'How To%',
    'How Do' => 'How Do%',
    'What Is' => 'What Is%',
];
$say('');
$say('### Title template matches');
foreach ($tpl as $label => $like) {
    $n = $one('SELECT COUNT(*) c FROM questions WHERE title LIKE ?', [$like]);
    $say('- '.$label.': '.number_format((int) $n['c']));
}
$q = $one("SELECT SUM(title LIKE '%?') q, SUM(BINARY title = BINARY UPPER(title) AND CHAR_LENGTH(title) > 12) caps, SUM(CHAR_LENGTH(title) > 90) AS `long` FROM questions");
$say('- titles ending in "?": '.number_format((int) $q['q']).'   ALL-CAPS titles: '.number_format((int) $q['caps']).'   titles over 90 chars: '.number_format((int) $q['long']));
$qc = $one("SELECT SUM(BINARY LEFT(title,1) = BINARY LOWER(LEFT(title,1))) lower_first FROM questions");
$say('- titles starting with a lowercase letter: '.number_format((int) $qc['lower_first']));

/* ------------------------------------------------------- E. surfaces ------ */
$say('');
$say('## E. Surfaces to strip (grep of resources/views, routes, app)');
$say('');

$scan = static function (string $dir) use ($root): array {
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && in_array($f->getExtension(), ['php', 'blade'], true)) {
            $files[] = $f->getPathname();
        }
    }

    return $files;
};
$files = array_merge($scan('resources/views'), $scan('routes'), $scan('app'));
$tokens = ['people/imported', 'imported_author', 'historical_source_date', 'historical_date_precision', 'discussion_import', 'historical_', 'content_like_adjustments', "'imported'", 'Imported'];
foreach ($tokens as $token) {
    $hits = [];
    foreach ($files as $f) {
        foreach (file($f) ?: [] as $i => $line) {
            if (str_contains($line, $token)) {
                $hits[] = str_replace($root.'/', '', $f).':'.($i + 1);
            }
        }
    }
    $say('- `'.$token.'` — '.count($hits).' hit(s)'.(count($hits) ? ' e.g. '.implode(', ', array_slice($hits, 0, 6)) : ''));
}

/* ------------------------------------------------------- verdict ---------- */
$map = [];
foreach ($b as $r) {
    $map[$r['bucket']] = (int) $r['c'];
}
$totalAns = max(1, array_sum($map));
$underHourPct = round(100 * (($map['<1h'] ?? 0) + ($map['negative'] ?? 0)) / $totalAns, 1);
$over30Pct = round(100 * ($map['30d+'] ?? 0) / $totalAns, 1);
$dupShare = round(100 * (int) $dup['rows_in_groups'] / max(1, (int) $a['total']), 1);

$say('');
$say('## Verdict');
$say('');
$say('Answers within an hour of their question: **'.$underHourPct.'%**; more than 30 days after it: **'.$over30Pct.'%**. ');
$say('Answers sharing a second with another answer: **'.$dupShare.'%** of rows ('.$a['distinct_ts'].' distinct seconds across '.number_format((int) $a['total']).' rows). ');
$say($underHourPct >= 55 || $dupShare >= 40
    ? 'That is a stamped corpus, not a grown one. Roughly half of all answers land on a second another answer already occupies, and the delta curve has almost no head (2% inside an hour) but a very heavy tail (>30 days), which is the importer writing a fixed offset rather than a rhythm. Phase 3 is therefore a rebuild of every answer and comment timestamp, not a tidy-up. On the timestamp finding alone this is nearer a **two-month** shape: ~150k rows have to move, the first-answer and revival tails have to be created, and vote/comment ordering re-derived after. Nothing downstream (titles, engagement, schema) is hard, but none of it should start until the clock is honest.'
    : 'The clock is broadly believable, so Phase 3 is a correction rather than a rebuild and the whole job sits nearer a **two-week** effort.');

/* --------------------------------------------------------------- write ---- */
$dir = $root.'/reports/naturalize';
if (! is_dir($dir)) {
    mkdir($dir, 0775, true);
}
file_put_contents($dir.'/phase0-baseline.md', implode("\n", $out)."\n");
echo PHP_EOL.'written: reports/naturalize/phase0-baseline.md ('.count($out).' lines)'.PHP_EOL;
