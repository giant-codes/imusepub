<?php
/**
 * Sanitizer idempotency probe.
 *
 * Runs `sanitizeHtml` twice over a spread of real bodies (guides, answers, replies) plus the
 * awkward payloads, and reports whether the second pass changed anything. If it does change,
 * a bulk re-run of `seo:sanitize-replies` would keep rewriting rows on every pass.
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$svc = $app->make(App\Services\MediaService::class);

$cases = [];

// Broad sample: markup-bearing rows are the interesting ones, but take plain rows too so the
// "nothing to strip" short-circuit is covered as well.
foreach (DB::table('answers')->whereNotNull('body')->inRandomOrder()->limit(300)->pluck('body', 'id') as $id => $body) {
    $cases['answer#'.$id] = $body;
}
foreach (DB::table('answer_comments')->whereNotNull('body')->inRandomOrder()->limit(300)->pluck('body', 'id') as $id => $body) {
    $cases['reply#'.$id] = $body;
}
foreach (DB::table('answers')->whereRaw('body LIKE ?', ['%<%'])->inRandomOrder()->limit(100)->pluck('body', 'id') as $id => $body) {
    $cases['lt-answer#'.$id] = $body;
}
foreach (DB::table('answer_comments')->whereRaw('body LIKE ?', ['%<%'])->inRandomOrder()->limit(100)->pluck('body', 'id') as $id => $body) {
    $cases['lt-reply#'.$id] = $body;
}
foreach (DB::table('guides')->pluck('body', 'slug') as $slug => $body) {
    $cases['guide:'.$slug] = $body;
}

$cases['prose-lt'] = 'profit < 5% and margin > 20%';
$cases['prose-lt2'] = 'if a<b then return';
$cases['prose-3'] = '<3 this project';
$cases['ampersand'] = 'R&D budget, 50% off & saved';
$cases['script-literal'] = 'literal text <script>alert(1)</script> written as prose';
$cases['nested'] = '<p class="q-todo">see <strong>this</strong> <em>now</em> <span class="x">and</span></p>';
$cases['table'] = '<table class="t"><thead><tr><th>a</th></tr></thead><tbody><tr><td class="c">b</td></tr></tbody></table>';
$cases['attrs'] = '<a href="https://example.com" onclick="x()" class="y z" data-x="1">link</a>';
$cases['entities'] = 'already &amp; encoded &lt;tag&gt; text';

$changed = [];
$total = 0;

foreach ($cases as $label => $body) {
    $total++;
    $once = $svc->sanitizeHtml($body);
    $twice = $svc->sanitizeHtml($once);
    if ($once !== $twice) {
        $changed[$label] = ['once' => $once, 'twice' => $twice];
    }
}

echo 'cases: '.$total.'  changed on second pass: '.count($changed).PHP_EOL;

foreach ($changed as $label => $pair) {
    echo PHP_EOL.'DIFF '.$label.PHP_EOL;
    echo '  once : '.substr($pair['once'], 0, 220).PHP_EOL;
    echo '  twice: '.substr($pair['twice'], 0, 220).PHP_EOL;
}

echo PHP_EOL.(count($changed) === 0 ? 'IDEMPOTENT' : 'NOT IDEMPOTENT').PHP_EOL;
