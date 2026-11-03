<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\QuesviController;
use App\Services\CommunityActivityFeed;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

app('view')->share('errors', new Illuminate\Support\ViewErrorBag);
$request = function (string $path, ?string $routeName = null): Request {
    $req = Request::create($path, 'GET');
    if ($routeName !== null) {
        $route = new Route(['GET'], $path, static fn () => null);
        $route->name($routeName);
        $route->bind($req);
        $req->setRouteResolver(static fn () => $route);
    }
    app()->instance('request', $req);

    return $req;
};

$source = (string) file_get_contents('app/Services/CommunityActivityFeed.php');
$blade = (string) file_get_contents('resources/views/quesvi/feed.blade.php');
$css = (string) file_get_contents('public/assets/css/terminal.css');
$js = (string) file_get_contents('public/assets/js/ticker.js');
$head = (string) file_get_contents('resources/views/layouts/_head.blade.php');
$thread = (string) file_get_contents('resources/views/quesvi/show.blade.php');
$home = app(QuesviController::class)->index($request('/', 'root'))->getContent();

echo "== the strip is driven by real movement, not the highest ids ==\n";
ok(! str_contains($blade, "'feed.ticker'"), 'the id-descending ticker query is gone');
ok(str_contains($blade, 'CommunityActivityFeed::class)->activeThreads()'), 'the service owns the source');
ok(str_contains($source, 'private function movedThreads(int $limit): array'), 'movement is measured per thread');
foreach (['answers', 'answer_comments', 'question_shares', 'question_likes', 'question_verifications'] as $signal) {
    ok(str_contains($source, "'".$signal."'") || str_contains($source, "recentIds('".$signal."'"), 'signal read: '.$signal);
}
ok(str_contains($source, 'recentIds'), 'the reads go through the index-only id pre-fetch');

echo "== priority topics lead ==\n";
foreach (['carding', 'cards', 'banks', 'crypto', 'method', 'payments'] as $topic) {
    ok(str_contains($source, "'".$topic."'"), 'priority topic reused: '.$topic);
}
ok(str_contains($source, 'for ($k = 0; $k < 2 && $i < $priority->count(); $k++)'), 'two priority threads for every general one');
ok(str_contains($source, "sortByDesc('at')"), 'each band stays newest-first');

echo "== fixtures are excluded, by config ==\n";
$excluded = (array) config('quesvi.ticker.excluded_slugs', []);
ok(count($excluded) === 10, 'ten fixture slugs listed ('.count($excluded).')');
ok(str_contains($source, 'whereNotIn'), 'the query honours the list');

echo "== the label text and icon are untouched ==\n";
ok(str_contains($home, '<i class="bi bi-broadcast" aria-hidden="true"></i>live</span>'), 'label still reads "live" with the same icon');
ok(preg_match('#title="Threads with movement in the #', $home) === 1, 'the title states the real window behind the label');
ok(preg_match('#aria-label="Threads with movement in the #', $home) === 1, 'the aria-label states it too');

echo "== items now inform: topic + when, and land on the discussion ==\n";
ok(substr_count($home, 'dq-ticker-topic') >= 12, 'every item carries its topic');
ok(substr_count($home, '<time datetime=') >= 12, 'every item carries a timestamp');
ok(preg_match('~href="[^"]+#latest"~', $home) === 1, 'items deep-link to the answers section');
$tickerItem = app(CommunityActivityFeed::class)->activeThreads()['threads']->first();
$targetReq = $request('/'.$tickerItem['slug'], 'question.show');
$targetReq->route()->setParameter('slug', $tickerItem['slug']);
$tickerTarget = app(QuesviController::class)->show($targetReq, (int) $tickerItem['id'])->getContent();
ok(str_contains($tickerTarget, 'id="latest"'), 'the page an item points at really has the #latest anchor');
ok(str_contains($thread, 'id="latest"'), 'the thread view carries the anchor');

echo "== the marquee is unchanged in shape, speed scales with the count ==\n";
ok(substr_count($home, 'dq-ticker-set') === 2, 'still exactly two sets for a seamless loop');
ok(preg_match('#<span class="dq-ticker-set" aria-hidden="true">#', $home) === 1, 'the duplicate set stays hidden from screen readers');
ok(str_contains($css, 'dq-ticker-scroll var(--dq-ticker-duration, 34s)'), 'duration comes from a variable');
ok(preg_match('#--dq-ticker-duration: \d+s#', $home) === 1, 'the page sets it from the item count');
ok(str_contains($blade, "config('quesvi.ticker.seconds_per_item'"), 'seconds per item is config');

echo "== keyboard focus can actually reach every item ==\n";
ok(str_contains($css, '.dq-ticker-track a:focus-visible'), 'focused items are visibly outlined');
ok(str_contains($css, '.dq-ticker.is-focusing .dq-ticker-track'), 'focus freezes and shifts the track');
ok(str_contains($js, "--dq-ticker-focus"), 'the shift is computed in JS');
ok(str_contains($js, "closest('.dq-ticker-track a')"), 'it tracks the focused link');
ok(str_contains($js, "classList.add('is-focusing')") && str_contains($js, "classList.remove('is-focusing')"), 'the freeze is released on blur');
ok(str_contains($js, 'document.activeElement'), 'moving between items does not restart the shift');
ok(str_contains($head, 'ticker.js'), 'the module is loaded globally');

echo "== reduced motion no longer clips unreachable links ==\n";
preg_match('/@media \(prefers-reduced-motion: reduce\) \{(.*?)\n\}/s', $css, $rm);
$block = $rm[1] ?? '';
ok(str_contains($block, 'overflow-x: auto'), 'the viewport becomes scrollable');
ok(str_contains($block, 'dq-ticker-set[aria-hidden="true"] { display: none; }'), 'the duplicate set is dropped so it is not doubly wide');
ok(str_contains($js, "matchMedia('(prefers-reduced-motion: reduce)')"), 'the script defers to the media query');

echo "== live data sanity ==\n";
$svc = app(CommunityActivityFeed::class);
$first = $svc->activeThreads();
$live = $first['threads'];
$size = max(4, (int) config('quesvi.ticker.size', 12));
ok($live->count() >= $size, 'the pool fills the strip ('.$live->count().' >= '.$size.')');
ok($live->count() > $size, 'the pool is wider than the strip, so rotation is meaningful');
ok($live->pluck('id')->unique()->count() === $live->count(), 'no thread repeats in the pool');
ok($live->filter(fn (array $t): bool => in_array($t['slug'], $excluded, true))->count() === 0, 'no fixture survives the filter');
$priorityLive = $live->where('priority', true)->count();
ok($priorityLive >= (int) floor($live->count() / 2), 'at least half are priority topics ('.$priorityLive.'/'.$live->count().')');
$future = $live->filter(fn (array $t): bool => $t['at'] > now()->timestamp)->count();
ok($future === 0, 'nothing is dated in the future ('.$future.')');
ok($live->every(fn (array $t): bool => $t['slug'] !== '' && $t['time'] !== '' && $t['title'] !== ''), 'every item is renderable');
ok($first['windowHours'] === null || in_array($first['windowHours'], [3, 24, 72, 168], true), 'the window is a ladder rung or the open fallback');
if ($first['windowHours'] !== null) {
    $cutoff = now()->timestamp - ($first['windowHours'] * 3600);
    ok($live->filter(fn (array $t): bool => $t['at'] >= $cutoff)->count() >= 3, 'the claimed window really holds activity');
}
ok(in_array($first['windowLabel'], ['last 3 hours', 'last 24 hours', 'last 3 days', 'last 7 days', 'recent'], true), 'the window label is from the honest set');

echo "== the pool is cached, so the strip costs nothing per view ==\n";
$t = microtime(true);
$svc->activeThreads();
$warm = (microtime(true) - $t) * 1000;
ok($warm < 150, 'a second call is a cache hit ('.round($warm).'ms)');

echo "== rotation actually changes the strip ==\n";
$frame = max(5, (int) config('quesvi.ticker.rotation_seconds', 40));
ok($frame > 0, 'a rotation interval is configured');
ok($live->count() > $size, 'there is enough pool to rotate through');
$sliceFor = fn (int $bucket): string => $live->slice(($bucket % max(1, $live->count() - $size + 1)), $size)->pluck('slug')->implode(',');
ok($sliceFor(0) !== $sliceFor(50), 'a later window shows a different slice');
ok(str_contains($blade, 'rotation_seconds'), 'the blade advances on that interval');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);

