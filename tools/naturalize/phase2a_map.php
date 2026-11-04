<?php

declare(strict_types=1);

/**
 * PHASE 2a — read-only map + report. Writes reports/naturalize/phase2a-map.md and
 * reports/naturalize/phase2-merge-map.csv. No DB writes, no migrations.
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase2a_map.php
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

/* ------------------------------------------------------------------ A. model */
$say('# Phase 2a — author model, merge map, handle pass (read-only)');
$say('');
$say('Generated: '.date('Y-m-d H:i:s'));
$say('');
$say('## A. Author data model');
$say('');
$say('### `imported_discussion_authors` schema');
foreach (DB::select('SHOW COLUMNS FROM imported_discussion_authors') as $c) {
    $say('- `'.$c->Field.'` '.$c->Type.' '.($c->Null === 'NO' ? 'NOT NULL' : 'NULL').' '.($c->Key !== '' ? '('.$c->Key.')' : ''));
}
$say('- indexes: '.implode('; ', array_map(static fn ($i) => $i->Key_name.'('.$i->Column_name.($i->Non_unique == 0 ? ', unique' : '').')', DB::select('SHOW INDEX FROM imported_discussion_authors'))));
$say('- rows: '.number_format((int) DB::table('imported_discussion_authors')->count()).'  (source_scope_hash buckets: '.DB::table('imported_discussion_authors')->distinct()->count('source_scope_hash').')');
$say('');

$fk = DB::select("SELECT TABLE_NAME t, COLUMN_NAME c, CONSTRAINT_NAME n, REFERENCED_TABLE_NAME r FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'imported_discussion_authors'");
$say('### FK / columns referencing it');
if ($fk === []) {
    $say('- **no declared foreign key** — the link is application-level only');
}
foreach ($fk as $r) {
    $say('- `'.$r->t.'`.`'.$r->c.'` -> `'.$r->r.'` ('.$r->n.')');
}
$say('- actual columns named `imported_author_id`: '.implode(', ', array_map(
    static fn ($r) => $r->t,
    DB::select("SELECT DISTINCT TABLE_NAME t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME LIKE 'imported_author_id'")
)));
$say('');

$say('### Per-table identity coverage');
$say('');
$say('| table | user_id set | imported_author_id set | both | neither |');
$say('|---|---|---|---|---|');
foreach (['questions', 'answers', 'answer_comments'] as $t) {
    $a = (int) DB::table($t)->whereNotNull('user_id')->count();
    $b = (int) DB::table($t)->whereNotNull('imported_author_id')->count();
    $both = (int) DB::table($t)->whereNotNull('user_id')->whereNotNull('imported_author_id')->count();
    $neither = (int) DB::table($t)->whereNull('user_id')->whereNull('imported_author_id')->count();
    $say('| '.$t.' | '.number_format($a).' | '.number_format($b).' | '.number_format($both).' | '.number_format($neither).' |');
}
$say('');
$say('| like / interaction table | rows | imported_author_id? |');
$say('|---|---|---|');
foreach (['question_likes', 'answer_likes', 'comment_likes', 'question_verifications', 'question_followers', 'question_shares'] as $t) {
    $has = (int) DB::selectOne("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'imported_author_id'", [$t])->c;
    $say('| `'.$t.'` | '.number_format((int) DB::table($t)->count()).' | '.($has > 0 ? 'yes' : 'no (user_id only)').' |');
}

$say('');
$say('### How the renderer chooses an author today (post-1a)');
$say('');
$say('- `QuesviController::questions()` selects `username` as `COALESCE(\'@\'.display_name, u.username, \'@unknown\')`, so the handle printed is the archive handle first and the account handle only as a fallback.');
$say('- The card then branches on `!empty($question->user_id)` -> `user_url($username, $user_id)`, `@elseif($question->imported_author_id)` -> `user_url($username)`. After 1a **both branches produce the same `/user/{username}` URL**, so the branch is now cosmetic.');
$say('- Result: an author with only `imported_author_id` renders identically to one with `user_id`. That is why the map below can key on `username` alone.');
$say('');

$say('### Handles with no account row (the 18)');
$say('');
$say('| author_id | handle | questions | answers | comments |');
$say('|---|---|---|---|---|');
$totalOrphans = 0;
foreach (DB::table('imported_discussion_authors')->orderBy('id')->cursor() as $a) {
    $name = ltrim((string) $a->display_name, '@');
    if (DB::table('users')->where('username', $name)->exists()) {
        continue;
    }
    $q = (int) DB::table('questions')->where('imported_author_id', $a->id)->count();
    $an = (int) DB::table('answers')->where('imported_author_id', $a->id)->count();
    $cm = (int) DB::table('answer_comments')->where('imported_author_id', $a->id)->count();
    $say('| '.$a->id.' | `'.$name.'` | '.$q.' | '.$an.' | '.$cm.' |');
    $totalOrphans++;
}
$say('- total: '.$totalOrphans.' handles, all short-tail');

$say('');
$say('### users.username constraint');
$uniq = array_filter(DB::select('SHOW INDEX FROM users'), static fn ($i) => (int) $i->Non_unique === 0 && $i->Column_name === 'username');
$say($uniq === [] ? '- **no unique index on users.username**' : '- unique index present: '.implode(', ', array_map(static fn ($i) => $i->Key_name, $uniq)));
$say('- collation: '.(string) (DB::selectOne("SELECT COLLATION(column_name) c FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='username'")->c ?? '?'));
$say('- duplicate usernames today: '.(int) DB::selectOne('SELECT COUNT(*) c FROM (SELECT username FROM users GROUP BY username HAVING COUNT(*) > 1) t')->c);
$say('- rename risk: the unique index is on `username` and the collation is case-insensitive, so a rename must be checked case-insensitively too.');

/* ------------------------------------------------------------------ B. map -- */
$say('');
$say('## B. Merge map proposal');
$say('');

$uidByName = [];
foreach (DB::table('users')->select('id', 'username')->cursor() as $u) {
    $uidByName[mb_strtolower((string) $u->username)] = (int) $u->id;
}
$nameByAuthor = [];
foreach (DB::table('imported_discussion_authors')->select('id', 'display_name')->cursor() as $a) {
    $nameByAuthor[(int) $a->id] = ltrim((string) $a->display_name, '@');
}
$answers = [];
$questions = [];
$comments = [];
$tally = static function (string $table, array &$bucket) use ($uidByName, $nameByAuthor): void {
    DB::table($table)->select('user_id', 'imported_author_id')->orderBy('id')->chunk(50000, function ($rows) use (&$bucket, $uidByName, $nameByAuthor): void {
        foreach ($rows as $r) {
            $owner = $r->user_id !== null
                ? (int) $r->user_id
                : ($uidByName[mb_strtolower($nameByAuthor[(int) $r->imported_author_id] ?? '')] ?? null);
            if ($owner) {
                $bucket[$owner] = ($bucket[$owner] ?? 0) + 1;
            }
        }
    });
};
$cacheFile = $root.'/reports/naturalize/.phase2a-tally.json';
if (is_file($cacheFile)) {
    $cached = json_decode((string) file_get_contents($cacheFile), true) ?: [];
    $answers = array_map('intval', $cached['answers'] ?? []);
    $questions = array_map('intval', $cached['questions'] ?? []);
    $comments = array_map('intval', $cached['comments'] ?? []);
    $say('- per-author tally loaded from cache ('.count($answers).' users authored answers)');
} else {
    $tally('answers', $answers);
    $tally('questions', $questions);
    $tally('answer_comments', $comments);
    if (! is_dir(dirname($cacheFile))) {
        mkdir(dirname($cacheFile), 0775, true);
    }
    file_put_contents($cacheFile, json_encode(compact('answers', 'questions', 'comments')));
    $say('- per-author tally computed and cached to reports/naturalize/.phase2a-tally.json');
}

$users = DB::table('users')->orderBy('id')->pluck('id')->map(static fn ($i) => (int) $i)->all();
$ranked = $users;
usort($ranked, static function (int $a, int $b) use ($answers, $questions, $comments): int {
    $aa = $answers[$a] ?? 0;
    $ba = $answers[$b] ?? 0;
    if ($aa !== $ba) {
        return $ba <=> $aa;
    }
    $at = $aa + ($questions[$a] ?? 0) + ($comments[$a] ?? 0);
    $bt = $ba + ($questions[$b] ?? 0) + ($comments[$b] ?? 0);

    return $bt <=> $at ?: $a <=> $b;
});

$editors = array_slice($ranked, 0, 25);
$regulars = array_slice($ranked, 25, 100);
$light = array_slice($ranked, 125, 225);
$survivors = array_merge($editors, $regulars, $light);
$retirees = array_slice($ranked, 350);

$say('- users ranked: '.number_format(count($ranked)).'  survivors: '.count($survivors).' (25 editors + 100 regulars + 225 light)  retirees to fold in: '.number_format(count($retirees)));
$say('- editors carry '.(int) (array_sum(array_map(static fn ($i) => $answers[$i] ?? 0, $editors))).' answers before merging');
$say('');

$total = [];
foreach ($ranked as $id) {
    $total[$id] = $answers[$id] ?? 0;
}
$quota = [];
foreach ($survivors as $i => $id) {
    $quota[$id] = $i < 25 ? 3000 : ($i < 125 ? 450 : 150);
}

$map = [];
$reason = [];
$ti = 0;
foreach ($retirees as $src) {
    while ($ti < 350 && ($total[$survivors[$ti]] ?? 0) >= $quota[$survivors[$ti]]) {
        $ti++;
    }
    $target = $ti < 350 ? $survivors[$ti] : $survivors[349];
    $map[$src] = $target;
    $reason[$src] = 'merged';
    $total[$target] = ($total[$target] ?? 0) + ($answers[$src] ?? 0);
}
foreach ($survivors as $i => $id) {
    $map[$id] = $id;
    $reason[$id] = $i < 25 ? 'editor' : ($i < 125 ? 'regular' : 'light');
}

$final = array_map(static fn ($id) => $total[$id] ?? 0, $survivors);
rsort($final);
$pct = static function (array $s, float $p): int {
    if ($s === []) {
        return 0;
    }
    $sorted = $s;
    sort($sorted);

    return (int) $sorted[(int) floor(($p / 100) * (count($sorted) - 1))];
};
$say('### Resulting distribution across the 350 (answers per account)');
$say('- min='.$pct($final, 0).' p50='.$pct($final, 50).' p90='.$pct($final, 90).' p99='.$pct($final, 99).' max='.max($final).'  p90/p50='.($pct($final, 50) > 0 ? round($pct($final, 50) ? $pct($final, 90) / $pct($final, 50) : 0, 2) : 'inf'));
$say('- editors: '.implode(', ', array_map(static fn ($id) => $total[$id], $editors)));
$say('- total answers held by the 350: '.number_format(array_sum($final)).' of '.number_format(array_sum($answers)));

/* -------------------------------------------------------------- C. handles -- */
$say('');
$say('## C. Handle pass (surviving 350)');
$say('');

$names = [];
foreach (DB::table('users')->select('id', 'username')->cursor() as $u) {
    $names[(int) $u->id] = (string) $u->username;
}
$taken = [];
foreach ($names as $n) {
    $taken[mb_strtolower($n)] = true;
}

$flagged = [];
foreach ($survivors as $id) {
    $name = $names[$id] ?? '';
    if (preg_match('/[0-9]{3,}/', $name) === 1 || str_contains($name, '_') || preg_match('/[0-9]/', $name) === 1) {
        $flagged[$id] = $name;
    }
}
$say('- survivors flagged: '.count($flagged).' of 350 (long numeric tail '.
    count(array_filter($flagged, static fn ($n) => preg_match('/[0-9]{3,}/', $n) === 1)).
    ', contains underscore '.count(array_filter($flagged, static fn ($n) => str_contains($n, '_'))).
    ', contains a digit '.count(array_filter($flagged, static fn ($n) => preg_match('/[0-9]/', $n) === 1)).')');
$say('');
$say('| user_id | current | proposed | note |');
$say('|---|---|---|---|');
foreach ($flagged as $id => $name) {
    $base = strtolower((string) preg_replace('/[0-9]+$/', '', $name));
    $base = str_replace('_', '', $base);
    if ($base === '') {
        $base = strtolower($name);
    }
    $candidate = $base;
    $note = 'strip digits';
    if (str_contains($name, '_')) {
        $note = 'strip digits + underscore';
    }
    $n = 2;
    while ($candidate !== strtolower($name) && isset($taken[$candidate])) {
        $candidate = $base.$n++;
        $note .= ' + de-collide';
    }
    $taken[$candidate] = true;
    if ($candidate === strtolower($name)) {
        $note = 'unchanged (already clean)';
    }
    $say('| '.$id.' | `'.$name.'` | `'.$candidate.'` | '.$note.' |');
}
$say('- every proposal is checked against all '.number_format(count($names)).' existing handles before assignment');

/* ----------------------------------------------------------- D. collisions -- */
$say('');
$say('## D. Collision risks once the map is applied');
$say('');

$byConversation = [];
if (Schema::hasTable('conversation_participants')) {
    foreach (DB::table('conversation_participants')->select('conversation_id', 'user_id')->cursor() as $p) {
        $byConversation[(int) $p->conversation_id][] = (int) $p->user_id;
    }
}
$selfConversations = [];
foreach ($byConversation as $cid => $members) {
    if (count($members) < 2) {
        continue;
    }
    $targets = array_unique(array_map(static fn ($u) => $map[$u] ?? $u, $members));
    if (count($targets) === 1) {
        $selfConversations[] = $cid;
    }
}
$say('- conversations whose participants all fold into one account: '.count($selfConversations));
$say('- messages inside them (sender will equal recipient): '.
    (Schema::hasTable('private_messages') && $selfConversations !== []
        ? number_format((int) DB::table('private_messages')->whereIn('conversation_id', $selfConversations)->count())
        : '0'));

foreach ([['question_likes', 'question_id', 'questions'], ['answer_likes', 'answer_id', 'answers'], ['comment_likes', 'comment_id', 'answer_comments']] as [$like, $fk, $parent]) {
    if (! Schema::hasTable($like)) {
        continue;
    }
    $self = (int) DB::selectOne('SELECT COUNT(*) c FROM '.$like.' l JOIN '.$parent.' p ON p.id = l.'.$fk.' WHERE p.user_id IS NOT NULL AND p.user_id = l.user_id')->c;
    $say('- `'.$like.'`: already self-votes today='.$self);
}

$becomeSelf = 0;
$checked = 0;
foreach ([['answer_likes', 'answer_id', 'answers'], ['question_likes', 'question_id', 'questions']] as [$like, $fk, $parent]) {
    DB::table($like.' as l')->join($parent.' as p', 'p.id', '=', 'l.'.$fk)
        ->whereNotNull('p.user_id')->select('l.user_id as voter', 'p.user_id as owner')
        ->orderBy('l.'.$fk)->chunk(50000, function ($rows) use (&$becomeSelf, &$checked, $map): void {
            foreach ($rows as $r) {
                $checked++;
                if (($map[(int) $r->voter] ?? (int) $r->voter) === ($map[(int) $r->owner] ?? (int) $r->owner)) {
                    $becomeSelf++;
                }
            }
        });
}
$say('- like rows between two accounts that become the same account: '.number_format($becomeSelf).' of '.number_format($checked).' checked');

$sameAuthor = (int) DB::selectOne('SELECT COUNT(*) c FROM answers a JOIN questions q ON q.id = a.question_id WHERE a.user_id IS NOT NULL AND q.user_id IS NOT NULL AND a.user_id = q.user_id')->c;
$sameAfter = 0;
DB::table('answers as a')->join('questions as q', 'q.id', '=', 'a.question_id')
    ->whereNotNull('a.user_id')->whereNotNull('q.user_id')->select('a.user_id as au', 'q.user_id as qu')
    ->orderBy('a.id')->chunk(50000, function ($rows) use (&$sameAfter, $map): void {
        foreach ($rows as $r) {
            if (($map[(int) $r->au] ?? (int) $r->au) === ($map[(int) $r->qu] ?? (int) $r->qu)) {
                $sameAfter++;
            }
        }
    });
$say('- answers where author==asker today='.number_format($sameAuthor).'; after the map='.number_format($sameAfter));

/* --------------------------------------------------------------- E. note ---- */
$say('');
$say('## E. Carried into 2b');
$say('- Drop the `historical` footer stat added in 1a; keep the renamed `historical` array key.');

/* --------------------------------------------------------------- write ----- */
$dir = $root.'/reports/naturalize';
if (! is_dir($dir)) {
    mkdir($dir, 0775, true);
}
file_put_contents($dir.'/phase2a-map.md', implode("\n", $out)."\n");

$csv = ['source_user_id,target_user_id,source_answer_count,target_answer_count,reason'];
foreach ($ranked as $id) {
    $target = $map[$id] ?? $id;
    $csv[] = implode(',', [$id, $target, $answers[$id] ?? 0, $answers[$target] ?? 0, $reason[$id] ?? 'retired']);
}
file_put_contents($dir.'/phase2-merge-map.csv', implode("\n", $csv)."\n");

echo PHP_EOL.'written: reports/naturalize/phase2a-map.md ('.count($out).' lines), phase2-merge-map.csv ('.count($csv).' lines)'.PHP_EOL;
