<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Http\Request;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

app('view')->share('errors', new Illuminate\Support\ViewErrorBag);

// Stylesheet load order mirrors layouts/_head.blade.php.
$sheets = ['app.css', 'dashboard.css', 'responsive.css', 'system.css', 'dark-quora.css', 'seo-links.css', 'footer.css'];
$css = '';
foreach ($sheets as $sheet) {
    $path = public_path('assets/css/'.$sheet);
    if (is_file($path)) { $css .= "\n".file_get_contents($path); }
}

/** Last font-family declaration for selectors matching a fragment. */
function lastFontRule(string $css, string $fragment): ?string
{
    preg_match_all('/([^{}]*)\{([^}]*)\}/', $css, $rules, PREG_SET_ORDER);
    $found = null;
    foreach ($rules as $rule) {
        $selector = trim($rule[1]);
        if (! str_contains($selector, $fragment) || ! str_contains($rule[2], 'font-family')) { continue; }
        if (preg_match('/font-family\s*:\s*([^;]+)/', $rule[2], $decl)) { $found = trim($decl[1]); }
    }

    return $found;
}

echo "== the terminal robot font is gone ==\n";
foreach (['assets/css/app.css', 'assets/css/dark-quora.css', 'assets/css/system.css', 'layouts/_fonts.blade.php', 'layouts/_head.blade.php'] as $file) {
    $body = (string) file_get_contents(is_file(resource_path('views/'.$file)) ? resource_path('views/'.$file) : public_path($file));
    ok(! str_contains($body, 'Share Tech Mono'), $file.' no longer references Share Tech Mono');
}
$fonts = (string) file_get_contents(resource_path('views/layouts/_fonts.blade.php'));
ok(! str_contains($fonts, 'Share+Tech+Mono'), 'Google Fonts request no longer pulls Share Tech Mono');
ok(! str_contains($fonts, 'Inter'), 'Google Fonts request no longer pulls Inter');
ok(str_contains($fonts, 'JetBrains+Mono'), 'the single remaining family is requested');
$literals = 0;
foreach ($sheets as $sheet) {
    $path = public_path('assets/css/'.$sheet);
    if (is_file($path)) { $literals += substr_count((string) file_get_contents($path), 'Inter'); }
}
ok($literals === 0, 'no Inter literal left in any stylesheet ('.$literals.' found)');

echo "== tokens ==\n";
ok(preg_match('/--font-terminal:\s*"JetBrains Mono"/', $css) === 1, '--font-terminal points at JetBrains Mono');
ok(preg_match('/--font-ui:\s*"JetBrains Mono"/', $css) === 1, '--font-ui points at JetBrains Mono (Inter fully retired)');
ok(lastFontRule($css, '--font-mono') === null || str_contains($css, '--font-mono: "JetBrains Mono"'), '--font-mono is still JetBrains Mono');

echo "== rail matches the thread question-title face ==\n";
$rail = lastFontRule($css, '.q-left-rail nav');
ok($rail === 'var(--font-mono)', 'rail nav resolves to var(--font-mono) (got: '.var_export($rail, true).')');
$title = lastFontRule($css, '.q-title');
ok(str_contains((string) $title, 'var(--font-mono)'), 'thread question title (.q-title) uses the same var (got: '.var_export($title, true).')');

echo "== reading copy matches the topic-hub excerpt face ==\n";
foreach (['.q-excerpt', '.q-question-description', 'rich-content', '.q-reply-body', '.q-answer-body'] as $fragment) {
    $rule = lastFontRule($css, $fragment);
    ok($rule !== null && str_contains($rule, 'var(--font-mono)'), $fragment.' resolves to var(--font-mono) (got: '.var_export($rule, true).')');
}
$excerpt = lastFontRule($css, '.q-excerpt');
$answer = lastFontRule($css, '.rich-content');
ok($excerpt === $answer, 'answer copy and hub excerpts land on the identical declaration');
$question = lastFontRule($css, '.q-question-description');
ok($question === $excerpt, 'question text and hub excerpts land on the identical declaration');
ok(str_contains($css, '.q-reply-body') && str_contains($css, '.q-question-description'), 'the contract covers question, answer and reply copy');
ok(str_contains($css, '.q-static-body') && str_contains($css, '.q-footer-inner'), 'policy prose and footer copy are pinned too, so no span renders in another face');
ok(str_contains($css, ':is(p,li,span,div,a,strong,em,blockquote,td,th,small,figcaption)') && str_contains($css, 'var(--font-mono) !important'), 'copy rule is !important, so the h2/span rule cannot hijack it');

echo "== rendered pages ==\n";
$request = Request::create('/', 'GET');
app()->instance('request', $request);
$home = app(App\Http\Controllers\QuesviController::class)->index($request)->getContent();
ok(str_contains($home, 'q-left-rail'), 'home rail rendered');
ok(str_contains($home, 'assets/css/dark-quora.css'), 'stylesheet with the contract is linked');
ok(! str_contains($home, 'Share Tech Mono'), 'no Share Tech Mono anywhere in the rendered home page');

preg_match('#<aside class="q-left-rail q-card">(.*?)</aside>#s', $home, $railHtml);
ok(! str_contains($railHtml[1] ?? '', 'style="font-family'), 'rail carries no inline font override');
ok(preg_match('#<a href="[^"]*/topics/carding"><i class="bi bi-credit-card"#', $railHtml[1] ?? '') === 1, 'rail icons untouched by the font change');

$qid = (int) Illuminate\Support\Facades\DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->orderByDesc('id')->value('id');
$threadRequest = Request::create('/q/'.$qid, 'GET');
app()->instance('request', $threadRequest);
$thread = app(App\Http\Controllers\QuesviController::class)->show($threadRequest, $qid, false)->getContent();
ok(str_contains($thread, 'class="q-title"'), 'thread title rendered');
ok(str_contains($thread, 'q-question-description') || str_contains($thread, 'rich-content'), 'thread reading copy present to receive the mono face');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
