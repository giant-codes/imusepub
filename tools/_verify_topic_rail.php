<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\QuesviController;
use App\Support\TopicIcons;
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

echo "== icon coverage ==\n";
$slugs = DB::table('topics')->pluck('slug')->all();
$unmapped = [];
$iconsSeen = [];
foreach ($slugs as $slug) {
    if (! TopicIcons::has($slug)) { $unmapped[] = $slug; }
    $iconsSeen[TopicIcons::for(null, $slug)] = true;
}
ok($unmapped === [], 'every topic slug has its own icon ('.count($slugs).' slugs, '.count($iconsSeen).' distinct icons)'.($unmapped ? ' - missing: '.implode(', ', array_slice($unmapped, 0, 12)) : ''));

echo "== icon names exist in the shipped font ==\n";
$reflection = new ReflectionClass(TopicIcons::class);
$names = array_values((array) $reflection->getConstant('ICONS'));
$css = (string) file_get_contents(public_path('assets/vendor/bootstrap-icons/bootstrap-icons.css'));
preg_match_all('/\.bi-([a-z0-9-]+)::before/', $css, $available);
$available = array_flip($available[1]);
$missing = array_values(array_unique(array_filter($names, fn ($name) => ! isset($available[$name]))));
ok($missing === [], 'every mapped icon exists in bootstrap-icons'.($missing ? ' - MISSING: '.implode(', ', $missing) : ''));

echo "== icon override handling ==\n";
ok(TopicIcons::for('bi bi-shield', 'carding') === 'bi bi-shield', 'admin value "bi bi-shield" is honoured');
ok(TopicIcons::for('bi-shield', 'carding') === 'bi bi-shield', 'admin value "bi-shield" is honoured');
ok(TopicIcons::for('shield', 'carding') === 'bi bi-shield', 'bare admin value is normalised');
ok(TopicIcons::for('', 'carding') === 'bi bi-credit-card', 'blank override falls back to the map');
ok(TopicIcons::for('bi bi-shield"><script', 'carding') === 'bi bi-shield', 'junk classes are dropped safely');

echo "== curated ordering ==\n";
$ordered = TopicIcons::order(DB::table('topics as t')->select('t.id', 't.slug', 't.name')->get());
ok($ordered->take(4)->pluck('slug')->all() === array_slice(TopicIcons::FEATURED, 0, 4), 'featured topics lead the order ('.implode(', ', $ordered->take(4)->pluck('slug')->all()).')');
$rest = $ordered->slice(count(TopicIcons::FEATURED))->pluck('name')->map(fn ($n) => strtolower((string) $n))->all();
$sorted = $rest;
sort($sorted, SORT_STRING);
ok($rest === $sorted, 'everything after the curated list stays alphabetical');
ok($ordered->count() === DB::table('topics')->count(), 'no topic is dropped by ordering');

echo "== rendered home page ==\n";
$request = Request::create('/', 'GET');
app()->instance('request', $request);
$html = app(QuesviController::class)->index($request)->getContent();

preg_match('#<aside class="q-left-rail q-card">(.*?)</aside>#s', $html, $rail);
ok($rail !== [], 'left rail rendered');
$railHtml = $rail[1] ?? '';
preg_match_all('#href="[^"]*/topics/([a-z0-9-]+)"#', $railHtml, $slugsInRail);
$railSlugs = $slugsInRail[1] ?? [];
preg_match_all('#<i class="bi bi-([a-z0-9-]+)"#', $railHtml, $railIcons);
$railIconList = $railIcons[1] ?? [];

// Drop the "Explore Dark Quora" nav (house/compass) and the "More topics" plus glyph.
$topicIconsInRail = array_values(array_filter($railIconList, fn ($i) => ! in_array($i, ['house', 'compass', 'plus-circle'], true)));

ok(count($railSlugs) === TopicIcons::RAIL_LIMIT, 'rail lists '.TopicIcons::RAIL_LIMIT.' curated topics (got '.count($railSlugs).')');
ok(array_slice($railSlugs, 0, TopicIcons::RAIL_LIMIT) === array_slice(TopicIcons::FEATURED, 0, TopicIcons::RAIL_LIMIT), 'rail follows the curated order');
ok(! in_array('grid', $topicIconsInRail, true), 'no topic in the rail falls back to a generic grid icon');
ok(count(array_unique($topicIconsInRail)) === count($topicIconsInRail), 'every rail topic has a distinct icon');
ok(str_contains($railHtml, 'More topics'), 'rail links on to the full topic list');

echo "== rail sample (slug -> icon) ==\n";
foreach (array_slice($railIconList, 2, 12) as $i => $icon) {
    echo '   '.($railSlugs[$i] ?? '?').' -> bi-'.$icon."\n";
}

echo "== trending panel differs from the rail ==\n";
preg_match('#<div class="q-card q-topic-panel">(.*?)</div>#s', $html, $trend);
preg_match_all('#href="[^"]*/topics/([a-z0-9-]+)"#', $trend[1] ?? '', $tSlugs);
$trendSlugs = $tSlugs[1] ?? [];
ok($trendSlugs !== [] && array_intersect($trendSlugs, array_slice($railSlugs, 0, TopicIcons::RAIL_LIMIT)) === [], 'trending shows topics not already in the rail ('.implode(', ', $trendSlugs).')');

echo "== hero chips ==\n";
preg_match_all('#class="q-topic-chip" href="[^"]*/topics/([a-z0-9-]+)"#', $html, $chips);
ok(array_slice($chips[1] ?? [], 0, 5) === array_slice(TopicIcons::FEATURED, 0, 5), 'hero chips use the curated top five');
ok(! str_contains($html, '$topicIcons'), 'no stale $topicIcons references left in the view');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
