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
$request = function (string $path, ?string $routeName = null, array $query = []): Request {
    $req = Request::create($path, 'GET', $query);
    if ($routeName !== null) {
        $route = new Route(['GET'], $path, static fn () => null);
        $route->name($routeName);
        $route->bind($req);
        $req->setRouteResolver(static fn () => $route);
    }
    app()->instance('request', $req);

    return $req;
};

echo "== the swap hook exists (typing would die after one in-app nav without it) ==\n";
$nav = (string) file_get_contents('public/assets/js/instant-navigation.js');
ok(str_contains($nav, "dispatchEvent(new CustomEvent('dq:content-swapped'))"), 'instant-navigation dispatches dq:content-swapped');
ok(str_contains($nav, 'currentContent.innerHTML = nextContent.innerHTML;'), 'partial swap still happens for signed-in members');

echo "== typing module ==\n";
$js = (string) file_get_contents('public/assets/js/typing.js');
ok(is_file('public/assets/js/typing.js'), 'typing.js exists');
ok(str_contains($js, "'use strict'"), 'strict IIFE, matching the other modules');
ok(str_contains($js, "matchMedia('(prefers-reduced-motion: reduce)')"), 'respects reduced motion');
ok(str_contains($js, "addEventListener('dq:content-swapped'"), 're-arms after a content swap');
ok(str_contains($js, 'document.fonts.ready'), 'waits for the font swap so the caret does not jump');
ok(str_contains($js, "caret.setAttribute('aria-hidden', 'true')"), 'caret is hidden from screen readers');
ok(str_contains($js, 'data-typing-mode') && str_contains($js, 'placeholder'), 'supports placeholder mode');
ok(! str_contains($js, 'aria-live'), 'no aria-live (would announce every keystroke)');

echo "== landing page atmosphere ==\n";
$home = app(QuesviController::class)->index($request('/', 'root'))->getContent();
ok(str_contains($home, 'class="dq-crt"'), 'CRT scanline overlay rendered');
ok(str_contains($home, 'archive:~$'), 'terminal prompt rendered');
ok(str_contains($home, 'class="dq-ticker"') && str_contains($home, 'dq-ticker-set'), 'live ticker rendered');
ok(substr_count($home, 'dq-ticker-set') === 2, 'ticker track duplicated so the marquee loops seamlessly');
ok(str_contains($home, 'threads indexed'), 'terminal line carries live counters');
ok(str_contains($home, 'reading now'), 'terminal line carries the readers-online pulse');
ok(str_contains($home, 'typing.js') && str_contains($home, 'terminal.css') && str_contains($home, 'atmosphere.js'), 'assets are linked');

echo "== SEO: the static phrase stays in the HTML ==\n";
ok(preg_match('#<em data-typing[^>]*>Security with context\.</em>#', $home) === 1, 'hero strapline is in the markup before JS runs');
preg_match("#data-typing-phrases='(\[.*?\])'#", $home, $phrases);
$heroPhrases = json_decode($phrases[1] ?? '[]', true);
ok(is_array($heroPhrases) && count($heroPhrases) >= 2, 'hero phrases are valid JSON ('.count((array) $heroPhrases).' items)');
ok(($heroPhrases[0] ?? '') === 'Security with context.', 'first hero phrase matches the static fallback');

preg_match('#<input[^>]*id="question-search"[^>]*>#', $home, $inputTag);
$tag = $inputTag[0] ?? '';
preg_match('#placeholder="([^"]*)"#', $tag, $ph);
preg_match("#data-typing-phrases='(\[.*?\])'#", $tag, $ip);
$phrasesJson = json_decode(html_entity_decode($ip[1] ?? '[]'), true);
ok(is_array($phrasesJson) && count($phrasesJson) >= 3, 'placeholder phrases are valid JSON ('.count((array) $phrasesJson).' items)');
ok(($phrasesJson[0] ?? '') === html_entity_decode($ph[1] ?? ''), 'first placeholder phrase matches the rendered attribute (no first-frame jump)');
ok(str_contains($tag, 'data-typing-mode="placeholder"'), 'search input is in placeholder mode');
ok(substr_count($home, '<h1') === 1, 'still exactly one H1');

echo "== quiet filter is no longer a dead tab ==\n";
$quiet = app(QuesviController::class)->index($request('/', null, ['sort' => 'unanswered']))->getContent();
ok(substr_count($quiet, 'q-question-card') > 3, 'quiet feed returns threads ('.substr_count($quiet, 'q-question-card').' cards)');
ok(! str_contains($quiet, 'No discussions yet'), 'quiet feed is not the empty state');
ok(str_contains($quiet, '>Quiet</a>'), 'tab is labelled honestly');

echo "== thread page recirculation ==\n";
$busyId = (int) DB::table('questions as q')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
    ->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id) > 5')->orderByDesc('q.rank_score')->value('q.id');
$busy = app(QuesviController::class)->show($request('/q/'.$busyId), $busyId, false)->getContent();
ok(str_contains($busy, 'q-read-next') && str_contains($busy, 'Read next'), 'read-next block after the answers');
ok(substr_count($busy, 'q-related-list') >= 2, 'read-next reuses q-related-list so it is prefetched on hover');
ok(str_contains($busy, 'Gone quiet'), 'quiet nudge in the aside');
ok(str_contains($busy, 'dq-progress') && ! str_contains($busy, 'dq-to-top'), 'progress bar without jump control on a long thread');
ok(str_contains($busy, 'sort=unanswered'), 'nudge links into the quiet filter');

echo "== detail polish ==\n";
$cssFile = (string) file_get_contents('public/assets/css/terminal.css');
preg_match('/\.dq-caret \{([^}]*)\}/', $cssFile, $caret);
ok(str_contains($caret[1] ?? '', 'width: .34em') && str_contains($caret[1] ?? '', 'height: .78em'), 'caret is smaller than before (.34em x .78em, was .48 x .92)');
ok(str_contains($cssFile, '.dq-ticker-label i { font-size: 11px'), 'signal icon is bigger (11px, was 6px)');
ok(str_contains($cssFile, 'animation: dq-signal'), 'signal icon animates');
$signalWindow = substr($cssFile, (int) strpos($cssFile, '@keyframes dq-signal'), 220);
ok(str_contains($signalWindow, '#ff4d4d'), 'signal blinks to red');
ok(str_contains($signalWindow, 'var(--dq-green'), 'signal blinks back to green');
ok(str_contains($cssFile, 'dq-ticker-scroll var(--dq-ticker-duration, 34s)'), 'ticker speed follows the item count');

$composer = (string) file_get_contents('resources/views/drafts/form.blade.php');
ok(str_contains($composer, "{{ \$answering ? 'Answer' : 'Ask' }}"), 'composer publish button reads Ask / Answer');
ok(! str_contains($composer, "'Publish '.(\$answering?'answer':'question').' publicly'"), 'old verbose label gone');
$composerJs = (string) file_get_contents('public/assets/js/qa-composer.js');
ok(str_contains($composerJs, "(kind === 'answer' ? 'Answer' : 'Ask')"), 'the JS label swap matches (it rewrites the button on load)');

echo "== analytics hook is off until configured ==\n";
$cfg = config('quesvi.analytics');
ok(($cfg['provider'] ?? '') === 'none', 'defaults to none');
ok(! str_contains($home, 'data-domain') && ! str_contains($home, 'data-website-id'), 'no analytics script until a provider is set');
ok(str_contains((string) file_get_contents('resources/views/pages/privacy.blade.php'), 'cookie-free script'), 'privacy page describes the policy');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);

