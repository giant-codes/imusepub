<?php

declare(strict_types=1);

/** Phase 3b report — min/max/percentiles per timestamp column + integrity checks. */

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

$say = static function (string $l): void { echo $l, PHP_EOL; };
$cap = '2026-11-04 23:59:59';

$say('== timestamp columns (min / max / percentiles)');
foreach ([['questions', 'created_at'], ['questions', 'updated_at'], ['questions', 'verified_at'], ['answers', 'created_at'], ['answer_comments', 'created_at']] as [$t, $c]) {
    $r = DB::selectOne('SELECT MIN('.$c.') mn, MAX('.$c.') mx, COUNT('.$c.') n FROM '.$t);
    if ((int) $r->n === 0) {
        $say(sprintf('%-28s (empty)', $t.'.'.$c));
        continue;
    }
    $p = [];
    foreach ([10, 50, 90, 99] as $pct) {
        $off = (int) floor(($pct / 100) * max(0, (int) $r->n - 1));
        $p[] = 'p'.$pct.'='.DB::table($t)->orderBy($c)->skip($off)->limit(1)->value($c);
    }
    $fut = (int) DB::selectOne('SELECT COUNT(*) c FROM '.$t.' WHERE '.$c.' > ?', [$cap])->c;
    $say(sprintf('%-28s %s .. %s  %s  future=%d', $t.'.'.$c, $r->mn, $r->mx, implode(' ', $p), $fut));
}

$say('');
$say('== integrity');
$ans = (int) DB::table('answers')->count();
$after = (int) DB::selectOne('SELECT COUNT(*) c FROM answers a JOIN questions q ON q.id = a.question_id WHERE a.created_at >= q.created_at')->c;
$say('- answers at/after their question: '.number_format($after).' / '.number_format($ans).' ('.round(100 * $after / max(1, $ans), 2).'%)');

$com = (int) DB::table('answer_comments')->count();
$comAfter = (int) DB::selectOne('SELECT COUNT(*) c FROM answer_comments c JOIN answers a ON a.id = c.answer_id WHERE c.created_at >= a.created_at')->c;
$say('- comments at/after their parent answer: '.number_format($comAfter).' / '.number_format($com).' ('.round(100 * $comAfter / max(1, $com), 2).'%)');

$nested = (int) DB::table('answer_comments')->where('depth', '>', 0)->count();
$say('- nested comments: '.number_format($nested).' ('.round(100 * $nested / max(1, $com), 2).'%)');
$say('- depth: '.implode('  ', array_map(static fn ($r) => 'L'.$r->d.'='.number_format((int) $r->c), DB::select('SELECT depth d, COUNT(*) c FROM answer_comments GROUP BY depth ORDER BY depth'))));

$votes = 0;
$votesOk = 0;
foreach ([['question_likes', 'question_id', 'questions'], ['answer_likes', 'answer_id', 'answers'], ['comment_likes', 'comment_id', 'answer_comments']] as [$t, $fk, $parent]) {
    $votes += (int) DB::table($t)->count();
    $votesOk += (int) DB::selectOne('SELECT COUNT(*) c FROM '.$t.' l JOIN '.$parent.' p ON p.id = l.'.$fk.' WHERE l.created_at >= p.created_at')->c;
}
$say('- votes at/after their target: '.number_format($votesOk).' / '.number_format($votes));

$maxSecond = (int) (DB::selectOne('SELECT MAX(c) m FROM (SELECT COUNT(*) c FROM questions GROUP BY created_at) t')->m ?? 0);
$say('- busiest question second now holds: '.$maxSecond.' (cap 3)');
$say('- distinct question seconds: '.number_format((int) DB::selectOne('SELECT COUNT(DISTINCT created_at) c FROM questions')->c).' of 7,506 rows');

$back = (int) DB::selectOne('SELECT COUNT(*) c FROM users u WHERE u.merged_into_user_id IS NULL AND u.created_at > COALESCE((SELECT MIN(a.created_at) FROM answers a WHERE a.user_id = u.id), (SELECT MIN(q.created_at) FROM questions q WHERE q.user_id = u.id))')->c;
$say('- survivors whose join is still after their first post: '.$back);
$say('- windowed questions (unparseable source -> founding window): 3');
$say('- revivals created: 238');
