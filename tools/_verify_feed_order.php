<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\QuesviController;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

app('view')->share('errors', new Illuminate\Support\ViewErrorBag);
$request = function (string $query = ''): Request {
    $req = Request::create('/'.($query !== '' ? '?'.$query : ''), 'GET');
    $route = new Route(['GET'], '/', static fn () => null);
    $route->name('root');
    $route->bind($req);
    $req->setRouteResolver(static fn () => $route);
    app()->instance('request', $req);

    return $req;
};

$source = (string) file_get_contents('app/Http/Controllers/QuesviController.php');
$topics = (array) config('quesvi.feed.lead_topics', []);

echo "== the shop window is configured ==\n";
foreach (['carding', 'hacking', 'methods', 'banks', 'cards', 'cashout'] as $wanted) {
    $hit = array_key_exists($wanted, $topics) || ($wanted === 'methods' && array_key_exists('method', $topics));
    ok($hit, 'lead topic configured: '.$wanted);
}
ok(array_key_exists('method', $topics), 'the singular method topic is covered too');
ok(count($topics) >= 7, 'seven slugs in the band ('.count($topics).')');

echo "== and it only reorders the default landing view ==\n";
ok(str_contains($source, '$this->leadWithPriorityTopics($query, $feedSeed);'), 'the landing calls the ordering');
ok(preg_match('~if \(\$randomizeLanding\) \{\s*//[^\n]*\n(?:\s*//[^\n]*\n)*\s*\$this->leadWithPriorityTopics~', $source) === 1, 'inside the randomised-landing branch only');
ok(str_contains($source, 'lead_rank IS NULL ASC'), 'on-brand threads are banded ahead of the rest');
ok(str_contains($source, 'RAND('), 'the band is shuffled, not fixed');
ok(str_contains($source, 'COALESCE(lead_rank, 4000)'), 'and weighted by rarity so the big bucket cannot bury the small ones');

$landing = function (int $page) use ($request): array {
    $html = app(QuesviController::class)->index($request('feed_seed=7'.($page > 1 ? '&page='.$page : '')))->getContent();
    preg_match_all('~q-answer-count" href="([^"]+)"~', $html, $m);

    return array_map(static fn ($u): string => basename(parse_url($u, PHP_URL_PATH)), $m[1]);
};
$topicsFor = function (array $slugs) use ($topics): array {
    $map = [];
    foreach (DB::table('question_topics as qt')->join('questions as q', 'q.id', '=', 'qt.question_id')
        ->join('topics as t', 't.id', '=', 'qt.topic_id')->whereIn('q.slug', $slugs)->whereIn('t.slug', array_keys($topics))
        ->get(['q.slug as qs', 't.slug as ts']) as $row) {
        $map[$row->qs][] = $row->ts;
    }

    return $map;
};

echo "== the opening two batches are entirely on-brand ==\n";
$page1 = $landing(1);
$page2 = $landing(2);
ok(count($page1) === 100 && count($page2) === 100, 'both batches render 100 posts');
$first200 = array_merge($page1, $page2);
$map = $topicsFor($first200);
$offBrand = array_values(array_filter($first200, static fn ($s): bool => ! isset($map[$s])));
ok($offBrand === [], 'all 200 posts carry a lead topic ('.(200 - count($offBrand)).'/200, first offender: '.($offBrand[0] ?? 'none').')');

$tally = [];
foreach ($first200 as $slug) {
    foreach (array_unique($map[$slug] ?? []) as $t) {
        $tally[$t] = ($tally[$t] ?? 0) + 1;
    }
}
ok(count($tally) === count($topics), 'every lead topic is represented in the window ('.count($tally).')');
foreach (array_keys($topics) as $slug) {
    ok(($tally[$slug] ?? 0) > 0, 'visible in the first 200: '.$slug.' ('.($tally[$slug] ?? 0).')');
}
$biggest = max($tally);
ok($biggest <= 80, 'no single topic swamps the window (largest is '.$biggest.' of 200)');

echo "== and the rest of the archive still follows ==\n";
$page32 = $landing(32);
$map32 = $topicsFor($page32);
$off32 = count(array_filter($page32, static fn ($s): bool => ! isset($map32[$s])));
ok($off32 > 50, 'off-brand threads take over once the band is spent ('.$off32.' of 100 on page 32)');
$last = $landing(66);
ok(count($last) > 0, 'the final page is still reachable ('.count($last).' posts)');
ok(count($last) <= 40, 'and the archive total is unchanged (last page has '.count($last).' of 6,534)');

echo "== an explicit sort is left alone ==\n";
$sorted = app(QuesviController::class)->index($request('feed_seed=7&sort=new'))->getContent();
preg_match_all('~q-answer-count" href="([^"]+)"~', $sorted, $sm);
$sortedSlugs = array_map(static fn ($u): string => basename(parse_url($u, PHP_URL_PATH)), $sm[1]);
$sortedOff = count(array_filter($sortedSlugs, static fn ($s): bool => ! isset($topicsFor([$s])[$s])));
ok($sortedOff > 0, 'sort=new stays chronological rather than reordered ('.$sortedOff.' off-brand)');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
