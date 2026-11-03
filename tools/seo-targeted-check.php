<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://localhost/darkquora/', 'GET'));
$kernel->bootstrap();

$queries = 0;
DB::listen(function () use (&$queries) { $queries++; });

function t_fetch(Kernel $kernel, string $path): string
{
    $request = Request::create('http://localhost/darkquora/'.$path, 'GET');
    $request->server->set('SCRIPT_NAME', '/darkquora/index.php');
    $request->server->set('SCRIPT_FILENAME', 'C:/xampp/htdocs/darkquora/index.php');
    $response = $kernel->handle($request);

    return (string) $response->getContent();
}

function t_desc(string $html): string
{
    preg_match('/<meta name="description" content="([^"]*)"/', $html, $m);

    return html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function t_metaline(string $html): string
{
    preg_match('/<meta name="description" content="[^"]*"/', $html, $m);

    return $m[0] ?? '';
}

echo "=== A2: question-tail kill\n";
$html = t_fetch($kernel, 'how-do-fraud-proofs-actually-work');
$desc = t_desc($html);
echo '  ' . $desc . "\n";
echo '  ends-with-bare-question=' . (preg_match('/(How|What|When|Where|Why|Which)\?$/', $desc) === 1 ? 'YES' : 'no') . "\n";

echo "\n=== A1: topic capitalisation in profiles\n";
$users = DB::table('users as u')->join('questions as q', 'q.user_id', '=', 'u.id')
    ->groupBy('u.id', 'u.username')->orderByRaw('COUNT(*) DESC')->limit(5)->pluck('u.username');
foreach ($users as $u) {
    echo '  ' . t_desc(t_fetch($kernel, 'user/'.$u)) . "\n";
}

echo "\n=== A5: zero-thread hub\n";
foreach (['technology', 'science', 'arts'] as $slug) {
    echo '  ' . t_desc(t_fetch($kernel, 'topics/'.$slug)) . "\n";
}

echo "\n=== A2.3: generic-tail stoplist\n";
foreach (['how-do-you-enumerate-a-cloud-estate-without-tripping-alarms', 'when-is-a-lawyer-worth-paying-for'] as $slug) {
    echo '  /'.$slug."\n    ".t_desc(t_fetch($kernel, $slug))."\n";
}

echo "\n=== A6: escaping + N+1 check\n";
$q = DB::table('questions')->where('title', 'like', '%"%')->whereNull('hidden_at')->first(['slug', 'title']);
if ($q) {
    $html = t_fetch($kernel, $q->slug);
    preg_match('#<title>[^<]*</title>#', $html, $tm);
    echo '  db title   : ' . $q->title . "\n";
    echo '  emitted tag: ' . substr($tm[0] ?? '', 0, 130) . "\n";
    echo '  escaped    : ' . (str_contains($tm[0] ?? '', '&quot;') ? 'YES (&quot;)' : 'NO') . "\n";
} else {
    echo "  (no title with a double quote)\n";
}

// If the top-answer lookup were per-answer, query count would scale with answer count.
$rows = DB::table('questions as q')->join('answers as a', 'a.question_id', '=', 'q.id')
    ->whereNull('q.hidden_at')->groupBy('q.id', 'q.slug')
    ->orderByRaw('COUNT(*) ASC')->limit(1)->pluck('q.slug');
$few = $rows[0] ?? null;
$rows = DB::table('questions as q')->join('answers as a', 'a.question_id', '=', 'q.id')
    ->whereNull('q.hidden_at')->groupBy('q.id', 'q.slug')
    ->orderByRaw('COUNT(*) DESC')->limit(1)->pluck('q.slug');
$many = $rows[0] ?? null;
foreach ([['fewest answers', $few], ['most answers', $many]] as [$label, $slug]) {
    if (! $slug) { continue; }
    $count = DB::table('answers as a')->join('questions as q', 'q.id', '=', 'a.question_id')->where('q.slug', $slug)->count();
    $queries = 0;
    t_fetch($kernel, $slug);
    echo sprintf("  %-14s answers=%-5d queries=%d\n", $label, $count, $queries);
}
