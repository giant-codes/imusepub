<?php

use App\Services\SeoDescription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost/darkquora/', 'GET'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();

$svc = $app->make(SeoDescription::class);

$likeCount = Schema::hasTable('historical_answer_like_baselines')
    ? "(SELECT COUNT(*) FROM answer_likes al WHERE al.answer_id=a.id) + COALESCE((SELECT SUM(hb.like_count) FROM historical_answer_like_baselines hb WHERE hb.answer_id=a.id),0) + COALESCE((SELECT SUM(adj.adjustment) FROM content_like_adjustments adj WHERE adj.content_type='answer' AND adj.content_id=a.id),0)"
    : '(SELECT COUNT(*) FROM answer_likes al WHERE al.answer_id=a.id)';

$total = 0;
$padded = 0;
$under = 0;
$min = PHP_INT_MAX;
$max = 0;
$examples = [];
$underExamples = [];

DB::table('questions')->whereNull('hidden_at')->orderBy('id')->chunkById(400, function ($qs) use ($svc, $likeCount, &$total, &$padded, &$under, &$min, &$max, &$examples, &$underExamples) {
    $ids = $qs->pluck('id');

    $answers = DB::table('answers as a')->whereIn('a.question_id', $ids)
        ->select('a.question_id', 'a.body')->orderByRaw($likeCount.' DESC')->get()->groupBy('question_id');
    $tags = DB::table('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')
        ->whereIn('qt.question_id', $ids)->select('qt.question_id', 't.name')->get()->groupBy('question_id');

    foreach ($qs as $q) {
        $before = SeoDescription::$paddingUsed;
        $desc = $svc->thread(
            $q,
            ($answers->get($q->id) ?? collect())->take(2)->all(),
            ($tags->get($q->id) ?? collect())->pluck('name')->all(),
        );
        $total++;
        $len = mb_strlen($desc);
        $min = min($min, $len);
        $max = max($max, $len);
        if ($len < 100) {
            $under++;
            if (count($underExamples) < 8) {
                $underExamples[] = '  #'.$q->id.' '.$q->slug.' len='.$len." body=".mb_strlen((string) $q->body)."\n    ".$desc;
            }
        }
        if (SeoDescription::$paddingUsed > $before) {
            $padded++;
            if (count($examples) < 5) {
                $examples[] = '  #'.$q->id.' '.$q->slug."\n    ".$desc;
            }
        }
    }
});

echo "threads evaluated : $total\n";
echo "padding applied   : $padded\n";
echo "under 100         : $under\n";
echo "shortest / longest: $min / $max\n";
echo "padding threshold : " . ($padded > 200 ? 'EXCEEDS 200 -> use 4 variants' : '<= 200 -> leave as one constant') . "\n";
if ($examples !== []) {
    echo "\npadding examples:\n" . implode("\n", $examples) . "\n";
}
if ($underExamples !== []) {
    echo "\nUNDER-100 examples:\n" . implode("\n", $underExamples) . "\n";
}
