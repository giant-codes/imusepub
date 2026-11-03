<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\PagesController;
use App\Http\Controllers\QuesviController;
use App\Services\SitemapBuilder;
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

function renderPage(string $path, string $method): string
{
    $request = Request::create('/'.$path, 'GET');
    app()->instance('request', $request);

    return app(PagesController::class)->{$method}($request)->getContent();
}

$router = app('router')->getRoutes();
ok($router->hasNamedRoute('privacy'), 'privacy route registered');
ok($router->hasNamedRoute('terms'), 'terms route registered');

echo "== footer on a publisher page ==\n";
$html = renderPage('about', 'about');
ok(str_contains($html, 'class="q-footer"'), 'footer renders');
ok(str_contains($html, 'q-footer-disclaimers'), 'disclaimer block present');
ok(str_contains($html, 'Community discussion, not professional advice.'), 'not-advice disclaimer present');
ok(str_contains($html, 'not a guarantee'), 'corroboration disclaimer present');
ok(str_contains($html, 'imported, and we say so'), 'archive disclosure present');
ok(str_contains($html, 'Third-party names and links.'), 'third-party disclaimer present');
ok(str_contains($html, 'Dark-web literacy, privacy, and digital security.'), 'tagline present');

echo "== footer links ==\n";
foreach (['terms' => 'Terms of service', 'privacy' => 'Privacy policy', 'editorial-policy' => 'Editorial policy', 'corrections' => 'Corrections', 'how-verification-works' => 'How member corroboration works', 'contact' => 'Contact', 'sitemap.xml' => 'XML sitemap', 'guides' => 'Guides', 'people' => 'Community members'] as $path => $label) {
    ok(str_contains($html, '/darkquora/'.$path) && str_contains($html, $label), 'footer links to /'.$path);
}
ok(substr_count($html, 'darkquora/privacy') >= 2, 'privacy linked from more than one footer slot');

echo "== structured data ==\n";
preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);
ok(count($matches[1]) >= 2, 'page emits JSON-LD blocks');
$org = null;
$blocks = 0;
foreach ($matches[1] as $json) {
    $decoded = json_decode($json, true);
    $blocks++;
    ok(is_array($decoded), 'JSON-LD block '.$blocks.' parses');
    ok(($decoded['@context'] ?? null) === 'https://schema.org', 'JSON-LD block '.$blocks.' keeps a clean @context key (Blade @@context escape)');
    if (($decoded['@type'] ?? null) === 'Organization') { $org = $decoded; }
}
ok($org !== null, 'Organization node present for entity disambiguation');
ok(($org['@id'] ?? '') === rtrim((string) config('app.url'), '/').'/#organization', 'Organization carries a stable @id');
ok(!empty($org['logo']['url']) && !empty($org['email']), 'Organization has logo and contact email');
ok(($org['publishingPrinciples'] ?? '') !== '', 'Organization declares publishing principles');

echo "== new policy pages ==\n";
$privacy = renderPage('privacy', 'privacy');
ok(str_contains($privacy, '<h1>Privacy policy</h1>'), 'privacy page renders its heading');
ok(str_contains($privacy, 'id="cookies"'), 'privacy page has the #cookies anchor');
ok(str_contains($privacy, 'q-footer'), 'privacy page includes the footer');
ok(!str_contains($privacy, '{{'), 'no unrendered blade markers on privacy');

$terms = renderPage('terms', 'terms');
ok(str_contains($terms, '<h1>Terms of service</h1>'), 'terms page renders its heading');
ok(str_contains($terms, 'id="disclaimer"'), 'terms page has the #disclaimer anchor');
ok(str_contains($terms, 'Limits of liability'), 'terms page carries the liability section');
ok(!str_contains($terms, '{{'), 'no unrendered blade markers on terms');

echo "== sitemap ==\n";
$sitemap = app(SitemapBuilder::class)->main();
ok(str_contains($sitemap, '/privacy'), 'sitemap lists /privacy');
ok(str_contains($sitemap, '/terms'), 'sitemap lists /terms');

echo "== footer on the thread and home surfaces ==\n";
$qid = (int) DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->orderByDesc('id')->value('id');

$threadRequest = Request::create('/q/'.$qid, 'GET');
app()->instance('request', $threadRequest);
$thread = app(QuesviController::class)->show($threadRequest, $qid, false)->getContent();
ok(str_contains($thread, 'class="q-footer"'), 'question thread includes the footer');
ok(str_contains($thread, 'darkquora/privacy') && str_contains($thread, 'darkquora/terms'), 'thread footer links the policies');

preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $thread, $tBlocks);
$clean = 0;
foreach ($tBlocks[1] as $json) {
    $decoded = json_decode($json, true);
    if (is_array($decoded) && ($decoded['@context'] ?? null) === 'https://schema.org') { $clean++; }
}
ok(count($tBlocks[1]) > 0 && $clean === count($tBlocks[1]), 'every thread JSON-LD block has a valid @context ('.$clean.'/'.count($tBlocks[1]).')');

$homeRequest = Request::create('/', 'GET');
app()->instance('request', $homeRequest);
$home = app(QuesviController::class)->index($homeRequest)->getContent();
ok(str_contains($home, 'class="q-footer"'), 'home page includes the footer');
ok(str_contains($home, 'Community discussion, not professional advice.'), 'home footer carries the disclaimers');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
