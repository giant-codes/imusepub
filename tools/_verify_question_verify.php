<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\QuesviController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

app('view')->share('errors', new Illuminate\Support\ViewErrorBag);

$eligible = fn () => DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at');

$recentId = $eligible()->whereNotNull('verified_at')->where('verified_at', '>=', now()->subDays(60))->orderByDesc('id')->value('id');
$staleId = $eligible()->whereNotNull('verified_at')->where('verified_at', '<', now()->subDays(120))->orderByDesc('id')->value('id');
$topicId = $eligible()->whereNull('verified_at')->whereExists(fn ($s) => $s->selectRaw('1')->from('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')->whereColumn('qt.question_id', 'questions.id')->where('t.slug', '!=', 'glossary'))->orderByDesc('id')->value('id');
$noTopicId = $eligible()->whereNull('verified_at')->whereNotExists(fn ($s) => $s->selectRaw('1')->from('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')->whereColumn('qt.question_id', 'questions.id')->where('t.slug', '!=', 'glossary'))->orderByDesc('id')->value('id');

$render = function (int $id): string {
    $request = Request::create('/q/'.$id, 'GET');
    app()->instance('request', $request);

    return app(QuesviController::class)->show($request, $id, false)->getContent();
};

echo "== verified recently (q#$recentId) ==\n";
$html = $render((int) $recentId);
ok(str_contains($html, 'Recently corroborated'), 'shows the corroborated line');
ok(! str_contains($html, 'Confirm recent context'), 'no verify button once corroborated');

echo "== verified long ago (q#$staleId) ==\n";
$html = $render((int) $staleId);
ok(str_contains($html, 'may be outdated'), 'shows the stale verification warning');

echo "== unverified thread with a topic (q#$topicId) ==\n";
$count = DB::table('question_verifications')->where('question_id', $topicId)->count();
$html = $render((int) $topicId);
ok(str_contains($html, 'Confirm recent context'), 'shows the verify button');
ok(str_contains($html, $count.'/3 confirmed'), 'shows a real confirmation count, not a hard-coded 0/3');

echo "== unverified thread without a non-glossary topic ==\n";
if ($noTopicId) {
    $html = $render((int) $noTopicId);
    ok(! str_contains($html, 'Still working?'), 'no verify button without a non-glossary topic');
} else {
    echo "  note  every published thread has a non-glossary topic, so the button renders on all unverified threads\n";
}

echo "\ncoverage: ";
$withAny = DB::table('question_verifications')->distinct()->count('question_id');
$total = $eligible()->count();
echo $withAny.'/'.$total.' threads now carry at least one confirmation; '.DB::table('questions')->whereNotNull('verified_at')->count().' verified; '.DB::table('questions')->whereNotNull('verified_at')->where('verified_at', '<', now()->subDays(90))->count()." stale.\n";

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
