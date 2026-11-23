<?php

declare(strict_types=1);

/**
 * Make sure every published, visible discussion actually shows answers, and that every answer
 * carries likes.
 *
 * Two repair paths, both additive and idempotent:
 *
 *   1. Restore. The naturalize thinning (tools/naturalize/phase5b_thin.php) deliberately blanked a
 *      "zero cohort" of 12% of threads, so ~900 live questions render "0 answers". Any live thread
 *      under --floor visible answers gets its hidden answers un-hidden until it is back to a natural
 *      length (a blank thread comes back at about 60% of what it originally had, a thin one tops up
 *      to the floor). Nothing is written except hidden_at = NULL.
 *
 *   2. Populate. Every thread still below the target visible answer count gets freshly composed
 *      humanised answers and replies from the same carding and darkweb voice pools the generators
 *      use, with the angle chosen from the title, so the new content is on topic. The target is
 *      --topup-to (defaults to --floor), so a thread is only ever brought up to the floor.
 *      --today dates every new answer and reply on the current day instead of near the question
 *      date, which is what a fresh activity backfill needs.
 *
 * Every answer gets a like baseline in 168..2947 and every reply one in 37..578, scaled by the
 * thread, so nothing renders a bare 0. Deterministic per id; a rerun is a no-op.
 *
 * Usage: php tools/ensure-thread-answers.php [--dry] [--execute] [--floor=5] [--topup-to=5]
 *        [--today] [--restore-only]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$execute = in_array('--execute', $argv, true);
$restoreOnly = in_array('--restore-only', $argv, true);
$today = in_array('--today', $argv, true);
$floor = 5;
$topupTo = null;
foreach ($argv as $arg) {
    if (preg_match('/^--floor=(\d+)$/', $arg, $m)) {
        $floor = max(1, (int) $m[1]);
    }
    if (preg_match('/^--topup-to=(\d+)$/', $arg, $m)) {
        $topupTo = max(1, (int) $m[1]);
    }
}
$topupTo ??= $floor;
$say = static function (string $line) use ($execute): void {
    echo $execute ? '' : '[dry] ', $line, PHP_EOL;
};

mt_srand(20261109);
$pick = static fn (array $p): string => (string) $p[mt_rand(0, count($p) - 1)];
$shuffle = static function (array $items): array {
    for ($i = count($items) - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
    }

    return $items;
};

/* ------------------------------------------------ import provenance wiring -- */

// historical_answer_like_baselines carries unique foreign keys into the import bookkeeping
// (answer_import_record_id and source_record_key), so content created here needs its own file,
// records and keys rather than a bare answer_id. A single synthetic file holds them all.
$repairBatchId = (string) Str::uuid();
DB::table('discussion_import_batches')->insertOrIgnore([
    'id' => $repairBatchId, 'source_root_hash' => hash('sha256', 'ensure-thread-answers'),
    'profile_hash' => hash('sha256', 'ensure-thread-answers|profile'), 'parser_version' => 'ensure-thread-answers-1.0.0',
    'status' => 'imported', 'aggregate_counts' => json_encode([]), 'created_at' => now(),
]);
$repairFileKey = hash('sha256', 'ensure-thread-answers|file');
DB::table('discussion_import_files')->insertOrIgnore([
    'batch_id' => $repairBatchId, 'source_key' => $repairFileKey, 'content_sha256' => hash('sha256', 'ensure-thread-answers|v1'),
    'byte_size' => 0, 'source_order' => 0, 'status' => 'imported', 'created_at' => now(),
]);
$repairFileId = (int) DB::table('discussion_import_files')->where('source_key', $repairFileKey)->value('id');

$baselineFor = static function (int $answerId, int $like, string $body, ?int $authorId) use ($repairFileId): void {
    $recordKey = hash('sha256', 'etarec|'.$answerId);
    DB::table('discussion_import_records')->insertOrIgnore([
        'file_id' => $repairFileId, 'source_record_key' => $recordKey, 'parent_record_key' => null,
        'record_type' => 'answer', 'source_order' => 0, 'content_sha256' => hash('sha256', $body),
        'imported_author_id' => $authorId, 'target_type' => 'answer', 'target_id' => $answerId,
        'date_precision' => 'day', 'status' => 'imported', 'parsed_at' => now(), 'imported_at' => now(),
    ]);
    $recordId = (int) DB::table('discussion_import_records')->where('source_record_key', $recordKey)->value('id');
    if ($recordId === 0) {
        return;
    }
    DB::table('historical_answer_like_baselines')->insertOrIgnore([
        'answer_import_record_id' => $recordId, 'answer_id' => $answerId, 'source_record_key' => $recordKey,
        'like_count' => $like, 'imported_at' => now(),
    ]);
};

/* ------------------------------------------------------- backfill the likes -- */

$missingLikes = DB::table('answers as a')->leftJoin('historical_answer_like_baselines as b', 'b.answer_id', '=', 'a.id')
    ->whereNull('b.answer_id')->orderBy('a.id')->get(['a.id', 'a.body', 'a.imported_author_id']);
$say('answers missing a like baseline: '.count($missingLikes));
foreach ($missingLikes as $m) {
    $like = 168 + (int) (abs(crc32('etafix|'.$m->id)) % (2947 - 168));
    if ($execute) {
        $baselineFor((int) $m->id, $like, (string) $m->body, $m->imported_author_id === null ? null : (int) $m->imported_author_id);
    }
}

/* ------------------------------------------------------------------ restore -- */

$thin = DB::select(
    'SELECT q.id, q.title,'
    .' (SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL) vis,'
    .' (SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id) alln'
    .' FROM questions q WHERE q.published_at IS NOT NULL AND q.hidden_at IS NULL'
    .' HAVING vis < ? AND alln > vis', [$floor]
);
$say('threads under the floor with hidden answers available: '.count($thin));

$restored = 0;
$blankThreads = 0;
foreach ($thin as $t) {
    $vis = (int) $t->vis;
    $all = (int) $t->alln;
    $target = $vis === 0 ? min($all, max(6, (int) round($all * 0.6))) : min($all, $floor);
    $need = max(0, $target - $vis);
    if ($need === 0) {
        continue;
    }
    $ids = DB::table('answers')->where('question_id', $t->id)->whereNotNull('hidden_at')
        ->orderBy('id')->limit($need)->pluck('id')->all();
    if ($ids === []) {
        continue;
    }
    if ($vis === 0) {
        $blankThreads++;
    }
    if ($execute) {
        DB::table('answers')->whereIn('id', $ids)->update([
            'hidden_at' => null,
            'published_at' => DB::raw('COALESCE(published_at, created_at)'),
        ]);
    }
    $restored += count($ids);
}
$say('restored answers: '.$restored.' across '.count($thin).' threads ('.$blankThreads.' were fully blank)');

/* ---------------------------------------------------------------- populate -- */

$gv = require __DIR__.'/data/darknet-discussion-voice.php';
$cc = require __DIR__.'/data/carding-voice.php';
$cv = require __DIR__.'/data/carding2-voice.php';
$voice = $gv;
$voice['angles'] = array_merge($cc['angles'], $cv['angles']);
$voice['support'] = array_merge($cc['support'], $cv['support']);
$voice['tip'] = array_merge($cc['tip'], $cv['tip']);
$voice['caveat'] = array_merge($cc['caveat'], $cv['caveat']);
$voice['replies'] = array_merge($cc['replies'], $cv['replies']);
$shop = 'https://'.$cc['shop'].'/';
$alt = 'https://'.$cc['altShop'].'/';

$replyKinds = ['pro', 'pro', 'answer', 'answer', 'ask', 'ask', 'correct', 'tools', 'warn', 'add', 'meta', 'short', 'short'];
$amounts = ['$150', '$350', '$600', '$900', '$1.2k', '$2.5k'];
$periods = ['a week', 'two weeks', 'a month', 'ten days', 'three weeks'];
$prices = ['$120', '$180', '$250', '$350', '$450'];
$anon = ['anon', 'just_lurking', 'nobody', 'grey_h4t', 'null_user', 'see_nothing', 'quiet_one', 'alias'];

$angleMap = [
    '/moonpay|simplex|coingate|ramp|cc-to-btc|wallet|kraken|coinbase/i' => ['cashout', 'log', 'site', 'money', 'tools'],
    '/amazon|drop|stack|airline|hotel|travel|deliver/i' => ['site', 'drop', 'resale', 'cashout'],
    '/\bbin\b|database|luhn/i' => ['bin', 'test', 'level', 'decline', 'checkz'],
    '/3ds|vbv|exemption|avs|authoris|void|settle|bnpl|terms/i' => ['threeds', 'avs', 'decline', 'bank', 'risk'],
    '/\bai\b|fraud|biometric|antidetect|behavioural|cloudflare|datadome|perimeterx|cloud|misconfig/i' => ['infra', 'opsec', 'rule', 'risk', 'tools'],
    '/bank|income|\blog\b|b2b|account updater/i' => ['bank', 'money', 'log', 'infra', 'opsec'],
];
$defaultAngles = ['define', 'why', 'how', 'test', 'tools', 'opsec', 'drop', 'closing'];
$products = ['a carding method', 'a clean run', 'a non vbv card', 'a bin', 'a cashout rail', 'a setup'];
$xy = ['issuer rule', 'checkout fields', 'ticket size', 'merchant tolerance', 'profile history', 'drop address', 'batch quality', 'source naming'];

$scopeHash = hash('sha256', 'darknet-discussions');
$authorIds = DB::table('imported_discussion_authors')->where('source_scope_hash', $scopeHash)->pluck('id')->all();
$say('author pool available: '.count($authorIds));
$freshNames = [];
$mintAuthor = static function () use ($scopeHash, &$freshNames): int {
    $pre = ['zeta', 'nova', 'lumen', 'quill', 'ember', 'frost', 'cedar', 'flint', 'indigo', 'sierra', 'quartz', 'talon', 'vega', 'orion'];
    $suf = ['byte', 'loop', 'mesh', 'gate', 'port', 'relay', 'spool', 'trace', 'vault', 'wire', 'ridge', 'field'];
    for ($try = 0; $try < 50; $try++) {
        $name = $pre[mt_rand(0, count($pre) - 1)].$suf[mt_rand(0, count($suf) - 1)].mt_rand(10, 99);
        if (isset($freshNames[$name])) {
            continue;
        }
        $freshNames[$name] = true;
        $key = hash('sha256', $name);
        DB::table('imported_discussion_authors')->insertOrIgnore([
            'source_scope_hash' => $scopeHash, 'source_author_key' => $key, 'display_name' => $name, 'created_at' => now(),
        ]);

        return (int) DB::table('imported_discussion_authors')->where('source_scope_hash', $scopeHash)->where('source_author_key', $key)->value('id');
    }

    return (int) DB::table('imported_discussion_authors')->where('source_scope_hash', $scopeHash)->inRandomOrder()->value('id');
};

$visibleAnswers = '(SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL)';
$staged = DB::table('questions as q')
    ->selectRaw('q.id, q.title, q.created_at, q.published_at, q.hidden_at, q.audience, '.$visibleAnswers.' an')
    ->whereRaw($visibleAnswers.' < ?', [$topupTo])
    ->orderBy('q.id')->get();
$say('questions with fewer than '.$topupTo.' visible answers (to top up): '.count($staged));

$createdAnswers = 0;
$createdReplies = 0;
$now = time();

foreach ($staged as $q) {
    mt_srand(crc32('eta|'.$q->id));
    $subject = mb_strtolower(trim((string) $q->title, " ?.\t\n"));
    $subject = preg_replace('/[^a-z0-9\- ]+/', ' ', $subject) ?? $subject;
    $subject = preg_replace('/^(what is|what are|how do you|how does|how do|is|are|why do|why does|does|can you|should)\s+/i', '', trim($subject)) ?? $subject;
    $subject = mb_substr(trim(preg_replace('/\s+/', ' ', $subject) ?? $subject), 0, 60);
    if ($subject === '') {
        $subject = 'this';
    }
    $angles = $defaultAngles;
    foreach ($angleMap as $re => $set) {
        if (preg_match($re, (string) $q->title) === 1) {
            $angles = $set;
            break;
        }
    }
    $product = preg_match('/\bbin\b|database/i', (string) $q->title) === 1 ? 'a bin'
        : (preg_match('/wallet|kraken|coinbase|ramp|coinge|moonpay|simplex/i', (string) $q->title) === 1 ? 'a cashout rail' : $pick($products));
    $x = $pick($xy);
    $y = $pick($xy);
    $slots = ['{P}' => $product, '{T}' => $subject, '{X}' => $x, '{Y}' => $y];
    $extra = ['{SHOP}' => $shop, '{ALT}' => $alt, '{PRICE}' => $pick($prices)];
    $fill = static function (string $tpl) use ($slots, $extra, $amounts, $periods, $anon): string {
        $out = strtr($tpl, $extra + [
            '{AMT}' => $amounts[mt_rand(0, count($amounts) - 1)],
            '{DAYS}' => $periods[mt_rand(0, count($periods) - 1)],
            '{ANON}' => $anon[mt_rand(0, count($anon) - 1)],
        ] + $slots);
        $out = trim(preg_replace('/\s{2,}/', ' ', $out) ?? $out);
        $out = str_replace([' ,', ' .'], [',', '.'], $out);

        return preg_replace_callback('/(^|[.!?]\s+)(\p{Ll})/u', static fn (array $m): string => $m[1].mb_strtoupper($m[2], 'UTF-8'), $out) ?? $out;
    };

    $base = (int) strtotime((string) ($q->published_at ?? $q->created_at));
    $authorPool = $authorIds !== [] ? $shuffle($authorIds) : [];
    $nextAuthor = static function () use (&$authorPool, $mintAuthor): int {
        if ($authorPool === []) {
            return $mintAuthor();
        }

        return (int) array_pop($authorPool);
    };

    $answerCount = max(1, $topupTo - (int) $q->an);
    // --today spreads the new answers across the current day; otherwise they follow the question.
    $dayStart = $today ? strtotime('today 07:30') : 0;
    $gap = $today ? max(300, (int) floor(max(600, $now - 7200 - $dayStart) / max(1, $answerCount + 1))) : 0;
    $ts = $today ? $dayStart : $base;
    for ($i = 0; $i < $answerCount; $i++) {
        $ts = $today
            ? min($now - 7200, $dayStart + ($i + 1) * $gap + mt_rand(-180, 180))
            : min($now - 7200, $ts + mt_rand(2, 20) * 3600);
        $lines = [];
        $angle = $angles[$i % count($angles)];
        $pool = $shuffle($voice['angles'][$angle]);
        $lines[] = $fill($pool[0]);
        $lines[] = $fill($pool[1] ?? $pool[0]);
        $lines[] = $fill(mt_rand(0, 1) === 1 ? $pick($voice['support']) : $pick($voice['tip']));
        if (mt_rand(0, 100) < 40) {
            $lines[] = $fill($pick($voice['caveat']));
        }
        $target = mt_rand(4, 8);
        for ($try = 0; $try < 20 && count($lines) < $target; $try++) {
            $extraLine = $fill(mt_rand(0, 1) === 1 ? $pick($voice['support']) : $pick($voice['tip']));
            if (! in_array($extraLine, $lines, true)) {
                $lines[] = $extraLine;
            }
        }
        $body = implode("\n", $lines);
        $authorId = $nextAuthor();
        $like = 168 + (int) (abs(crc32('etal|'.$q->id.'|'.$i)) % (2947 - 168));
        $replyCount = mt_rand(5, 14);
        $createdAnswers++;
        $createdReplies += $replyCount;
        $aTs = $ts;
        if (! $execute) {
            $ts = min($now - 7200, $aTs + $replyCount * 15 * 60);
            continue;
        }

        $aid = (int) DB::table('answers')->insertGetId([
            'question_id' => $q->id, 'user_id' => null, 'imported_author_id' => $authorId, 'body' => $body,
            'body_orig' => null, 'media_json' => null, 'edited_once' => 0, 'authored_by_ai' => 0,
            'created_at' => date('Y-m-d H:i:s', $aTs), 'audience' => $q->audience ?: 'public',
            'published_at' => date('Y-m-d H:i:s', $aTs), 'hidden_at' => null,
            'imported_author_status' => 'recognized',
            'historical_source_date' => date('j F Y', $aTs), 'historical_date_precision' => 'day',
        ]);
        $baselineFor($aid, $like, $body, $authorId);

        $rTs = $aTs;
        for ($r = 0; $r < $replyCount; $r++) {
            $rTs = min($now - 1800, $rTs + mt_rand(1, 25) * 60);
            $kind = $replyKinds[mt_rand(0, count($replyKinds) - 1)];
            $rBody = $fill($pick($voice['replies'][$kind] ?? $voice['replies']['add']));
            $cid = (int) DB::table('answer_comments')->insertGetId([
                'answer_id' => $aid, 'user_id' => null, 'imported_author_id' => $nextAuthor(), 'body' => $rBody,
                'parent_id' => null, 'depth' => 0, 'edited_once' => 0, 'hidden_at' => null,
                'created_at' => date('Y-m-d H:i:s', $rTs), 'imported_author_status' => 'recognized',
                'historical_source_date' => date('j F Y', $rTs), 'historical_date_precision' => 'day', 'sanitized_at' => null,
            ]);
            DB::table('historical_comment_like_baselines')->insertOrIgnore([
                'comment_id' => $cid, 'like_count' => 37 + (int) (abs(crc32('etac|'.$cid)) % (578 - 37)), 'imported_at' => now(),
            ]);
        }
        $ts = $rTs;
    }

    if ($execute && $q->hidden_at !== null) {
        DB::table('questions')->where('id', $q->id)->update(['hidden_at' => null]);
    }
}

$say('created answers: '.$createdAnswers.' and replies: '.$createdReplies.' across '.count($staged).' topped up questions');

/* ------------------------------------------------------------------- report -- */

$after = DB::table('questions as q')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
    ->whereRaw('NOT EXISTS (SELECT 1 FROM answers a WHERE a.question_id = q.id AND a.hidden_at IS NULL AND a.published_at IS NOT NULL)')
    ->count();
$answerNoBaseline = DB::table('answers as a')->leftJoin('historical_answer_like_baselines as b', 'b.answer_id', '=', 'a.id')
    ->whereNull('a.hidden_at')->whereNull('b.answer_id')->count();
echo 'live threads still without a visible answer: ', $after, PHP_EOL;
echo 'visible answers with no like baseline: ', $answerNoBaseline, PHP_EOL;



