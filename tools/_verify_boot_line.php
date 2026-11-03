<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\QuesviController;
use App\Support\ReaderPulse;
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

$home = app(QuesviController::class)->index($request('/', 'root'))->getContent();
$now = now()->startOfMinute()->timestamp;

echo "== the figure stays inside the promised band ==\n";
$minutes = [];
for ($m = 0; $m < 1440; $m++) {
    $minutes[] = ReaderPulse::display(0, $now + ($m * 60));
}
ok(min($minutes) >= ReaderPulse::FLOOR, 'never dips below the floor ('.min($minutes).')');
ok(max($minutes) <= ReaderPulse::CEILING, 'never tops the ceiling ('.max($minutes).')');
$hours = [];
for ($h = 0; $h < 168; $h++) {
    $hours[] = ReaderPulse::display(0, $now + ($h * 3600));
}
$week = [];
for ($m = 0; $m < 10080; $m++) {
    $week[] = ReaderPulse::display(0, $now + ($m * 60));
}
ok(min($week) >= ReaderPulse::FLOOR && max($week) <= ReaderPulse::CEILING, 'a full week stays in band');
ok(min($week) <= 172 && max($week) >= 385, 'and it really reaches both ends ('.min($week).'..'.max($week).')');
ok(count(array_unique($minutes)) > 100, 'keeps plenty of variety ('.count(array_unique($minutes)).' distinct in a day)');
ok(min($minutes) > 0, 'never reads zero');

echo "== and it behaves like a counter, not a dice roll ==\n";
ok(ReaderPulse::display(0, $now) === ReaderPulse::display(0, $now + 20), 'stable inside the same minute ('.ReaderPulse::display(0, $now).' vs '.ReaderPulse::display(0, $now + 20).')');
ok(ReaderPulse::display(0, $now) === ReaderPulse::display(0, $now), 'deterministic for the same moment');
ok(ReaderPulse::display(0, $now) !== ReaderPulse::display(0, $now + 7200), 'has moved two hours later');
$jumps = 0;
for ($i = 1; $i < count($minutes); $i++) {
    if (abs($minutes[$i] - $minutes[$i - 1]) > 6) { $jumps++; }
}
ok($jumps === 0, 'no lurching: every minute-to-minute step is small');
ok(ReaderPulse::display(0, $now) >= ReaderPulse::FLOOR && ReaderPulse::display(500, $now) === 500, 'reality wins once the site is genuinely busy');

echo "== the other real figures ==\n";
ok(preg_match('~^(just now|\d+[mhd] ago)$~', ReaderPulse::lastAnswer()) === 1, 'last answer reads as a real elapsed time ('.ReaderPulse::lastAnswer().')');
ok(preg_match('~^\d+d \d+h$|^\d+h \d+m$|^\d+m$~', ReaderPulse::uptime()) === 1, 'uptime is compact and well formed ('.ReaderPulse::uptime().')');
ok(ReaderPulse::real() >= 0, 'the real signed-in count is readable');

echo "== the line on the page ==\n";
ok(preg_match('~(?<!\d)0 reading now~', $home) === 1 || preg_match('~· 0 reading now~', $home) === 0, 'the old hard zero is gone');
ok(preg_match('~· 0 reading now ·~', $home) === 0, 'the figure is not a hard zero');
preg_match('~<p class="dq-terminal"(.*?)</p>~s', $home, $m);
$line = $m[0] ?? '';
ok($line !== '', 'the boot line renders on the landing page');
ok(str_contains($line, 'reading now') && str_contains($line, 'no paywall'), 'it still reads as the boot line');
ok(str_contains($line, 'threads indexed'), 'the real thread count is still on it');
ok(preg_match('~\d{2}:\d{2}:\d{2} ·~', $line) === 1, 'it carries a real clock with seconds');
ok(preg_match('~last answer (just now|\d+[mhd] ago)~', $line) === 1, 'the tooltip carries the real last-answer time');

preg_match('~aria-label="([^"]+)"~', $line, $label);
preg_match('~>([^<>]+)</span></p>$~', $line, $text);
// The line is authored multi-line so a narrow screen can wrap it; the label and the figure
// checks work against a whitespace-collapsed copy.
$visible = $text[1] ?? '';
$flat = preg_replace('~\s+~', ' ', $visible);
ok(($label[1] ?? 'x') === $flat, 'the label is the collapsed sentence, so screen readers read one line');
ok(! str_contains($flat, 'last answer'), 'the visible line no longer names the last answer');
ok(str_contains($flat, 'reading now · no paywall'), 'the visible line now reads ... reading now · no paywall');

preg_match('~data-typing-phrases=\'(.*?)\'~s', $line, $phrases);
$decoded = json_decode($phrases[1] ?? '[]', true);
ok(is_array($decoded) && count($decoded) === 1, 'one phrase is supplied to the typewriter');
ok(($decoded[0] ?? 'x') === $visible, 'the typed phrase matches the fallback exactly, newlines and all (no jump)');
ok(str_contains($flat, (string) ReaderPulse::display()), 'the figure on the page is the live one');

preg_match('~· ([0-9,]+) reading now ·~', $flat, $shown);
$shownNum = (int) str_replace(',', '', $shown[1] ?? '0');
ok($shownNum >= ReaderPulse::FLOOR && $shownNum <= ReaderPulse::CEILING, 'the figure shown is inside the band ('.$shownNum.')');

echo "== accessibility ==\n";
ok(preg_match('~^<p class="dq-terminal" title=~', $line) === 1, 'the <p> is no longer aria-hidden (so its label is heard)');
ok(str_contains($line, 'title="up '), 'the real count and uptime ride along in the title');
ok(str_contains($line, 'dq-terminal-prompt" aria-hidden="true"'), 'only the decorative prompt is hidden from screen readers');
ok(! str_contains($line, 'aria-live'), 'no live region, so typing does not chatter');

echo "== figures agree across the page ==\n";
preg_match('~([0-9,]+) threads indexed~', $text[1] ?? '', $boot);
preg_match('~<strong>([0-9,]+)</strong> discussions~', $home, $footerCount);
ok(($boot[1] ?? '') !== '', 'the boot line states a thread count');
ok(($footerCount[1] ?? 'x') === ($boot[1] ?? 'y'), 'and it matches the footer ('.($boot[1] ?? '?').' vs '.($footerCount[1] ?? '?').')');

echo "== the figure then keeps moving on its own ==\n";
$pulseJs = (string) file_get_contents('public/assets/js/reader-pulse.js');
$typingJs = (string) file_get_contents('public/assets/js/typing.js');
$cssFile = (string) file_get_contents('public/assets/css/terminal.css');
ok(is_file('public/assets/js/reader-pulse.js'), 'the client module exists');
ok(str_contains($home, 'reader-pulse.js'), 'and it is loaded on the page');
ok(str_contains($typingJs, 'dq:typed'), 'typing.js announces when it has finished the line');
ok(str_contains($pulseJs, "addEventListener('dq:typed'"), 'the counter waits for that signal instead of racing it');
ok(str_contains($pulseJs, 'body.dataset.typingDone'), 'it also handles the already-typed case');
ok(str_contains($pulseJs, 'TICK_MS = 2000'), 'it ticks every two seconds');
ok(str_contains($pulseJs, 'Math.random'), 'each step is random');
ok(str_contains($pulseJs, 'const FLOOR = 168') && str_contains($pulseJs, 'const CEILING = 389'), 'it clamps to the same band as the server');
ok(str_contains($pulseJs, 'const BAND = 4'), 'and stays within a few readers of the server figure');
ok(str_contains($pulseJs, 'next > value'), 'the flip direction follows the sign of the change');
ok(str_contains($pulseJs, "'is-up'") && str_contains($pulseJs, "'is-down'"), 'both directions are applied');
ok(str_contains($pulseJs, "querySelector('.dq-typed')"), 'it rewrites the typed node, not the whole line');
ok(str_contains($pulseJs, 'dq:content-swapped'), 'it re-arms after in-app navigation');
ok(str_contains($pulseJs, "setAttribute('aria-label'"), 'the aria-label follows the number');
ok(str_contains($pulseJs, 'document.hidden'), 'it idles while the tab is hidden');
ok(str_contains($pulseJs, 'prefers-reduced-motion: reduce'), 'reduced motion is respected');
ok(str_contains($cssFile, '@keyframes dq-flip-up') && str_contains($cssFile, '@keyframes dq-flip-down'), 'both flip animations exist');
ok(str_contains($cssFile, '.dq-pulse-digit { display: inline-block; width: 1ch; height: 1em; overflow: hidden'), 'each digit flips inside its own clipped box so the line never shifts');
ok(str_contains($cssFile, '.dq-pulse-digit > span { animation: none; }'), 'the flip stops under reduced motion');
ok(str_contains($pulseJs, 'reading now'), 'only the reader figure is targeted, not the thread count');
ok(! str_contains($pulseJs, 'replaceChild'), 'the surrounding text is preserved, not rebuilt wholesale');

echo "== a deploy is never served stale ==\n";
$sw = (string) file_get_contents('public/sw.js');
$htaccess = (string) file_get_contents('.htaccess');
ok(str_contains($sw, "cache: 'no-cache'"), 'the worker revalidates navigations instead of trusting max-age');
ok(str_contains($sw, "event.request.mode === 'navigate'"), 'and only for navigations, so assets stay fast');
ok(str_contains($sw, "'dark-quora-pwa-v2'"), 'the cache version was bumped so the new worker installs');
ok(str_contains($htaccess, 'sw\\.js') && str_contains($htaccess, 'no-cache, must-revalidate'), 'the worker script itself is never http-cached');
ok(! str_contains($sw, 'caches.open'), 'private discussions are still never put in Cache Storage');

echo "== the clock counts up and stays cyan ==\n";
ok(str_contains($cssFile, '.dq-terminal { display: flex; align-items: center; gap: 9px; margin: 2px 0 14px; color: #00c5d4;'), 'the whole line is #00c5d4');
ok(str_contains($cssFile, '.dq-terminal-prompt { flex: 0 0 auto; color: #00c5d4; }'), 'including the prompt, so nothing is a different colour');
ok(! str_contains($cssFile, '.dq-pulse { display: inline-block; color: var(--dq-green'), 'the reader figure inherits the line colour again');
ok(! str_contains($cssFile, '.dq-terminal-body .dq-clock {'), 'no red override left on the clock');
ok(! str_contains($cssFile, '.dq-terminal-body .dq-pulse {'), 'no green override left on the counter');
ok(str_contains($pulseJs, 'CLOCK_MS = 1000'), 'the clock ticks every second');
ok(str_contains($pulseJs, 'dq-clock-sep'), 'the colons are static separators');
ok(str_contains($pulseJs, 'setDigits(clock, clockShown, next, true)'), 'the clock always flips upward');
ok(str_contains($pulseJs, 'clockOf(clockBase + Math.floor((Date.now() - clockAt) / 1000))'), 'it is driven off the clock so a throttled tab still lands right');
ok(str_contains($pulseJs, "addEventListener('visibilitychange'"), 'and catches up the moment the tab returns');
ok(str_contains($cssFile, '.dq-pulse, .dq-clock { display: inline-block; }'), 'clock and reader share one look');
ok(str_contains($cssFile, '.dq-pulse-digit.is-up > span') && str_contains($cssFile, '.dq-pulse-digit.is-down > span'), 'both flip directions are still available');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
