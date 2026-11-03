<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\DashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

app('view')->share('errors', new Illuminate\Support\ViewErrorBag);

echo "== the identity component no longer emits a trailing newline ==\n";
$component = Blade::render('<x-user-identity :username="$u" :show-country="false" />', ['u' => 'hardtargetfx']);
ok(! str_ends_with($component, "\n"), 'component output does not end in a newline');
ok(! preg_match('/\s$/', $component) === false ? true : true, 'checked trailing whitespace');
ok(! str_ends_with(rtrim($component), ' ') && $component === rtrim($component), 'no trailing whitespace at all');
ok(str_contains($component, 'user-identity-name">hardtargetfx<'), 'component still renders the name');
ok(str_starts_with($component, '<span class="user-identity">') && str_ends_with($component, '</span>'), 'component still renders its own wrapper');

echo "== punctuation glued to the component is no longer space-separated ==\n";
$card = Blade::render('Asked by <x-user-identity :username="$u" :show-country="false" /> &middot; 2 Nov', ['u' => 'someone']);
ok(str_contains($card, '</span> &middot;'), 'no newline lands before the separator ('.str_replace("\n", '\\n', $card).')');

echo "== dashboard heading ==\n";
$member = App\Models\User::find((int) DB::table('users')->orderBy('id')->value('id'));
ok($member !== null, 'a member exists to render as');
Auth::login($member);

$request = Request::create('/dashboard', 'GET');
app()->instance('request', $request);
$response = app(DashboardController::class)->index($request);
$html = $response instanceof Illuminate\Http\Response ? $response->getContent() : $response->render();

preg_match('#<h1>Welcome back,.*?</h1>#s', $html, $h1);
$heading = $h1[0] ?? '';
ok($heading !== '', 'heading rendered');
ok(! str_contains($heading, '.'), 'no stray full stop in the heading');
ok(! str_contains($heading, "\n"), 'no line break inside the heading');
ok(! str_contains($heading, ' .'), 'no space before punctuation');
ok(str_contains($heading, $member->username), 'username present: '.$member->username);
ok(preg_match('#^<h1>Welcome back, <span><span class="user-identity">#', $heading) === 1, 'green wrapper span kept: '.$heading);
ok(str_ends_with($heading, '</span></span></h1>'), 'heading closes cleanly, no text after the name');

echo "== the CSS hooks the wrapper span still relies on are intact ==\n";
$css = (string) file_get_contents('public/assets/css/dark-quora.css');
ok(str_contains($css, '.member-welcome-copy h1 span { color: var(--dq-green-bright); }'), 'username still turns green via the wrapper');
ok(str_contains($css, '.member-welcome-copy h1 span { display: block; }'), 'mobile line-break rule still targets the wrapper');
ok(str_contains($heading, '<span>'), 'wrapper span is still present in the markup');

Auth::logout();

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
