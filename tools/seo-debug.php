<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost/darkquora/', 'GET'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();

$access = $app->make(App\Services\ContentAccess::class);
$svc = $app->make(App\Services\SeoDescription::class);

$likeCount = Schema::hasTable('historical_answer_like_baselines')
    ? "(SELECT COUNT(*) FROM answer_likes al WHERE al.answer_id=a.id) + COALESCE((SELECT SUM(hb.like_count) FROM historical_answer_like_baselines hb WHERE hb.answer_id=a.id),0) + COALESCE((SELECT SUM(adj.adjustment) FROM content_like_adjustments adj WHERE adj.content_type='answer' AND adj.content_id=a.id),0)"
    : '(SELECT COUNT(*) FROM answer_likes al WHERE al.answer_id=a.id)';

foreach (['when-is-a-lawyer-worth-paying-for', 'how-do-you-enumerate-a-cloud-estate-without-tripping-alarms'] as $slug) {
    $q = DB::table('questions')->where('slug', $slug)->first();
    echo "\n#" . $q->id . ' ' . $slug . ' body=' . mb_strlen((string) $q->body) . "\n";
    echo '  question body: ' . $q->body . "\n";
    $answers = $access->scopeAnswers(DB::table('answers as a'), null)
        ->where('a.question_id', $q->id)->select('a.body')
        ->orderByRaw($likeCount.' DESC')->orderBy('a.published_at')->limit(2)->get()->all();
    foreach ($answers as $i => $a) {
        $sents = preg_split('/(?<=[.!?])\s+/u', (string) $a->body) ?: [];
        echo "  answer[$i] first 4 sentences:\n";
        foreach (array_slice($sents, 0, 4) as $s) {
            printf("    len=%-3d generic=%-3s q=%-3s :: %s\n", mb_strlen($s), (str_starts_with(mb_strtolower(ltrim($s)), 'that is how it works') || str_starts_with(mb_strtolower(ltrim($s)), 'filed under') || str_starts_with(mb_strtolower(ltrim($s)), 'it depends')) ? 'YES' : 'no', str_ends_with($s, '?') ? 'YES' : 'no', mb_substr($s, 0, 70));
        }
    }
    echo '  TAIL CHOSEN BY SERVICE => ' . $svc->thread($q, $answers, DB::table('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')->where('qt.question_id', $q->id)->pluck('t.name')->all()) . "\n";
}
