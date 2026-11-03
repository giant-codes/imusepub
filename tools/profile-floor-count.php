<?php

use App\Services\SeoDescription;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost/darkquora/', 'GET'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();

$svc = $app->make(SeoDescription::class);

$total = 0;
$under = 0;
$underBefore = 0;
$min = PHP_INT_MAX;
$examples = [];

DB::table('users as u')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
    ->select('u.id', 'u.username', 'p.bio')
    ->orderBy('u.id')->chunk(400, function ($users) use ($svc, &$total, &$under, &$underBefore, &$min, &$examples) {
        foreach ($users as $u) {
            $stats = [
                'questions' => DB::table('questions')->where('user_id', $u->id)->whereNull('hidden_at')->count(),
                'answers' => DB::table('answers')->where('user_id', $u->id)->whereNull('hidden_at')->count(),
                'replies' => DB::table('answer_comments')->where('user_id', $u->id)->whereNull('hidden_at')->count(),
            ];
            $topics = DB::table('topics as t')->join('question_topics as qt', 'qt.topic_id', '=', 't.id')
                ->join('questions as q', 'q.id', '=', 'qt.question_id')
                ->where('q.user_id', $u->id)->whereNull('q.hidden_at')
                ->select('t.name')->distinct()->orderBy('t.name')->limit(12)->pluck('t.name')->all();
            $tags = DB::table('topics as t')->join('question_topics as qt', 'qt.topic_id', '=', 't.id')
                ->join('questions as q', 'q.id', '=', 'qt.question_id')->join('answers as a', 'a.question_id', '=', 'q.id')
                ->where('a.user_id', $u->id)->whereNull('a.hidden_at')
                ->select('t.name')->distinct()->orderBy('t.name')->limit(12)->pluck('t.name')->all();

            // BEFORE = the pre-floor composition: 3 topics, no tags, no pad.
            $labels = array_slice($topics, 0, 3);
            $beforeBits = [];
            foreach (['questions' => 'question', 'answers' => 'answer', 'replies' => 'reply'] as $k => $noun) {
                $v = (int) ($stats[$k] ?? 0);
                if ($v > 0) { $beforeBits[] = number_format($v).' '.($v === 1 ? $noun : ($noun === 'reply' ? 'replies' : $noun.'s')); }
            }
            $before = $beforeBits === [] ? $u->username : $u->username.' has posted '.implode(', ', $beforeBits);
            if ($labels !== []) { $before .= '. Mostly on '.implode(', ', $labels).'.'; }
            if (! empty($u->bio)) { $before .= ' '.ucfirst(mb_substr(trim((string) $u->bio), 0, 80)); }

            $desc = $svc->profile($u, $topics, $stats, $tags);
            $total++;
            $len = mb_strlen($desc);
            $min = min($min, $len);
            if ($len < 100) {
                $under++;
                if (count($examples) < 5) {
                    $examples[] = sprintf('  %-22s len=%-3d %s', $u->username, $len, $desc);
                }
            }
            if (mb_strlen($before) < 100) { $underBefore++; }
        }
    });

echo "profiles evaluated : $total\n";
echo "under 100 BEFORE   : $underBefore\n";
echo "under 100 AFTER    : $under\n";
echo 'shortest AFTER     : '.($min === PHP_INT_MAX ? 0 : $min)."\n";
if ($examples !== []) {
    echo "\nremaining under-100 examples:\n".implode("\n", $examples)."\n";
}
