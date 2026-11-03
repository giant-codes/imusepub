<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://localhost/darkquora/', 'GET'));
$kernel->bootstrap();

$queries = 0;
DB::listen(function () use (&$queries) { $queries++; });

function dq_fetch(Kernel $kernel, string $path): ?string
{
    $request = Request::create('http://localhost/darkquora/'.$path, 'GET');
    // Emulate Apache so Symfony strips the /darkquora base and routes match.
    $request->server->set('SCRIPT_NAME', '/darkquora/index.php');
    $request->server->set('SCRIPT_FILENAME', 'C:/xampp/htdocs/darkquora/index.php');
    $response = $kernel->handle($request);
    $status = $response->getStatusCode();
    $content = $response->getContent();
    if ($status !== 200 || ! is_string($content)) {
        $GLOBALS['lastFail'] = $status.' :: '.mb_substr(strip_tags((string) $content), 0, 160);

        return null;
    }

    return $content;
}

function dq_meta(string $html): ?string
{
    return preg_match('/<meta name="description" content="([^"]*)"/', $html, $m) === 1
        ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
}

function dq_title(string $html): ?string
{
    return preg_match('#<title>([^<]*)</title>#', $html, $m) === 1
        ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
}

function dq_slugs(string $sql): array
{
    return array_map(static fn ($r) => (string) (array_values((array) $r)[0]), DB::select($sql));
}

$threads = dq_slugs('SELECT q.slug FROM questions q JOIN question_topics qt ON qt.question_id=q.id WHERE q.hidden_at IS NULL GROUP BY q.id, q.slug ORDER BY RAND() LIMIT 50');
$hubs = dq_slugs('SELECT t.slug FROM topics t JOIN question_topics qt ON qt.topic_id=t.id GROUP BY t.id, t.slug ORDER BY RAND() LIMIT 20');
$profiles = dq_slugs('SELECT u.username FROM users u JOIN questions q ON q.user_id=u.id GROUP BY u.id, u.username ORDER BY RAND() LIMIT 20');
$emptyHubs = dq_slugs('SELECT t.slug FROM topics t WHERE NOT EXISTS (SELECT 1 FROM question_topics qt JOIN questions q ON q.id=qt.question_id WHERE qt.topic_id=t.id AND q.hidden_at IS NULL) ORDER BY RAND() LIMIT 20');

$stats = ['same' => 0, 'dup' => 0, 'under' => 0, 'below' => 0, 'min' => 9999, 'max' => 0, 'ok' => 0, 'fail' => 0];
$seen = [];
$samples = [];
$byKind = ['THREAD' => [], 'HUB' => [], 'EMPTY_HUB' => [], 'PROFILE' => []];

$groups = [
    'THREAD' => array_map(static fn ($s) => $s, $threads),
    'EMPTY_HUB' => array_map(static fn ($s) => 'topics/'.$s, $emptyHubs),
    'HUB' => array_map(static fn ($s) => 'topics/'.$s, $hubs),
    'PROFILE' => array_map(static fn ($s) => 'user/'.$s, $profiles),
];

foreach ($groups as $kind => $paths) {
    foreach ($paths as $path) {
        $html = dq_fetch($kernel, $path);
        if ($html === null) { $stats['fail']++; echo "FAIL  $kind /$path  " . ($GLOBALS['lastFail'] ?? '') . "\n"; continue; }
        $desc = dq_meta($html);
        $title = dq_title($html);
        if ($desc === null) { $stats['fail']++; echo "NO-DESC $kind /$path\n"; continue; }

        $stats['ok']++;
        $len = mb_strlen($desc);
        $stats['min'] = min($stats['min'], $len);
        $stats['max'] = max($stats['max'], $len);
        if ($len > 158) { $stats['below']++; echo "OVER-158 ($len) $kind /$path\n"; }
        if ($len < 100) { $stats['under']++; echo "UNDER-100 ($len) $kind /$path\n"; }

        $bare = $title === null ? '' : preg_replace('/\s*[|·]\s*Dark Quora$/', '', $title);
        if ($bare !== '' && $bare === $desc) { $stats['same']++; echo "SAME-AS-TITLE $kind /$path\n"; }
        if (isset($seen[$desc])) { $stats['dup']++; echo "DUPLICATE $kind /$path  <- " . $seen[$desc] . "\n"; } else { $seen[$desc] = $kind.' /'.$path; }
        $byKind[$kind][] = "/$path\n  $desc";
    }
}

echo "\n--- SCALE REPORT ---\n";
echo 'queries=' . $queries . '  fetched=' . $stats['ok'] . '  failed=' . $stats['fail'] . "\n";
echo 'same-as-title=' . $stats['same'] . '  duplicates=' . $stats['dup'] . '  under-100=' . $stats['under'] . '  over-158=' . $stats['below'] . "\n";
echo 'shortest=' . ($stats['min'] === 9999 ? 0 : $stats['min']) . '  longest=' . $stats['max'] . "\n";
echo 'unique-descriptions=' . count($seen) . "\n";
echo "\nSAMPLES (4 threads / 1 hub / 1 zero-thread hub / 2 profiles):\n";
foreach ([['THREAD', 4], ['HUB', 1], ['EMPTY_HUB', 1], ['PROFILE', 2]] as [$kind, $n]) {
    foreach (array_slice($byKind[$kind] ?? [], 0, $n) as $line) {
        echo "  $kind $line\n\n";
    }
}
