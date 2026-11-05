<?php

declare(strict_types=1);

/** PHASE 4a — read-only: template titles, duplicate groups, overlap, merge proposal. */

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
$say = static function (string $l) use (&$out): void {
    $out[] = $l;
    echo $l, PHP_EOL;
};

$patterns = ['Explained Without Any Jargon', 'Complete Guide', 'Everything You Need to Know', 'Ultimate', 'Top ', 'in 20'];

$say('# Phase 4a — templates, duplicates, merge proposal (read-only)');
$say('');

/* --------------------------------------------------------- 1. template titles */
$say('## 1. Template-title matches');
$say('');
$say('| id | pattern | title |');
$say('|---|---|---|');
$matched = [];
foreach (DB::table('questions')->orderBy('id')->get(['id', 'title']) as $r) {
    foreach ($patterns as $p) {
        if (stripos((string) $r->title, $p) !== false) {
            $matched[$r->id] = $p;
            $say('| '.$r->id.' | '.$p.' | '.str_replace('|', '/', (string) $r->title).' |');
            break;
        }
    }
}
$say('- total: '.count($matched));

/* ---------------------------------------------------------- 2. zero-answer */
$say('');
$say('## 2. Zero-answer threads (all of them)');
$say('');
$say('| id | slug | created_at | published | hidden |');
$say('|---|---|---|---|---|');
foreach (DB::query()->from('questions as q')->whereNotExists(static fn ($s) => $s->selectRaw('1')->from('answers as a')->whereColumn('a.question_id', 'q.id'))->orderBy('q.id')->get(['q.id', 'q.slug', 'q.created_at', 'q.published_at', 'q.hidden_at']) as $z) {
    $say('| '.$z->id.' | '.$z->slug.' | '.$z->created_at.' | '.($z->published_at ? 'published' : 'no').' | '.($z->hidden_at ? 'hidden' : 'no').' |');
}
$say('- count: '.DB::selectOne('SELECT COUNT(*) c FROM questions q WHERE NOT EXISTS (SELECT 1 FROM answers a WHERE a.question_id = q.id)')->c);

/* ---------------------------------------------------------- 3. duplicates */
$say('');
$say('## 3. Duplicate title groups + answer overlap');
$say('');
$dups = DB::select("SELECT LOWER(REGEXP_REPLACE(title, '[^A-Za-z0-9]+', ' ')) n, COUNT(*) c FROM questions GROUP BY n HAVING COUNT(*) > 1 ORDER BY c DESC");
foreach ($dups as $d) {
    $ids = DB::table('questions')->select('id', 'title', 'slug', 'created_at')->whereRaw("LOWER(REGEXP_REPLACE(title, '[^A-Za-z0-9]+', ' ')) = ?", [$d->n])->orderBy('id')->get();
    $say('### group: '.$ids->first()->title.'  (x'.$d->c.')');
    $bodies = [];
    foreach ($ids as $q) {
        $ans = DB::table('answers')->where('question_id', $q->id)->orderBy('id')->get(['id', 'body']);
        $bodies[$q->id] = $ans;
        $say('- id '.$q->id.' · slug '.$q->slug.' · created '.$q->created_at.' · answers '.$ans->count());
    }
    foreach ($ids as $i => $a) {
        foreach ($ids as $j => $b) {
            if ($j <= $i) {
                continue;
            }
            $hash = static fn ($texts) => $texts->map(static fn ($s) => md5((string) $s))->all();
            $shared = count(array_intersect($hash($bodies[$a->id]->pluck('body')), $hash($bodies[$b->id]->pluck('body'))));
            $tok = static function ($texts): array {
                return array_unique(preg_split('/[^a-z0-9]+/', strtolower(implode(' ', $texts->all() ?: [])), -1, PREG_SPLIT_NO_EMPTY) ?: []);
            };
            $ta = $tok($bodies[$a->id]->pluck('body'));
            $tb = $tok($bodies[$b->id]->pluck('body'));
            $union = count(array_unique(array_merge($ta, $tb)));
            $jac = $union > 0 ? round(100 * count(array_intersect($ta, $tb)) / $union, 1) : 0;
            $say('  - '.$a->id.' vs '.$b->id.': identical answer bodies '.$shared.' · token Jaccard '.$jac.'%');
        }
    }
    $say('');
}

/* ---------------------------------------------------------- 4. overlap check */
$say('## 4. Do the 52 template titles collide with a duplicate group?');
$say('');
$dupIds = [];
foreach ($dups as $d) {
    foreach (DB::table('questions')->whereRaw("LOWER(REGEXP_REPLACE(title, '[^A-Za-z0-9]+', ' ')) = ?", [$d->n])->pluck('id') as $id) {
        $dupIds[(int) $id] = true;
    }
}
$collide = array_intersect(array_keys($matched), array_keys($dupIds));
$say('- template-matched ids that also sit in a duplicate group: '.(count($collide) ? implode(', ', $collide) : 'none'));
if ($collide === []) {
    $say('- the two jobs are independent and cannot collide.');
}

/* ---------------------------------------------------------- 5. proposal */
$say('');
$say('## 5. Merge proposal (proposed, not applied)');
$say('');
foreach ($dups as $d) {
    $ids = DB::table('questions')->select('id', 'title')->whereRaw("LOWER(REGEXP_REPLACE(title, '[^A-Za-z0-9]+', ' ')) = ?", [$d->n])->orderBy('id')->get();
    $counts = $ids->map(static fn ($q) => ['id' => (int) $q->id, 'ans' => (int) DB::table('answers')->where('question_id', $q->id)->count()]);
    $stubs = $counts->where('ans', 0)->pluck('id')->all();
    $live = $counts->where('ans', '>', 0)->sortByDesc('ans');
    $survivor = $live->isNotEmpty() ? (int) $live->first()['id'] : (int) $ids->last()->id;
    $say('- '.$ids->first()->title);
    $say('  · survivor: id '.$survivor.' · 301 the '.count($stubs).' empty twin(s): '.(implode(', ', $stubs) ?: 'none'));
    $say('  · action: '.(count($stubs) > 0 ? 'CONSOLIDATE — the loser is empty so nothing moves; hide it + canonical_url to the survivor' : 'DIFFERENTIATE — both carry answers'));
}

file_put_contents($root.'/reports/naturalize/phase4a-read.md', implode("\n", $out)."\n");
echo PHP_EOL.'written: reports/naturalize/phase4a-read.md ('.count($out).' lines)'.PHP_EOL;
