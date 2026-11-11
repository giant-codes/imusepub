<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\QuesviController;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

app('view')->share('errors', new Illuminate\Support\ViewErrorBag);

/** Bind a request, optionally with a named route so request()->routeIs() behaves as it does live. */
$request = function (string $path, ?string $routeName = null): Request {
    $req = Request::create($path, 'GET');
    if ($routeName !== null) {
        $route = new Route(['GET'], $path, static fn () => null);
        $route->name($routeName);
        $route->bind($req);          // sets route parameters, so request()->route('x') works
        $req->setRouteResolver(static fn () => $route);
    }
    app()->instance('request', $req);

    return $req;
};

echo "== guest home page ==\n";
$home = app(QuesviController::class)->index($request('/', 'root'))->getContent();
ok(! str_contains($home, 'q-desktop-links'), 'Topics/Trending nav is gone from the home header');
ok(! str_contains($home, 'dashboard?tab=trending'), 'the Trending header link is gone too');
ok(str_contains($home, 'q-brand-link'), 'brand still in the header');
ok(str_contains($home, 'q-header-actions'), 'header actions still in the header');
ok(str_contains($home, 'q-ask-link'), 'Ask a question stays in the header');
ok(str_contains($home, 'q-header-inner'), 'header shell intact');
ok(str_contains($home, 'q-mobile-menu'), 'narrow-viewport menu still offers navigation');
ok(str_contains($home, 'q-left-rail') && str_contains($home, 'q-topic-chip'), 'the home page still navigates topics via hero chips and the rail');

echo "== signed-in home page ==\n";
$viewer = App\Models\User::find((int) DB::table('users')->orderBy('id')->value('id'));
Auth::login($viewer);
$memberHome = app(QuesviController::class)->index($request('/', 'root'))->getContent();
ok(! str_contains($memberHome, 'q-desktop-links'), 'still gone when a member is signed in (home always uses the guest header)');
ok(str_contains($memberHome, 'q-brand-link'), 'brand still present for a member');
$memberHeader = view('layouts._member-topbar', ['member' => $viewer, 'avatar' => '', 'unreadMessages' => 0])->render();
ok(substr_count($memberHeader, 'data-unread-messages-link') === 1, 'member topbar has one Messages control');
ok(str_contains($memberHeader, 'href="'.app_url('messages').'"') && str_contains($memberHeader, 'aria-label="Messages"'), 'topbar opens the existing Messages destination with the empty accessible label');
$appLayout = file_get_contents(resource_path('views/layouts/app.blade.php'));
$publicLayout = file_get_contents(resource_path('views/layouts/public.blade.php'));
preg_match('#<nav class="sidebar-nav member-primary-nav"[^>]*>(.*?)</nav>#s', $appLayout, $appPrimaryNav);
preg_match('#<nav class="sidebar-nav member-primary-nav"[^>]*>(.*?)</nav>#s', $publicLayout, $publicPrimaryNav);
ok(! str_contains($appPrimaryNav[1] ?? '', 'Messages'), 'Messages is removed from the authenticated sidebar');
ok(! str_contains($publicPrimaryNav[1] ?? '', 'Messages'), 'Messages is removed from the public member drawer');
foreach ([[0, '', true], [1, '1', false], [5, '5', false], [100, '99+', false]] as [$unread, $shown, $hidden]) {
    $header = view('layouts._member-topbar', ['member' => $viewer, 'avatar' => '', 'unreadMessages' => $unread])->render();
    preg_match('#<span class="header-message-badge"[^>]*>(.*?)</span>#s', $header, $badge);
    $stateMatches = $hidden
        ? (bool) preg_match('#<span class="header-message-badge"[^>]*\bhidden\b[^>]*>\s*</span>#s', $header)
        : (($badge[1] ?? null) === $shown && str_contains($header, 'aria-label="'.$unread.' unread messages"'));
    ok($stateMatches, "Messages badge renders {$unread} unread state correctly");
}
Auth::logout();

echo "== header kept on the other guest pages ==\n";
$topics = app(QuesviController::class)->topics($request('/topics', 'topics'))->getContent();
ok(str_contains($topics, 'q-header-search'), 'Topics page keeps the header search');
ok(str_contains($topics, 'role="search"') && str_contains($topics, 'q-header-actions'), 'header search and actions intact');
ok(str_contains($topics, 'header-search'), 'the search field is present and addressable');

$qid = (int) DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->orderByDesc('id')->value('id');
// No route name here: show() redirects to the canonical slug when routeIs('questions.public')
// is true, which would return the redirect body instead of the rendered page.
$req = $request('/q/'.$qid);
$thread = app(QuesviController::class)->show($req, $qid, false)->getContent();
ok(str_contains($thread, 'q-header-search'), 'a thread page keeps the header search');
ok(str_contains($thread, 'q-public-header'), 'thread page renders the guest header');

$policy = app(App\Http\Controllers\PagesController::class)->about($request('/about', 'about'))->getContent();
ok(str_contains($policy, 'q-header-search'), 'publisher pages keep the header search');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
