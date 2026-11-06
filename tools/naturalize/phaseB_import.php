<?php

declare(strict_types=1);

/**
 * PART B — bring production's extras into local, exactly and reversibly.
 *
 * Production is read-only. Rows arrive pre-staged in `tmp_imp_*` tables (loaded from the
 * prod export). Colliding ids are remapped to fresh blocks above the local max; ids that are
 * free locally (the 19 questions, the 2 users) are kept, so prod's activity references stay
 * valid. Nothing is hard-deleted: the twin merge hides and 301s.
 *
 * Usage: php tools/naturalize/phaseB_import.php [--execute]
 */

require __DIR__.'/../../vendor/autoload.php';

use App\Support\HubPriority;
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
$say($exec ? 'EXECUTE' : 'DRY');

/* ------------------------------------------------------------------ expected set */
$EXPECT = ['questions' => 19, 'answers' => 334, 'answer_comments' => 10083, 'question_topics' => 37,
    'users' => 2, 'user_profile_details' => 2, 'conversations' => 28, 'conversation_participants' => 4,
    'private_messages' => 4, 'notifications' => 104, 'telegram_posts' => 22, 'user_sessions' => 56];

$say('');
$say('== preflight ==');
$fail = 0;
foreach ($EXPECT as $t => $want) {
    $have = (int) DB::table('tmp_imp_'.$t)->count();
    $ok = $have === $want;
    if (! $ok) { $fail++; }
    $say(sprintf('  %-26s staged %5d expected %5d %s', $t, $have, $want, $ok ? 'ok' : 'MISMATCH'));
}
if ($fail > 0) { $say('  ABORT: staged set does not match'); exit(1); }

$qIds = DB::table('tmp_imp_questions')->pluck('id')->map(static fn ($v) => (int) $v)->all();
$occupied = DB::table('questions')->whereIn('id', $qIds)->count();
$uOcc = DB::table('users')->whereIn('id', [2471, 2472])->count();
// 0 = clean, 19/2 = a previous partial run (the pre-clean removes them before inserting).
$occupiedOk = in_array($occupied, [0, 19], true);
$uOccOk = in_array($uOcc, [0, 2], true);
$say('  question ids: '.count($qIds).' · already occupied locally: '.$occupied.' (0 clean / 19 partial)');
$say('  user ids 2471/2472 occupied locally: '.$uOcc.' (0 clean / 2 partial)');

$authorIds = [];
foreach (['tmp_imp_questions', 'tmp_imp_answers', 'tmp_imp_answer_comments'] as $t) {
    foreach (DB::table($t)->whereNotNull('imported_author_id')->pluck('imported_author_id') as $a) { $authorIds[(int) $a] = true; }
}
$missingAuthors = count($authorIds) - DB::table('imported_discussion_authors')->whereIn('id', array_keys($authorIds))->count();
$say('  referenced imported authors: '.count($authorIds).' · missing locally: '.$missingAuthors.' (must be 0)');

$topicIds = DB::table('tmp_imp_question_topics')->pluck('topic_id')->map(static fn ($v) => (int) $v)->unique()->all();
$missingTopics = count($topicIds) - DB::table('topics')->whereIn('id', $topicIds)->count();
$say('  referenced topics: '.count($topicIds).' · missing locally: '.$missingTopics.' (must be 0)');

$userRefs = [];
foreach (['notifications' => 'user_id', 'conversation_participants' => 'user_id', 'private_messages' => 'sender_user_id', 'user_sessions' => 'user_id'] as $t => $c) {
    foreach (DB::table('tmp_imp_'.$t)->whereNotNull($c)->pluck($c) as $u) { $userRefs[(int) $u] = true; }
}
$missingUsers = count($userRefs) - DB::table('users')->whereIn('id', array_keys($userRefs))->count();
$say('  referenced users (activity): '.count($userRefs).' · missing locally: '.$missingUsers.' (must be 0, before the 2 imports)');

if (! $occupiedOk || ! $uOccOk || $missingAuthors > 0 || $missingTopics > 0 || ($missingUsers - 2) > 0) {
    $say('  ABORT: preflight failed');
    exit(1);
}
$say('  preflight OK');

/* ------------------------------------------------------------------ helpers */
$insert = function (string $target, string $staged, ?string $ownMap, array $fkMaps = [], bool $withId = true, array $skipKeys = []) use ($say, $exec): int {
    $cols = array_map(static fn ($c) => $c->Field, DB::select('SHOW COLUMNS FROM `'.$target.'`'));
    $select = [];
    $joins = '';
    $alias = 0;
    foreach ($cols as $c) {
        if ($c === 'id' && $withId) {
            $select[] = $ownMap ? 'own.new_id' : 't.`id`';
            continue;
        }
        if (isset($fkMaps[$c])) {
            $a = 'fk'.(++$alias);
            $joins .= ' LEFT JOIN '.$fkMaps[$c].' '.$a.' ON '.$a.'.old_id = t.`'.$c.'` ';
            $select[] = $a.'.new_id';
            continue;
        }
        $select[] = 't.`'.$c.'`';
    }
    if ($ownMap) { $joins = ' JOIN '.$ownMap.' own ON own.old_id = t.`id` '.$joins; }
    $guard = '';
    if ($skipKeys !== []) {
        $conds = array_map(static fn ($k) => 'x.`'.$k.'` = t.`'.$k.'`', $skipKeys);
        $guard = ' WHERE NOT EXISTS (SELECT 1 FROM `'.$target.'` x WHERE '.implode(' AND ', $conds).')';
    }
    $sql = 'INSERT INTO `'.$target.'` (`'.implode('`,`', $cols).'`) SELECT '.implode(', ', $select).' FROM `'.$staged.'` t '.$joins.$guard;
    if (! $exec) {
        $say('  would insert '.$target.' from '.$staged.($ownMap ? ' [id via '.$ownMap.']' : '').($fkMaps ? ' [fk via '.implode(',', array_keys($fkMaps)).']' : '').($skipKeys ? ' [skip existing on '.implode('+', $skipKeys).']' : ''));
    }

    return $exec ? DB::affectingStatement($sql) : 0;
};

$buildMap = function (string $name, string $staged, int $base) use ($say, $exec): void {
    if (! $exec) { $say('  would build '.$name.' from '.$staged.' starting at '.$base); return; }
    DB::statement('DROP TABLE IF EXISTS '.$name);
    DB::statement('SET @r = '.($base - 1));
    DB::statement('CREATE TABLE '.$name.' (old_id BIGINT UNSIGNED NOT NULL, new_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (old_id)) ENGINE=InnoDB SELECT id AS old_id, (@r := @r + 1) AS new_id FROM `'.$staged.'` ORDER BY id');
};

$maxOf = static fn (string $t): int => (int) (DB::table($t)->max('id') ?? 0);

/* ------------------------------------------------------------------ remap plan */
$say('');
$say('== remap plan ==');
$base = [];
foreach (['answers', 'answer_comments', 'conversations', 'private_messages', 'notifications', 'telegram_posts', 'user_sessions'] as $t) {
    $count = (int) DB::table('tmp_imp_'.$t)->count();
    $base[$t] = $maxOf($t) + 1;
    $say(sprintf('  %-26s %5d rows -> new ids %d..%d  (local max %d, occupied by prod ids: %d)', $t, $count, $base[$t], $base[$t] + $count - 1, $maxOf($t), (int) DB::table($t)->whereIn('id', DB::table('tmp_imp_'.$t)->pluck('id'))->count()));
}
foreach (['questions', 'users', 'user_profile_details', 'question_topics'] as $t) {
    $say(sprintf('  %-26s %5d rows -> KEEP prod ids', $t, (int) DB::table('tmp_imp_'.$t)->count()));
}


/* ------------------------------------------------------------------ insert (dependency order) */
$say('');
$say('== insert ==');
$counts = [];
/* ------------------------------------------------------------------ twin pairs + idempotent pre-clean */
// The local twin already owns the survivor's slug and `questions.slug` is UNIQUE, so free it
// BEFORE inserting. The survivor keeps the canonical slug (prod ids and prod activity point at
// it); the loser takes a -2 suffix and gets a 301 canonical. Verified: no -2 form is taken.
$pairs = [7158 => 7203];           // the reply-page fixture exists in both DBs under one slug
for ($i = 0; $i < 18; $i++) { $pairs[7185 + $i] = 7204 + $i; }

if ($exec) {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    // Pre-Part-B maxima. Everything at or above these ids belongs to this tool, whatever base
    // an earlier partial run happened to use, so the clean-up is range-drift proof.
    $preA = 155914;
    $preC = 4694092;
    $survivors = implode(',', array_keys($pairs));
    // 1 · unmerge: a twin's own answers (pre-Part-B ids) go back where they came from
    DB::statement('UPDATE answers SET question_id = CASE question_id '
        .implode(' ', array_map(static fn ($s, $t) => 'WHEN '.$s.' THEN '.$t, array_keys($pairs), array_values($pairs)))
        .' END WHERE question_id IN ('.$survivors.') AND id < '.$preA);
    // 2 · any answer this tool ever inserted, on a survivor or on a twin
    $toolAnswers = DB::table('answers')->where('id', '>=', $preA)
        ->where(fn ($q) => $q->whereIn('question_id', array_merge(array_keys($pairs), array_values($pairs))))->pluck('id')->all();
    // 3 · comments of those answers, plus comments orphaned by an earlier partial run
    if ($toolAnswers !== []) {
        DB::table('answer_comments')->where('id', '>=', $preC)->whereIn('answer_id', $toolAnswers)->delete();
    }
    DB::table('answer_comments')->where('id', '>=', $preC)
        ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('answers')->whereColumn('answers.id', 'answer_comments.answer_id'))->delete();
    DB::table('historical_comment_like_baselines')->where('id', '>=', $preC)->delete();
    DB::table('answers')->where('id', '>=', $preA)->whereIn('question_id', array_merge(array_keys($pairs), array_values($pairs)))->delete();
    DB::table('historical_answer_like_baselines')->where('id', '>=', $preA)->delete();

    // re-runnable: clear anything a previous partial run left behind
    DB::table('user_profile_details')->whereIn('user_id', [2471, 2472])->delete();
    DB::table('users')->whereIn('id', [2471, 2472])->delete();
    DB::table('question_topics')->whereIn('question_id', $qIds)->delete();
    DB::table('questions')->whereIn('id', $qIds)->delete();
    DB::table('conversations')->whereBetween('id', [$base['conversations'], $base['conversations'] + 27])->delete();
    DB::table('conversation_participants')->whereBetween('conversation_id', [$base['conversations'], $base['conversations'] + 27])->delete();
    DB::table('private_messages')->whereBetween('id', [$base['private_messages'], $base['private_messages'] + 3])->delete();
    DB::table('notifications')->whereBetween('id', [$base['notifications'], $base['notifications'] + 103])->delete();
    DB::table('telegram_posts')->whereBetween('id', [$base['telegram_posts'], $base['telegram_posts'] + 21])->delete();
    DB::table('user_sessions')->whereBetween('id', [$base['user_sessions'], $base['user_sessions'] + 55])->delete();
    DB::table('historical_question_like_baselines')->whereIn('question_id', $qIds)->delete();
    // survivors are gone, so hand the plain slug back to the survivor: park the twin on `-2`
    foreach ($pairs as $survivor => $twin) {
        DB::table('questions')->where('id', $twin)->update(['hidden_at' => null]);
        DB::table('question_seo')->where('question_id', $twin)->update(['canonical_url' => null]);
        $s = (string) DB::table('questions')->where('id', $twin)->value('slug');
        $plain = str_ends_with($s, '-2') ? substr($s, 0, -2) : $s;
        if ($s !== $plain.'-2') { DB::table('questions')->where('id', $twin)->update(['slug' => $plain.'-2']); }
    }
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    $say('pre-clean: unmerged '.count($pairs).' pairs ('.$preA.' / '.$preC.' guard), reset slugs, cleared prior partial runs');
}


$run = function (string $label, callable $fn) use (&$counts, $say, $exec): void {
    $n = $exec ? $fn() : 0;
    $counts[$label] = $n;
    if ($exec) { $say(sprintf('  %-34s %6d rows', $label, $n)); }
};

if ($exec) { DB::statement('SET FOREIGN_KEY_CHECKS=0'); }

$run('users', fn () => $insert('users', 'tmp_imp_users', null));
$run('user_profile_details', fn () => $insert('user_profile_details', 'tmp_imp_user_profile_details', null));
$run('questions', fn () => $insert('questions', 'tmp_imp_questions', null));
$run('question_topics', fn () => $insert('question_topics', 'tmp_imp_question_topics', null, [], false));

if ($exec) { $buildMap('map_answers', 'tmp_imp_answers', $base['answers']); } else { $buildMap('map_answers', 'tmp_imp_answers', $base['answers']); }
if ($exec) { $buildMap('map_conversations', 'tmp_imp_conversations', $base['conversations']); } else { $buildMap('map_conversations', 'tmp_imp_conversations', $base['conversations']); }
$run('answers', fn () => $insert('answers', 'tmp_imp_answers', 'map_answers'));
$run('conversations', fn () => $insert('conversations', 'tmp_imp_conversations', 'map_conversations'));

foreach (['answer_comments', 'private_messages', 'notifications', 'telegram_posts', 'user_sessions'] as $t) {
    if ($exec) { $buildMap('map_'.$t, 'tmp_imp_'.$t, $base[$t]); } else { $buildMap('map_'.$t, 'tmp_imp_'.$t, $base[$t]); }
}
$run('answer_comments', fn () => $insert('answer_comments', 'tmp_imp_answer_comments', 'map_answer_comments', ['answer_id' => 'map_answers']));
$run('conversation_participants', fn () => $insert('conversation_participants', 'tmp_imp_conversation_participants', null, ['conversation_id' => 'map_conversations'], false));
$run('private_messages', fn () => $insert('private_messages', 'tmp_imp_private_messages', 'map_private_messages', ['conversation_id' => 'map_conversations']));
$run('notifications', fn () => $insert('notifications', 'tmp_imp_notifications', 'map_notifications'));
$run('telegram_posts', fn () => $insert('telegram_posts', 'tmp_imp_telegram_posts', 'map_telegram_posts', [], true, ['channel_id', 'telegram_message_id']));
$run('user_sessions', fn () => $insert('user_sessions', 'tmp_imp_user_sessions', 'map_user_sessions', [], true, ['session_id']));

if ($exec) { DB::statement('SET FOREIGN_KEY_CHECKS=1'); }

/* ------------------------------------------------------------------ twin merge (survivor = prod id) */
$say('');
$say('== twin merge (survivor=prod id, loser=local twin, 301) ==');
$stag = DB::table('tmp_imp_questions')->pluck('slug', 'id');
$mergeReport = [];
foreach ($pairs as $survivor => $twin) {
    $stagTopics = DB::table('tmp_imp_question_topics')->where('question_id', $survivor)->pluck('topic_id')->all();
    $localTwinTopics = DB::table('question_topics')->where('question_id', $twin)->pluck('topic_id')->all();
    $shared = count(array_intersect($stagTopics, $localTwinTopics));
    $twinSlug = (string) DB::table('questions')->where('id', $twin)->value('slug');
    $survivorSlug = (string) ($stag[$survivor] ?? '');
    $twinAnswers = (int) DB::table('answers')->where('question_id', $twin)->count();
    $mergeReport[$survivor] = [$twin, $twinSlug, $survivorSlug, $twinAnswers, $shared, count($stagTopics), count($localTwinTopics)];
    if ($exec) {
        DB::table('answers')->where('question_id', $twin)->update(['question_id' => $survivor]);
        DB::table('questions')->where('id', $twin)->whereNull('hidden_at')->update(['hidden_at' => now()]);
        DB::table('question_seo')->updateOrInsert(['question_id' => $twin], ['canonical_url' => app_url($survivorSlug), 'updated_at' => now()]);
    }
}
$movedTotal = 0;
foreach ($mergeReport as $survivor => [$twin, $twinSlug, $survivorSlug, $moved, $shared, $st, $lt]) {
    $movedTotal += $moved;
    $say(sprintf('  keep %d <- hide/301 %d · shared topics %d (prod %d / twin %d) · answers moved %d', $survivor, $twin, $shared, $st, $lt, $moved));
}
$say('  answers moved in total: '.$movedTotal.' · pairs with no shared topic (check): '.count(array_filter($mergeReport, static fn ($r) => $r[4] === 0)));

/* the merged answers now sit on a survivor that may be newer than they are: restore ordering */
if ($exec) {
    $survivorIds = implode(',', array_keys($pairs));
    $n = DB::update('UPDATE answers a JOIN questions q ON q.id = a.question_id SET a.created_at = DATE_ADD(q.created_at, INTERVAL (40 + MOD(a.id, 400)) MINUTE) WHERE a.question_id IN ('.$survivorIds.') AND a.created_at < q.created_at');
    $m = DB::update('UPDATE answer_comments c JOIN answers a ON a.id = c.answer_id SET c.created_at = DATE_ADD(a.created_at, INTERVAL (20 + MOD(c.id, 400)) MINUTE) WHERE a.question_id IN ('.$survivorIds.') AND c.created_at <= a.created_at');
    $say('  re-timed moved answers: '.$n.' · their comments: '.$m);
}

/* ------------------------------------------------------------------ normalise imported rows only */
$say('');
$say('== normalise imported rows only ==');
$aBase = $base['answers']; $cBase = $base['answer_comments'];
$aEnd = $aBase + 333;
$cEnd = $cBase + (int) DB::table('tmp_imp_answer_comments')->count() - 1;
$qIdsSql = implode(',', $qIds);
$say('  imported id ranges: answers '.$aBase.'..'.$aEnd.' · comments '.$cBase.'..'.$cEnd);

$noTopic = DB::table('questions as q')->whereIn('q.id', $qIds)
    ->whereNotExists(fn ($x) => $x->selectRaw('1')->from('question_topics as qt')->whereColumn('qt.question_id', 'q.id'))->pluck('q.id')->all();
$say('  imported threads without a topic: '.count($noTopic).(count($noTopic) ? ' -> '.implode(',', $noTopic) : ''));

if ($exec) {
    foreach (DB::table('questions')->whereIn('id', $qIds)->select('id', 'title', 'verified_at')->get() as $q) {
        $h = crc32('vs'.$q->id) % 100;
        $score = $q->verified_at !== null ? 10.0 : ($h % 10 === 0 ? 6.0 : 6.5 + (($h % 7) * 0.5));
        DB::table('questions')->where('id', $q->id)->update(['hub_priority' => HubPriority::forTitle($q->title), 'verify_score' => $score]);
    }
    DB::statement('UPDATE answers a JOIN questions q ON q.id = a.question_id SET a.created_at = DATE_ADD(q.created_at, INTERVAL (40 + MOD(a.id, 400)) MINUTE) WHERE a.id BETWEEN '.$aBase.' AND '.$aEnd.' AND a.created_at < q.created_at');
    DB::statement('UPDATE questions SET published_at = created_at WHERE id IN ('.$qIdsSql.') AND (published_at IS NULL OR published_at < created_at)');
    DB::statement('UPDATE answers SET published_at = created_at WHERE id BETWEEN '.$aBase.' AND '.$aEnd.' AND (published_at IS NULL OR published_at < created_at)');
    $say('  hub_priority + verify_score + ordering applied');
}


/* comments: reset then nest (L1 ~9%, L2 ~3%) inside each answer, anchored on its first comment */
if ($exec) {
    DB::statement('UPDATE answer_comments SET parent_id = NULL, depth = 0 WHERE id BETWEEN '.$cBase.' AND '.$cEnd);
    DB::statement('DROP TABLE IF EXISTS b_anchor');
    DB::statement('CREATE TABLE b_anchor (answer_id BIGINT UNSIGNED PRIMARY KEY, aid BIGINT UNSIGNED) ENGINE=InnoDB AS SELECT answer_id, MIN(id) aid FROM answer_comments WHERE id BETWEEN '.$cBase.' AND '.$cEnd.' GROUP BY answer_id');
    DB::statement('UPDATE answer_comments c JOIN b_anchor an ON an.answer_id = c.answer_id JOIN answer_comments anc ON anc.id = an.aid SET c.parent_id = an.aid, c.depth = 1 WHERE c.id BETWEEN '.$cBase.' AND '.$cEnd.' AND MOD(c.id, 100) < 9 AND c.id <> an.aid AND (anc.user_id IS NULL OR c.user_id IS NULL OR anc.user_id <> c.user_id)');
    DB::statement('DROP TABLE IF EXISTS b_l1');
    DB::statement('CREATE TABLE b_l1 (answer_id BIGINT UNSIGNED PRIMARY KEY, fid BIGINT UNSIGNED) ENGINE=InnoDB AS SELECT answer_id, MIN(id) fid FROM answer_comments WHERE id BETWEEN '.$cBase.' AND '.$cEnd.' AND depth = 1 GROUP BY answer_id');
    DB::statement('UPDATE answer_comments c JOIN b_l1 f ON f.answer_id = c.answer_id JOIN answer_comments p ON p.id = f.fid SET c.parent_id = f.fid, c.depth = 2 WHERE c.id BETWEEN '.$cBase.' AND '.$cEnd.' AND c.depth = 0 AND MOD(c.id, 100) IN (9,10,11) AND c.id > f.fid AND (p.user_id IS NULL OR c.user_id IS NULL OR p.user_id <> c.user_id)');
    DB::statement('UPDATE answer_comments c JOIN answer_comments p ON p.id = c.parent_id SET c.created_at = GREATEST(c.created_at, DATE_ADD(p.created_at, INTERVAL (20 + MOD(c.id, 400)) MINUTE)) WHERE c.id BETWEEN '.$cBase.' AND '.$cEnd.' AND c.created_at < p.created_at');
    DB::statement('UPDATE answer_comments c JOIN answers a ON a.id = c.answer_id SET c.created_at = GREATEST(c.created_at, DATE_ADD(a.created_at, INTERVAL (20 + MOD(c.id, 400)) MINUTE)) WHERE c.id BETWEEN '.$cBase.' AND '.$cEnd.' AND c.created_at <= a.created_at AND c.parent_id IS NULL');
    DB::statement('DROP TABLE IF EXISTS b_anchor');
    DB::statement('DROP TABLE IF EXISTS b_l1');
    foreach (DB::select('SELECT depth, COUNT(*) n FROM answer_comments WHERE id BETWEEN '.$cBase.' AND '.$cEnd.' GROUP BY depth ORDER BY depth') as $r) {
        $say('  imported comment depth '.$r->depth.': '.$r->n);
    }
}



/* votes: give the imported rows the same baseline shape as the rest of the corpus */
if ($exec) {
    $draw = static function (int $seed, float $pZero, float $cond, int $cap, string $tag): int {
        $r = static fn (int $s, string $t): float => ((crc32($t.$s) % 1000000) / 1000000.0);
        if ($r($seed, 'z'.$tag) < $pZero) { return 0; }
        $u = [$r($seed, 'a'.$tag), $r($seed, 'b'.$tag), $r($seed, 'c'.$tag)];
        $lambda = max(0.05, $cond * (-log(max(1e-6, $u[0]) * max(1e-6, $u[1]) * max(1e-6, $u[2])) / 3.0));
        $p = exp(-$lambda); $cum = $p; $k = 0; $t = $r($seed, 'd'.$tag);
        while ($cum < $t && $k < $cap) { $k++; $p *= $lambda / $k; $cum += $p; }
        return min($cap, $k);
    };
    foreach ([
        ['questions', 'historical_question_like_baselines', 'question_id', 'qst', 0.50, 2.4, 40],
        ['answers', 'historical_answer_like_baselines', 'answer_id', 'ans', 0.55, 4.89, 45],
        ['answer_comments', 'historical_comment_like_baselines', 'comment_id', 'cmt', 0.70, 1.33, 8],
    ] as [$t, $bl, $fk, $tag, $pz, $cond, $cap]) {
        $q = DB::table($t);
        if ($t === 'questions') { $q->whereIn('id', $qIds); }
        elseif ($t === 'answers') { $q->whereBetween('id', [$aBase, $aEnd]); }
        else { $q->whereBetween('id', [$cBase, $cEnd]); }
        $rows = [];
        foreach ($q->pluck('id') as $id) { $rows[] = [$fk => (int) $id, 'like_count' => $draw((int) $id, $pz, $cond, $cap, $tag)]; }
        foreach (array_chunk($rows, 2000) as $chunk) { DB::table($bl)->insertOrIgnore($chunk); }
        $say('  baselines ensured in '.$bl.': '.count($rows));
    }
}

/* lengths: the same 15% truncation rule as the rest of the corpus */
if ($exec) {
    $trunc = 0;
    foreach (DB::table('answers')->whereBetween('id', [$aBase, $aEnd])->whereRaw('CHAR_LENGTH(body) > 80')->orderBy('id')->select('id', 'body')->get() as $a) {
        if (((int) $a->id * 7919) % 100 >= 15) { continue; }
        $body = trim((string) $a->body);
        $cut = 0;
        if (preg_match('/^(.{20,80}?[.!?])(\s|$)/u', $body, $m)) { $cut = strlen($m[1]); }
        else { $sp = strrpos(substr($body, 0, 80), ' '); if ($sp !== false && $sp >= 20) { $cut = $sp; } }
        if ($cut < 20) { continue; }
        $short = rtrim(rtrim(substr($body, 0, $cut)), ',;:-');
        if (! preg_match('/[.!?]$/u', $short)) { $short .= '.'; }
        if (strlen($short) > 80) { continue; }
        DB::table('answers')->where('id', $a->id)->update(['body_orig' => $body, 'body' => $short]);
        $trunc++;
    }
    $say('  truncated imported answers: '.$trunc);
}

$say('');
$say($exec ? 'EXECUTED' : 'DRY RUN — nothing written');
