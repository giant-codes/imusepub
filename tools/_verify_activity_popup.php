<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\QuesviController;
use App\Services\CommunityActivityFeed;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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

$feed = app(CommunityActivityFeed::class);
$source = (string) file_get_contents('app/Services/CommunityActivityFeed.php');

echo "== the cache bug is fixed ==\n";
ok(str_contains($source, 'private const TTL_SECONDS = 300'), 'TTL is an integer constant, not an absolute now()->addSeconds()');
ok(str_contains($source, 'community-activity-v') && str_contains($source, 'self::TTL_SECONDS'), 'the feed caches on an integer TTL, not an absolute expiry');
ok(substr_count($source, 'self::CACHE_PREFIX') === 2, 'latest() and refresh() share one cache prefix');
Cache::forget('community-activity-v3:8');
$cold = microtime(true);
$result = $feed->latest();
$coldMs = (microtime(true) - $cold) * 1000;
$warm = microtime(true);
$feed->latest();
$warmMs = (microtime(true) - $warm) * 1000;
ok($warmMs < 150, 'a second call inside the TTL is a cache hit ('.round($warmMs).'ms)');
ok($coldMs < 1500, 'cold build is fast now ('.round($coldMs).'ms)');
ok(str_contains($source, 'recentIds'), 'replies are reached through an index-only id pre-fetch');
ok(! str_contains($source, '$answerFloor'), 'the broken id-floor assumption is gone');

echo "== the tight-window ladder is honest ==\n";
ok(isset($result['windowLabel'], $result['windowHours'], $result['events']), 'feed returns events + window metadata');
ok($result['windowHours'] === null || in_array($result['windowHours'], [3, 24, 72, 168], true), 'window is a ladder rung, or the open fallback');
$now = now()->timestamp;
$oldestAllowed = $result['windowHours'] !== null ? $now - ($result['windowHours'] * 3600) : 0;
// The label describes how recent the pool is, not a hard ceiling: events may reach back
// further, but the claimed window must genuinely carry enough events to justify itself.
foreach (['username', 'country', 'flagUrl', 'action', 'time', 'datetime', 'key', 'url', 'topic'] as $field) {
    ok(array_key_exists($field, $result['events']->first()), 'event carries '.$field);
}
ok($result['events']->filter(fn ($e) => $e['timestamp'] >= $oldestAllowed)->count() >= 3, 'the claimed window really does carry activity');
ok($result['events']->every(fn ($e) => $e['timestamp'] <= $now), 'no event is in the future');
$expected = $result['windowHours'] !== null
    ? ['3' => 'last 3 hours', '24' => 'last 24 hours', '72' => 'last 3 days', '168' => 'last 7 days'][(string) $result['windowHours']]
    : 'latest activity';
ok($result['windowLabel'] === $expected, 'label matches the window ('.$result['windowLabel'].')');
ok($result['windowHours'] <= 24, 'with the seeded recent activity the window is tight ('.$result['windowLabel'].')');

echo "== every event is useful, sanitised and attributed ==\n";
ok($result['events']->isNotEmpty(), 'feed has events ('.$result['events']->count().')');
$first = $result['events']->first();
foreach (['username', 'country', 'flagUrl', 'action', 'time', 'datetime', 'key', 'url', 'topic'] as $field) {
    ok(array_key_exists($field, $first), 'event carries '.$field);
}
ok(preg_match('#/q/\d+$#', $first['url']) === 1, 'event links to a thread');
ok(is_file(public_path('assets/img/country-flags/'.basename(parse_url($first['flagUrl'], PHP_URL_PATH)))), 'flag asset resolves');
ok(in_array($first['action'], ['asked a new question', 'answered a thread', 'replied in a thread', 'replied to an answer', 'confirmed a thread still works', 'liked a thread', 'liked an answer', 'followed a topic', 'followed a member', 'shared a thread'], true), 'action is one of the known verbs ('.$first['action'].')');
ok(! str_contains($first['action'], 'public question'), 'the old wordy action is gone');

echo "== the future-dated row is clamped ==\n";
ok(str_contains($source, 'isFuture()'), 'future timestamps are handled');
ok($result['events']->every(fn ($e) => $e['time'] !== '1 year from now'), 'no "1 year from now" label');

echo "== the card itself ==\n";
$home = app(QuesviController::class)->index($request('/', 'root'))->getContent();
ok(str_contains($home, 'data-community-activity-popup'), 'popup renders on the landing page');
ok(str_contains($home, 'role="status"') && str_contains($home, 'aria-live="polite"'), 'announced politely to screen readers');
ok(str_contains($home, 'data-activity-action'), 'card renders the action');
ok(str_contains($home, 'window.darkQuoraActivityPopup') && str_contains($home, 'windowLabel'), 'window label still travels in the payload');
ok(str_contains($home, 'fb-notificationx-thread') && str_contains($home, 'data-activity-title'), 'card shows the thread title');
ok(str_contains($home, 'fb-notificationx-topic') && str_contains($home, 'data-activity-topic'), 'card shows the topic');
ok(! str_contains($home, 'data-activity-dismiss'), 'the X button is gone from the card');
ok(! str_contains($home, 'bi-x-lg'), 'the X icon is gone');
ok(str_contains(file_get_contents('public/assets/css/dark-quora.css'), '.fb-notificationx-sound { top: 7px; }'), 'sound toggle moved up into that corner');
ok(str_contains($home, 'data-activity-sound'), 'card renders the sound toggle');
ok(str_contains($home, 'bi bi-broadcast'), 'live signal glyph present');
ok(str_contains($home, 'data-activity-username'), 'member is rendered');
ok(str_contains($home, 'width="56" height="56"'), 'avatar stays 56px while the file is 2x');
ok(str_contains($home, 'activity_popup') === false, 'no raw setting keys leaked');

echo "== the mark asset is sane ==\n";
$mark = getimagesize(public_path('assets/img/dark-quora-mark.png'));
ok($mark !== false && $mark[0] === 112 && $mark[1] === 112, 'mark is 112x112 ('.($mark[0] ?? 0).'x'.($mark[1] ?? 0).')');
ok(filesize(public_path('assets/img/dark-quora-mark.png')) < 40 * 1024, 'mark is under 40 KB ('.round(filesize(public_path('assets/img/dark-quora-mark.png')) / 1024).' KB, was 1909 KB)');

echo "== client behaviour ==\n";
$js = (string) file_get_contents('public/assets/js/community-activity-popup.js');
$js_app = (string) file_get_contents('public/assets/js/app.js');
ok(str_contains($js, 'skipCurrentPage') && str_contains($js, 'samePath'), 'skips the page the visitor is already on');
ok(str_contains($js, 'mouseenter') && str_contains($js, 'hovered'), 'hover/focus holds the card open');
ok(str_contains($js, 'seenEvents.push'), 'seen events are tracked');
ok(! str_contains($js, 'data-activity-dismiss'), 'no dead dismiss handler');
ok(substr_count($js, 'createOscillator') === 1 && str_contains($js, '1010'), 'two-tone packet blip');
ok(str_contains($js, 'armAudio') && str_contains($js, 'resume()'), 'audio arms on the first gesture (browser policy)');
ok(str_contains($js, 'matchMedia') && str_contains($js, 'prefers-reduced-motion'), 'reduced motion respected');

$css = (string) file_get_contents('public/assets/css/dark-quora.css');
foreach (['fb-notificationx-topic', 'fb-notificationx-thread'] as $sel) {
    ok(str_contains($css, $sel), 'card CSS present: '.$sel);
}
ok(! str_contains($css, 'fb-notificationx-scan') && ! str_contains($css, 'dq-card-sweep'), 'popup scan line removed');
ok(! str_contains($css, '.fb-notificationx-dismiss'), 'stale dismiss CSS removed');

echo "== plumbing ==\n";
ok(Schema::hasIndex('answers', 'answers_activity_created_at_index'), 'answers has a created_at index');
ok(Schema::hasIndex('answer_comments', 'answer_comments_activity_created_at_index'), 'answer_comments has a created_at index');
ok(str_contains($home, 'activity_popup_skip_current_page') === false && config('quesvi.analytics') !== null, 'settings resolved server-side');
$console = (string) file_get_contents('routes/console.php');
ok(str_contains($console, 'activity:refresh'), 'feed warming is scheduled');
$adminView = (string) file_get_contents('resources/views/admin/settings/activity.blade.php');
ok(str_contains($adminView, 'skip_current_page'), 'admin can toggle the skip behaviour');
ok(str_contains($adminView, 'desktop_position') && str_contains($adminView, 'mobile_position'), 'admin can place it per viewport');

echo "== it loops for as long as the page is open ==\n";
ok(str_contains($js, 'cursor % events.length'), 'the pool is round-robined');
ok(! str_contains($js, 'shown >= maxPerSession'), 'the old per-session cap is gone');
ok(! str_contains($js, 'maxPerSession'), 'nothing caps the cycle');
ok(substr_count($js, 'window.setTimeout(showNext, reappearMs)') === 3, 'every path uses the exact admin gap ('.substr_count($js, 'window.setTimeout(showNext, reappearMs)').' sites)');
ok(str_contains($js, 'if (document.hidden) { nextTimer = window.setTimeout(showNext, reappearMs); return; }'), 'a hidden tab never stretches the gap');

echo "== the feed never goes quiet on age ==\n";
ok(str_contains($source, '$pool = $this->collect($this->poolSize($limit))'), 'the read runs with no age bound');
ok(str_contains($source, 'private function poolSize(int $limit): int'), 'the pool is sized from the card count');
ok(str_contains($source, "'windowLabel' => 'latest activity'"), 'an open-ended fallback label exists');
ok(str_contains($js, 'fresh.length ? fresh : eligibleEvents'), 'the client re-shows events once the pool has been seen this session');
ok(! str_contains((string) file_get_contents('resources/views/admin/settings/activity.blade.php'), 'Nothing older than 7 days'), 'admin copy no longer claims a 7-day ceiling');

echo "== the hide takes a second, then it comes back ==\n";
preg_match('/\.fb-notificationx \{[^}]*transition:([^;]*);/s', $css, $transition);
ok(str_contains($transition[1] ?? '', '1s ease'), 'hide transition is 1s ('.trim($transition[1] ?? 'none').')');
ok(str_contains($js, 'const reappearMs = Math.max(0, Math.min(120, Number(options.interval ?? 1))) * 1000'), 'reappear defaults to 1s');
ok(str_contains($js, 'window.setTimeout(showNext, reappearMs)'), 'the next card is queued on that 1s gap');
ok(! str_contains($js, 'gapMs'), 'the old long gap is gone');
ok(str_contains((string) file_get_contents('resources/views/admin/settings/activity.blade.php'), 'Seconds hidden between popups'), 'admin field renamed to match');
ok(str_contains($home, 'live · ') === false, '"last 3 hours" removed from the kicker');

echo "== it draws on every kind of action, not a few posts ==\n";
foreach (['askedThreads', 'answers', 'replies', 'corroborations', 'threadLikes', 'answerLikes', 'questionFollows', 'shares'] as $src) {
    ok(str_contains($source, 'private function '.$src.'('), 'source wired: '.$src);
}
ok(! str_contains($source, 'opened a thread'), 'the old vague question verb is gone');
ok(str_contains($source, "'asked a new question'"), 'asking is its own verb');
ok(str_contains($source, 'self::ASKED_DAYS'), 'asked is bounded');
ok(str_contains($source, 'private const ASKED_DAYS = 30;'), 'asked only describes the last 30 days');
ok(str_contains($source, "->where('q.published_at', '>=', now()->subDays(self::ASKED_DAYS))"), 'asked keys off published_at, not import time');

echo "== the priority topics lead ==\n";
foreach (['carding', 'cards', 'banks', 'crypto', 'method', 'payments'] as $topic) {
    ok(str_contains($source, "'".$topic."'"), 'priority topic listed: '.$topic);
}
ok(str_contains($source, 'private const PRIORITY_RATIO = [2, 1];'), 'two priority cards for every general one');
ok(str_contains($source, 'private const MAX_PER_THREAD = 2;'), 'one busy thread cannot fill the card');
ok(str_contains($source, 'private function rotateActions'), 'the verbs rotate');
ok(str_contains($source, 'private const POOL_FLOOR = 90;') && str_contains($source, 'private const POOL_CEILING = 420;'), 'the pool is bounded wide but finite');

echo "== country is optional, so the one real member still shows ==\n";
ok(str_contains($source, 'leftJoin(\'user_profile_details as p\''), 'actor lookup tolerates a missing profile');
ok(substr_count($source, "whereNotNull('p.country_code')") === 0, 'a saved country is no longer required');
ok(! str_contains($source, 'if (! $country ||'), 'a missing country no longer drops the event');

echo "== every verb carries its own glyph ==\n";
foreach (['asked a new question', 'answered a thread', 'replied in a thread', 'replied to an answer', 'confirmed a thread still works', 'liked a thread', 'liked an answer', 'followed a question', 'shared a thread'] as $verb) {
    ok(str_contains($source, "'".$verb."' => 'bi-"), 'icon mapped: '.$verb);
}
ok(str_contains($home, 'data-activity-icon'), 'the card renders an action glyph');

echo "== sharing is a real, recorded action ==\n";
ok(Schema::hasTable('question_shares'), 'question_shares table exists');
ok(app('router')->has('questions.share'), 'the share route is registered');
ok(str_contains($js_app, 'recordShare'), 'the client posts a share');
ok(str_contains($js_app, '[data-share-channel]'), 'the client watches the share controls');
ok(str_contains($home, 'data-share-record'), 'cards carry the share endpoint');
ok(str_contains($js, 'entry.actionIcon'), 'the glyph follows the event');
ok(str_contains($js, '[data-activity-from]'), 'the "from country" wrapper is optional');

echo "== the seeded engagement is picked up ==\n";
$live = app(App\Services\CommunityActivityFeed::class)->latest(24);
$actions = $live['events']->pluck('action')->unique();
$threads = $live['events']->pluck('threadKey')->unique();
$perThread = $live['events']->groupBy('threadKey')->map->count();
$priority = $live['events']->where('priority', true)->count();
ok($live['events']->count() >= 12, 'the pool is wide ('.$live['events']->count().' cards)');
ok($actions->count() >= 5, 'a real spread of verbs ('.$actions->count().': '.$actions->implode(', ').')');
ok($threads->count() >= 8, 'activity comes from many threads ('.$threads->count().')');
ok(($perThread->max() ?? 0) <= 2, 'no thread repeats more than twice');
ok($priority >= (int) floor($live['events']->count() / 2), 'at least half the cards are priority topics ('.$priority.'/'.$live['events']->count().')');
ok($live['events']->every(fn ($e) => isset($e['key'], $e['url'], $e['action'], $e['actionIcon'], $e['threadKey'])), 'every card carries its full shape');

echo "== admin can steer it ==\n";
ok(str_contains($adminView, 'name="cards"'), 'rotation size is editable');
ok(str_contains($adminView, 'Position on laptops and desktops'), 'admin copy is current');


echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);

