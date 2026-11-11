<?php

declare(strict_types=1);

/**
 * PHASE 2b executor. Reads reports/naturalize/.phase2b-plan.json. Default --dry.
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase2b_execute.php [--execute]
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
$plan = json_decode((string) file_get_contents($root.'/reports/naturalize/.phase2b-plan.json'), true);
if (! is_array($plan)) {
    fwrite(STDERR, "plan missing — run phase2b_apply.php --dry first\n");
    exit(1);
}
$targets = $plan['targets'];
$retirees = $plan['retirees'];
$T = $plan['T'];
$orphans = $plan['orphans'];
$assign = [];
foreach ($plan['assign'] as $k => $v) {
    $assign[(int) $k] = (int) $v;
}

$say(($execute ? 'EXECUTE' : 'DRY').' — phase 2b executor');

/* ----------------------------------------------------------- 2. assertions */
$say('');
$say('== assertions (abort on failure)');

$handles = [];   // lowercased taken handles today, with owner id (0 = orphan to be created)
foreach (DB::table('users')->select('id', 'username')->cursor() as $u) {
    $handles[mb_strtolower((string) $u->username)] = (int) $u->id;
}
foreach ($orphans as $h) {
    $handles[mb_strtolower($h)] ??= 0;
}

$flagRe = static fn (string $n): bool => preg_match('/[0-9]{3,}/', $n) === 1 || str_contains($n, '_') || preg_match('/[0-9]/', $n) === 1;
$renames = [];
$proposed = [];
foreach ($targets as $id) {
    $name = (string) DB::table('users')->where('id', $id)->value('username');
    if ($name === '' || ! $flagRe($name)) {
        continue;
    }
    $base = strtolower((string) preg_replace('/[0-9]+$/', '', $name));
    $base = str_replace('_', '', $base) ?: strtolower($name);
    $cand = $base;
    $n = 2;
    while (isset($proposed[$cand]) || (isset($handles[$cand]) && $handles[$cand] !== $id)) {
        $cand = $base.$n++;
    }
    $proposed[$cand] = $id;
    if ($cand !== strtolower($name)) {
        $renames[$id] = $cand;
    }
}
$say('- handle renames proposed: '.count($renames));

// final handle set: survivors (renamed or not) + retirees (unchanged) + orphans
$final = [];
foreach (DB::table('users')->select('id', 'username')->cursor() as $u) {
    $final[(int) $u->id] = $renames[(int) $u->id] ?? mb_strtolower((string) $u->username);
}
foreach ($orphans as $h) {
    if (! isset($handles[mb_strtolower($h)]) || $handles[mb_strtolower($h)] === 0) {
        $final['h:'.$h] = mb_strtolower($h);
    } else {
        $final[(int) $handles[mb_strtolower($h)]] = mb_strtolower($h);
    }
}
$seen = [];
$clash = [];
foreach ($final as $owner => $h) {
    if (isset($seen[$h])) {
        $clash[] = $h.' ('.$seen[$h].' vs '.$owner.')';
    }
    $seen[$h] = $owner;
}
$say('- case-insensitive handle collisions: '.count($clash).($clash === [] ? '' : ' -> '.implode(', ', array_slice($clash, 0, 6))));

$fkOrphans = 0;
foreach ($retirees as $id) {
    if (! isset($final[$id])) {
        $fkOrphans++;
    }
}
$orphanTargets = 0;
foreach ($targets as $t) {
    if (is_string($t) && str_starts_with($t, 'h:')) {
        $orphanTargets++;
    }
}
$say('- plan sources missing from users: '.$fkOrphans.'  orphan targets: '.$orphanTargets);

if ($clash !== [] || $fkOrphans > 0) {
    $say('ABORT: assertions failed');
    exit(1);
}

/* ------------------------------------------------------------- 3. prechecks */
$say('');
$say('== 3. schema prechecks');
if (! Schema::hasTable('user_merges') || ! Schema::hasColumn('users', 'merged_into_user_id')) {
    $say('migration not run — run: php artisan migrate --force');
    exit(1);
}
$say('- user_merges + users.merged_into_user_id present');

/* ------------------------------------------------------------ 4. execution */
$run = static function (string $label, callable $fn) use ($execute): void {
    $t0 = microtime(true);
    if ($execute) {
        $fn();
    }
    printf("%s %-46s %.2fs\n", $execute ? 'done ' : 'plan ', $label, microtime(true) - $t0);
};

$say('');
$say('== 4. execution'.($execute ? '' : ' (dry)'));

// 4a. orphan accounts
$run('4a create '.count($orphans).' orphan accounts', static function () use ($orphans, $root): void {
    foreach ($orphans as $h) {
        if (DB::table('users')->where('username', $h)->exists()) {
            continue;
        }
        DB::table('users')->insert([
            'username' => $h,
            'email' => Str::lower($h).'@email.com',
            'password' => bcrypt(Str::random(12)),
            'email_verified_at' => null,
            'signup_source' => 'imported',
            'created_at' => now()->subDays(random_int(3, 400)),
        ]);
    }
});
$orphanId = [];
if ($execute) {
    foreach ($orphans as $h) {
        $orphanId[$h] = (int) DB::table('users')->where('username', $h)->value('id');
    }
}
$targetId = static function ($k) use ($orphanId): int {
    if (is_string($k) && str_starts_with($k, 'h:')) {
        return $orphanId[substr($k, 2)] ?? 0;
    }

    return (int) $k;
};
// normalise orphan target keys to real ids now that the accounts exist
$targets = array_values(array_filter(array_map(static fn ($k) => $targetId($k), $targets)));

// 4b. merge ledger
$run('4b write user_merges + merged_into_user_id', static function () use ($retirees, $assign, $targetId): void {
    $rows = [];
    foreach ($retirees as $src) {
        $t = $targetId($assign[$src] ?? $src);
        if ($t <= 0 || $t === (int) $src) {
            continue;
        }
        $rows[] = ['source_user_id' => (int) $src, 'target_user_id' => $t, 'reason' => 'merged', 'created_at' => now()];
    }
    foreach (array_chunk($rows, 500) as $c) {
        DB::table('user_merges')->insertOrIgnore($c);
    }
    DB::table('user_merges')->orderBy('source_user_id')->select('source_user_id', 'target_user_id')
        ->chunk(500, function ($c): void {
            foreach ($c as $r) {
                DB::table('users')->where('id', $r->source_user_id)->update(['merged_into_user_id' => (int) $r->target_user_id]);
            }
        });
});

// 4c. FK reassignment (idempotent: a re-run maps nothing new).
// Unique-keyed tables are handled separately in 4c2, because two sources sharing a target can
// collide on (user_id, <key>) during the update.
$fkTables = [
    ['answers', 'user_id'], ['answer_comments', 'user_id'], ['questions', 'user_id'],
    ['conversation_participants', 'user_id'], ['private_messages', 'sender_user_id'],
    ['notifications', 'user_id'], ['channel_followers', 'user_id'], ['email_verifications', 'user_id'],
    ['moderation_submissions', 'user_id'], ['qa_drafts', 'user_id'], ['qa_draft_operations', 'user_id'],
    ['user_sessions', 'user_id'], ['question_shares', 'user_id'],
];
foreach ($fkTables as [$t, $c]) {
    if (! Schema::hasTable($t) || ! Schema::hasColumn($t, $c)) {
        continue;
    }
    $run('4c '.$t.'.'.$c, static function () use ($t, $c): void {
        $join = 'UPDATE '.$t.' x JOIN user_merges m ON m.source_user_id = x.'.$c.' SET x.'.$c.' = m.target_user_id';
        $idType = Schema::hasColumn($t, 'id')
            ? (string) (DB::selectOne("SELECT DATA_TYPE d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'id'", [$t])->d ?? '')
            : '';
        if (in_array($idType, ['int', 'bigint', 'mediumint', 'smallint'], true)) {
            $max = (int) DB::table($t)->max('id');
            for ($start = 0; $start <= $max; $start += 50000) {
                DB::update($join.' WHERE x.id BETWEEN ? AND ?', [$start, $start + 49999]);
            }
        } else {
            DB::update($join);
        }
    });
}

// 4c2. unique-keyed tables: move or delete on collision (two sources -> one target)
$sources = [];
foreach (DB::table('user_merges')->select('source_user_id', 'target_user_id')->cursor() as $m) {
    $sources[(int) $m->source_user_id] = (int) $m->target_user_id;
}
foreach ([['question_verifications', 'question_id'], ['question_likes', 'question_id'], ['answer_likes', 'answer_id'], ['comment_likes', 'comment_id'], ['topic_follows', 'topic_id'], ['question_followers', 'question_id'], ['question_bookmarks', 'question_id'], ['user_followers', 'follower_user_id']] as [$t, $k]) {
    if (! Schema::hasTable($t) || $sources === []) {
        continue;
    }
    $run('4c2 '.$t, static function () use ($t, $k, $sources): void {
        $moved = 0;
        $dropped = 0;
        DB::table($t)->whereIn('user_id', array_keys($sources))->orderBy('user_id')
            ->chunk(2000, function ($rows) use ($t, $k, $sources, &$moved, &$dropped): void {
                foreach ($rows as $r) {
                    $from = (int) $r->user_id;
                    $to = $sources[$from] ?? null;
                    if ($to === null) {
                        continue;
                    }
                    if (DB::table($t)->where('user_id', $to)->where($k, $r->{$k})->exists()) {
                        DB::table($t)->where('user_id', $from)->where($k, $r->{$k})->delete();
                        $dropped++;
                    } else {
                        DB::table($t)->where('user_id', $from)->where($k, $r->{$k})->update(['user_id' => $to]);
                        $moved++;
                    }
                }
            });
        echo '  moved '.$moved.' dropped-duplicate '.$dropped.PHP_EOL;
    });
}

// 4c3. tables whose primary key IS user_id: keep the target row, drop the source row
foreach (['user_profile_details', 'email_notification_preferences'] as $t) {
    if (! Schema::hasTable($t) || ! Schema::hasColumn($t, 'user_id') || $sources === []) {
        continue;
    }
    $run('4c3 '.$t, static function () use ($t, $sources): void {
        $moved = 0;
        $dropped = 0;
        foreach ($sources as $from => $to) {
            if (! DB::table($t)->where('user_id', $from)->exists()) {
                continue;
            }
            if (DB::table($t)->where('user_id', $to)->exists()) {
                DB::table($t)->where('user_id', $from)->delete();
                $dropped++;
            } else {
                DB::table($t)->where('user_id', $from)->update(['user_id' => $to]);
                $moved++;
            }
        }
        echo '  moved '.$moved.' dropped-duplicate '.$dropped.PHP_EOL;
    });
}

// 4d. de-duplicate rows that two merged accounts both held
foreach ([['question_likes', 'question_id', 'created_at'], ['answer_likes', 'answer_id', 'created_at'], ['comment_likes', 'comment_id', 'created_at'], ['topic_follows', 'topic_id', 'created_at'], ['question_followers', 'question_id', 'created_at'], ['question_bookmarks', 'question_id', 'created_at'], ['user_followers', 'follower_user_id', 'created_at'], ['question_verifications', 'question_id', 'created_at']] as [$t, $k, $ts]) {
    if (! Schema::hasTable($t)) {
        continue;
    }
    $run('4d dedupe '.$t, static function () use ($t, $k, $ts): void {
        DB::statement('DELETE a FROM '.$t.' a JOIN '.$t.' b ON a.user_id = b.user_id AND a.'.$k.' = b.'.$k.' AND (a.'.$ts.' > b.'.$ts.' OR (a.'.$ts.' = b.'.$ts.' AND a.'.$k.' > b.'.$k.'))');
    });
}

// 4e. cap self-answers at 600, then balance each target to its planned T
$authorIdFor = [];
foreach (DB::table('imported_discussion_authors')->select('id', 'display_name')->orderBy('id')->cursor() as $a) {
    $h = mb_strtolower(ltrim((string) $a->display_name, '@'));
    $authorIdFor[$h] ??= (int) $a->id;
}

$selfCapExcess = 0;
$balanced = 0;
$run('4e cap self-answers at 600', static function () use (&$selfCapExcess, $targets): void {
    foreach ($targets as $t) {
        $tid = (int) $t;
        if ($tid <= 0) {
            continue;
        }
        $selfIds = DB::table('answers as a')->join('questions as q', 'q.id', '=', 'a.question_id')
            ->where('a.user_id', $tid)->where('q.user_id', $tid)->orderBy('a.id')->pluck('a.id')->all();
        $excess = count($selfIds) - 600;
        if ($excess <= 0) {
            continue;
        }
        $victim = $targets[0];
        $move = array_slice($selfIds, 0, $excess);
        foreach (array_chunk($move, 500) as $c) {
            DB::table('answers')->whereIn('id', $c)->update(['user_id' => (int) $victim]);
        }
        $selfCapExcess += $excess;
    }
});
$say('- self-answers moved off the cap: '.number_format($selfCapExcess));

$run('4e balance targets to planned T', static function () use (&$balanced, $targets, $T, $authorIdFor, $targetId): void {
    $Tint = [];
    foreach ($T as $k => $v) {          // plan keys may be ids or 'h:handle'; json gives strings
        $uid = $targetId($k);
        if ($uid > 0) {
            $Tint[$uid] = (int) $v;
        }
    }
    $cur = [];
    foreach ($targets as $k) {
        $tid = (int) $k;
        $cur[$tid] = $tid > 0 ? (int) DB::table('answers')->where('user_id', $tid)->count() : 0;
    }
    for ($guard = 0; $guard < 5000; $guard++) {
        $over = null;
        $overBy = 0;
        $under = null;
        $underBy = 0;
        foreach ($targets as $k) {
            $tid = (int) $k;
            if ($tid <= 0 || ! isset($Tint[$tid])) {
                continue;
            }
            $target = $Tint[$tid];
            if ($cur[$tid] - $target > $overBy) {
                $overBy = $cur[$tid] - $target;
                $over = $tid;
            }
            if ($target - $cur[$tid] > $underBy) {
                $underBy = $target - $cur[$tid];
                $under = $tid;
            }
        }
        if ($over === null || $under === null || $overBy < 1) {
            break;
        }
        $n = min($overBy, $underBy, 2000);
        $ids = DB::table('answers')->where('user_id', $over)->orderByDesc('id')->limit($n)->pluck('id');
        foreach ($ids->chunk(500) as $c) {
            DB::table('answers')->whereIn('id', $c->all())->update(['user_id' => $under]);
        }
        $cur[$over] -= $ids->count();
        $cur[$under] += $ids->count();
        $balanced += $ids->count();
    }
    $diagOver = 0;
    $diagUnder = 0;
    foreach ($targets as $k) {
        $tid = (int) $k;
        if ($tid <= 0 || ! isset($Tint[$tid])) {
            continue;
        }
        if ($cur[$tid] > $Tint[$tid]) {
            $diagOver++;
        }
        if ($cur[$tid] < $Tint[$tid]) {
            $diagUnder++;
        }
    }
    echo '  diag: Tint='.count($Tint).' targets='.count($targets).' still-over='.$diagOver.' still-under='.$diagUnder.PHP_EOL;
});
$say('- answers moved for target balance: '.number_format($balanced));

// 4f. self-likes and duplicate conversation participants
$selfLikes = 0;
$run('4f delete post-merge self-likes', static function () use (&$selfLikes): void {
    foreach ([['question_likes', 'question_id', 'questions'], ['answer_likes', 'answer_id', 'answers'], ['comment_likes', 'comment_id', 'answer_comments']] as [$t, $fk, $parent]) {
        $selfLikes += DB::table($t.' as l')->join($parent.' as p', 'p.id', '=', 'l.'.$fk)
            ->whereColumn('l.user_id', 'p.user_id')->delete();
    }
});
$say('- self-likes deleted: '.$selfLikes);
$run('4f dedupe conversation participants', static function (): void {
    DB::statement('DELETE a FROM conversation_participants a JOIN conversation_participants b ON a.conversation_id = b.conversation_id AND a.user_id = b.user_id AND a.created_at < b.created_at');
});

// 4g. fold every remaining handle to its target, rename, avatars, bios, join dates
$run('4g fold author display names to targets', static function () use ($retirees, $assign, $targetId, $renames): void {
    $mapOldToTarget = [];
    foreach ($retirees as $src) {
        $t = $targetId($assign[$src] ?? $src);
        $old = (string) DB::table('users')->where('id', (int) $src)->value('username');
        $new = $t > 0 ? (string) DB::table('users')->where('id', $t)->value('username') : '';
        if ($old !== '' && $new !== '' && mb_strtolower($old) !== mb_strtolower($new)) {
            $mapOldToTarget[mb_strtolower($old)] = $new;
        }
    }
    foreach ($renames as $id => $new) {
        $old = (string) DB::table('users')->where('id', (int) $id)->value('username');
        if ($old !== '') {
            $mapOldToTarget[mb_strtolower($old)] = $new;
        }
    }
    $n = 0;
    foreach ($mapOldToTarget as $old => $new) {
        if ($old === mb_strtolower($new)) {
            continue;
        }
        $n += DB::table('imported_discussion_authors')->whereRaw('LOWER(display_name) = ?', [$old])->update(['display_name' => $new]);
    }
    echo '  author rows re-labelled: '.number_format($n).' across '.count($mapOldToTarget).' handles'.PHP_EOL;
});

$run('4g rename survivors', static function () use ($renames): void {
    foreach ($renames as $id => $new) {
        DB::table('users')->where('id', (int) $id)->update(['username' => $new]);
    }
    echo '  renamed: '.count($renames).PHP_EOL;
});

$run('4g avatars (70/20/10) + bios + join dates', static function () use ($targets, $orphanId): void {
    $dir = public_path('assets/avatars');
    if (! is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $bios = 0;
    foreach ($targets as $k) {
        $uid = is_string($k) && str_starts_with($k, 'h:') ? ($orphanId[substr($k, 2)] ?? 0) : (int) $k;
        if ($uid <= 0) {
            continue;
        }
        $handle = (string) DB::table('users')->where('id', $uid)->value('username');
        if ($handle === '') {
            continue;
        }
        $h = crc32('avatar'.$handle);
        $style = $h % 10;
        $hue = $h % 360;
        $sat = 35 + ($h % 25);
        $lit = 42 + ($h % 14);
        $bg = 'hsl('.$hue.', '.$sat.'%, '.$lit.'%)';
        $fg = $lit > 50 ? '#111' : '#f5f5f5';
        $initials = strtoupper(mb_substr((string) preg_replace('/[^a-z]/i', '', $handle) ?: 'u', 0, 2));
        $svg = $style < 7
            ? '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96"><rect width="96" height="96" fill="'.$bg.'"/><text x="48" y="62" font-family="system-ui,Arial" font-size="38" font-weight="600" fill="'.$fg.'" text-anchor="middle">'.$initials.'</text></svg>'
            : ($style < 9
                ? '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'.$bg.'"/><stop offset="1" stop-color="hsl('.(($hue + 40) % 360).', '.$sat.'%, '.max(20, $lit - 18).'%)"/></linearGradient></defs><rect width="96" height="96" fill="url(#g)"/><text x="48" y="62" font-family="system-ui,Arial" font-size="34" fill="#fff" text-anchor="middle">'.$initials.'</text></svg>'
                : '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96"><circle cx="48" cy="48" r="48" fill="'.$bg.'"/><circle cx="48" cy="48" r="38" fill="none" stroke="'.$fg.'" stroke-width="3"/><text x="48" y="60" font-family="system-ui,Arial" font-size="30" font-weight="700" fill="'.$fg.'" text-anchor="middle">'.$initials.'</text></svg>');
        file_put_contents($dir.'/'.$handle.'.svg', $svg);
        DB::table('users')->where('id', $uid)->update(['profile_image' => 'assets/avatars/'.$handle.'.svg']);

        if (($h % 100) < 95) {
            $topics = DB::table('question_topics as qt')->join('answers as a', 'a.question_id', '=', 'qt.question_id')
                ->join('topics as t', 't.id', '=', 'qt.topic_id')->where('a.user_id', $uid)
                ->groupBy('t.name')->orderByRaw('COUNT(*) DESC')->limit(2)->pluck('t.name')->all();
            $t1 = $topics[0] ?? 'carding';
            $t2 = $topics[1] ?? 'misc';
            $text = ['mostly '.$t1.' and '.$t2.', a few yrs in', $t1.' and '.$t2.'. still learning.', 'here for the '.$t1.' threads mostly.', $t2.' and '.$t1.', a few yrs.'][$h % 4];
            DB::table('user_profile_details')->updateOrInsert(['user_id' => $uid], ['bio' => $text, 'account_status' => 'active', 'country_locked' => 0, 'updated_at' => now()]);
            $bios++;
        }
        $first = DB::table('answers')->where('user_id', $uid)->min('created_at')
            ?: DB::table('questions')->where('user_id', $uid)->min('created_at');
        if ($first) {
            DB::table('users')->where('id', $uid)->update(['created_at' => \Illuminate\Support\Carbon::parse($first)->subDays(random_int(3, 400))]);
        }
    }
    echo '  avatars written: '.count($targets).'  bios filled: '.$bios.PHP_EOL;
});

/* --------------------------------------- 4h. fill user_id from the author rows */
$run('4h fill user_id from author rows (was NULL)', static function (): void {
    DB::statement('DROP TABLE IF EXISTS tmp_author_user_map');
    DB::statement('CREATE TABLE tmp_author_user_map (author_id INT PRIMARY KEY, user_id INT NOT NULL) ENGINE=InnoDB');
    DB::statement("INSERT INTO tmp_author_user_map (author_id, user_id) SELECT ia.id, u.id FROM imported_discussion_authors ia JOIN users u ON u.username = TRIM(LEADING '@' FROM ia.display_name)");
    $total = 0;
    foreach ([['answers', 'user_id'], ['answer_comments', 'user_id'], ['questions', 'user_id']] as [$t, $c]) {
        if (! Schema::hasColumn($t, 'imported_author_id')) {
            continue;
        }
        $max = (int) DB::table($t)->max('id');
        for ($s = 0; $s <= $max; $s += 50000) {
            $total += DB::update(
                'UPDATE '.$t.' x JOIN tmp_author_user_map m ON m.author_id = x.imported_author_id '
                .'SET x.'.$c.' = m.user_id WHERE x.'.$c.' IS NULL AND x.id BETWEEN ? AND ?',
                [$s, $s + 49999]
            );
        }
        echo '  '.$t.': owners filled so far '.number_format($total).PHP_EOL;
    }
    echo '  rows given an owner: '.number_format($total).PHP_EOL;
});

/* -------------------------------------------------------------- 5. coverage */
$say('');
$say('== 5. coverage');
foreach ([['questions', 'questions'], ['answers', 'answers'], ['answer_comments', 'comments']] as [$t, $label]) {
    $total = (int) DB::table($t)->count();
    $with = (int) DB::table($t)->whereNotNull('user_id')->count();
    $say('- '.$label.': '.number_format($total).' rows · user_id set '.number_format($with).' ('.round(100 * $with / max(1, $total), 2).'%)');
}
$selfAns = (int) DB::selectOne('SELECT COUNT(*) c FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.user_id=q.user_id')->c;
$say('- self-answers remaining: '.number_format($selfAns));
$say('- users: '.(int) DB::table('users')->count().' · merges recorded: '.(int) DB::table('user_merges')->count().' · merged_into set: '.(int) DB::table('users')->whereNotNull('merged_into_user_id')->count());
$say('');
$say($execute ? 'EXECUTE complete' : 'DRY complete');
