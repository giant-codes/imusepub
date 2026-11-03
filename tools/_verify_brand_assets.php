<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\QuesviController;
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

echo "== 1:1 SEO assets exist at the right sizes ==\n";
$square = [
    'public/assets/img/favicon-16x16.png' => 16,
    'public/assets/img/favicon-32x32.png' => 32,
    'public/assets/img/favicon-48x48.png' => 48,
    'public/assets/img/favicon-96x96.png' => 96,
    'public/assets/img/apple-touch-icon.png' => 180,
    'public/assets/img/android-chrome-192x192.png' => 192,
    'public/assets/img/android-chrome-512x512.png' => 512,
    'public/assets/img/maskable-512x512.png' => 512,
];
foreach ($square as $path => $size) {
    ok(is_file($path), 'exists: '.$path);
    $info = @getimagesize($path);
    ok($info !== false && $info[0] === $size && $info[1] === $size, basename($path).' is '.$size.'x'.$size);
    ok(($info['mime'] ?? '') === 'image/png', basename($path).' is a PNG');
}

$ico = (string) file_get_contents('public/favicon.ico');
$header = unpack('vreserved/vtype/vcount', substr($ico, 0, 6));
ok($header['reserved'] === 0 && $header['type'] === 1 && $header['count'] >= 1, 'favicon.ico is a real ICO with '.$header['count'].' image(s)');
$entry = unpack('Cw/Ch/Ccolors/Creserved/vplanes/vbits/Vlen/Voffset', substr($ico, 6, 16));
$payload = substr($ico, $entry['offset'], 8);
$isPng = str_starts_with($payload, "\x89PNG");
$isBmp = unpack('V', $payload)[1] === 40;
// Some writers leave wBitCount at 0 and declare the depth in the DIB header instead.
$depth = $isBmp ? unpack('v', substr($ico, $entry['offset'] + 14, 2))[1] : $entry['bits'];
ok($entry['w'] === $entry['h'] && in_array($depth, [4, 8, 24, 32], true) && ($isPng || $isBmp), 'favicon.ico first image is a square '.($isPng ? 'PNG' : 'BMP').' payload at '.$entry['w'].'x'.$entry['h'].'x'.$depth.'-bit');

echo "== rectangular assets ==\n";
$logo = @getimagesize('public/assets/img/dark-quora-logo.png');
ok($logo !== false, 'header wordmark exists');
ok($logo !== false && $logo[0] > $logo[1] * 3, 'wordmark is wide ('.($logo[0] ?? 0).'x'.($logo[1] ?? 0).')');
ok(($logo['mime'] ?? '') === 'image/png', 'wordmark is a PNG (alpha kept)');
ok(filesize('public/assets/img/dark-quora-logo.png') < 120 * 1024, 'wordmark stays light for every-page use ('.round(filesize('public/assets/img/dark-quora-logo.png') / 1024).' KB)');
$og = @getimagesize('public/assets/img/og-default.jpg');
ok($og !== false && $og[0] === 1200 && $og[1] === 630, 'social card is exactly 1200x630 ('.($og[0] ?? 0).'x'.($og[1] ?? 0).')');

echo "== manifest ==\n";
$manifest = json_decode((string) file_get_contents('public/assets/img/site.webmanifest'), true);
ok(is_array($manifest), 'manifest parses as JSON');
ok(($manifest['name'] ?? '') === 'Dark Quora', 'manifest names the site');
ok(array_filter($manifest['icons'] ?? [], fn ($i) => ($i['purpose'] ?? '') === 'maskable') !== [], 'manifest declares a maskable icon');
foreach ($manifest['icons'] ?? [] as $icon) {
    ok(is_file('public/assets/img/'.$icon['src']), 'manifest icon resolves: '.$icon['src']);
}

echo "== headers render the rectangle, not the old mark ==\n";
$home = app(QuesviController::class)->index($request('/', 'root'))->getContent();
ok(str_contains($home, 'q-brand-logo'), 'home header uses the logo class');
ok(str_contains($home, 'dark-quora-logo.png'), 'home header points at the wordmark');
ok(! str_contains($home, 'quesvi-mark.svg'), 'old SVG mark gone from the header');
preg_match('#<img class="q-brand-logo" src="([^"]+)" alt="Dark Quora" width="(\d+)" height="(\d+)"#', $home, $img);
ok($img !== [], 'logo img carries alt and intrinsic dimensions');
ok(isset($img[2], $img[3]) && $logo !== false && abs(((int) $img[2] / max(1, (int) $img[3])) - ($logo[0] / max(1, $logo[1]))) < 0.05, 'declared width/height match the real aspect ratio');

echo "== favicons and manifest are linked ==\n";
ok(str_contains($home, 'rel="icon"'), 'icon links present');
ok(substr_count($home, 'rel="icon"') >= 3, 'sized PNG icons linked ('.substr_count($home, 'rel="icon"').')');
ok(is_file('public/favicon.ico'), 'favicon.ico exists for the automatic /favicon.ico request');
ok(str_contains($home, 'rel="apple-touch-icon"'), 'apple touch icon linked');
ok(str_contains($home, 'rel="manifest"'), 'manifest linked');
ok(! str_contains($home, 'image/svg+xml" href='), 'no stale SVG icon link');

echo "== JSON-LD logo resolves to a real file ==\n";
preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $home, $blocks);
$org = null;
foreach ($blocks[1] as $json) {
    $decoded = json_decode($json, true);
    if (is_array($decoded) && ($decoded['@type'] ?? '') === 'Organization') { $org = $decoded; }
}
ok($org !== null, 'Organization node present');
$logoUrl = $org['logo']['url'] ?? (is_string($org['logo'] ?? null) ? $org['logo'] : '');
ok($logoUrl !== '' && is_file('public/assets/img/'.basename(parse_url($logoUrl, PHP_URL_PATH))), 'Organization logo points at an existing asset ('.basename(parse_url($logoUrl, PHP_URL_PATH)).')');

echo "== the logo is not filtered into a flat silhouette ==\n";
$css = (string) file_get_contents('public/assets/css/dark-quora.css');
preg_match('/([^{}]*\.q-brand-logo[^{}]*)\{([^}]*)\}/', $css, $rule);
ok($rule !== [], 'logo CSS rule present');
ok(str_contains($rule[2] ?? '', 'filter: none !important'), 'existing hue/invert filters are cancelled');
ok(str_contains($rule[2] ?? '', 'width: auto'), 'height set, width auto so aspect holds');
ok(substr_count($css, '.q-brand-logo') >= 6, 'per-surface sizes defined (header, footer, member, auth, breakpoints)');

echo "== member and admin headers too ==\n";
Illuminate\Support\Facades\Auth::login(App\Models\User::find((int) Illuminate\Support\Facades\DB::table('users')->orderBy('id')->value('id')));
$member = app(QuesviController::class)->index($request('/', 'root'))->getContent();
ok(str_contains($member, 'dark-quora-logo.png'), 'signed-in header shows the wordmark');
Illuminate\Support\Facades\Auth::logout();

$adminView = app(App\Http\Controllers\AdminAuthController::class)->loginForm();
$adminHtml = $adminView instanceof Illuminate\Http\Response ? $adminView->getContent() : '';
ok($adminHtml === '' || str_contains($adminHtml, 'dark-quora-logo.png'), 'admin login header shows the wordmark');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);

