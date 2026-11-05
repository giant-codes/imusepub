<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__, 2);
putenv('LOCALAPPDATA=C:/Users/kikom/AppData/Local');
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$get = static function (string $slug): array {
    $ctx = stream_context_create(['http' => ['timeout' => 60, 'ignore_errors' => true, 'header' => "User-Agent: Googlebot/2.1\r\n"]]);
    $html = (string) @file_get_contents('http://localhost/darkquora/'.$slug, false, $ctx);
    return [$html, $http_response_header[0] ?? ''];
};

$normal = DB::selectOne('SELECT q.slug, q.body FROM questions q WHERE q.hidden_at IS NULL AND q.published_at IS NOT NULL AND (SELECT COUNT(*) FROM answers a WHERE a.question_id=q.id AND a.hidden_at IS NULL) > 4 ORDER BY q.id LIMIT 1');
$zero = DB::selectOne('SELECT q.slug FROM questions q WHERE q.hidden_at IS NULL AND q.published_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM answers a WHERE a.question_id=q.id AND a.hidden_at IS NULL) ORDER BY q.id LIMIT 1');

foreach ([['answered', $normal->slug], ['zero-answer', $zero->slug]] as [$kind, $slug]) {
    [$html, $status] = $get($slug);
    echo '==== '.$kind.' '.$status.' len='.strlen($html).PHP_EOL;
    echo '  historical_source_date hits: '.substr_count($html, 'historical_source_date').PHP_EOL;
    echo '  Asked rendered: '.(preg_match('/Asked <time/', $html) ? 'yes' : 'NO').PHP_EOL;
    echo '  Last checked rendered: '.(str_contains($html, 'Last checked') ? 'yes' : 'no').PHP_EOL;
    echo '  QAPage: '.(str_contains($html, '"QAPage"') ? 'yes' : 'no').' · DiscussionForumPosting: '.(str_contains($html, 'DiscussionForumPosting') ? 'yes' : 'no').PHP_EOL;
    if (preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $mm)) {
        $ld = null;
        foreach ($mm[1] as $chunk) {
            $cand = json_decode($chunk, true);
            if (isset($cand['@type']) && in_array($cand['@type'], ['QAPage', 'DiscussionForumPosting'], true)) { $ld = $cand; break; }
        }
        if ($ld === null) { echo '  NO thread-level structured data'.PHP_EOL; continue; }
        $type = $ld['@type'] ?? '?';
        echo '  ld type: '.$type.PHP_EOL;
        $node = $ld['mainEntity'] ?? $ld;
        echo '  text starts: "'.substr((string) ($node['text'] ?? ''), 0, 60).'"'.PHP_EOL;
        echo '  text === title? '.(((string) ($node['text'] ?? '')) === (string) ($node['name'] ?? '')) . PHP_EOL;
        echo '  answerCount='.($node['answerCount'] ?? '-').' commentCount='.($node['commentCount'] ?? '-').PHP_EOL;
        echo '  datePublished='.($node['datePublished'] ?? '-').' dateModified='.($node['dateModified'] ?? '-').PHP_EOL;
        $persons = 0; $noUrl = 0;
        $walk = static function ($v) use (&$walk, &$persons, &$noUrl) {
            if (is_array($v)) { foreach ($v as $k => $x) { if ($k === '@type' && $x === 'Person') { $persons++; } $walk($x); } }
        };
        $walk($ld);
        $json = json_encode($ld);
        $noUrl = substr_count($json, '"@type":"Person"') - substr_count($json, '"url"');
        echo '  Person nodes: '.substr_count($json, '"@type":"Person"').' · Person-without-url heuristic: '.($noUrl > 0 ? $noUrl.' more Person than url' : 'ok').PHP_EOL;
    }
    $bodyFirst = trim(mb_substr(strip_tags((string) ($normal->body ?? '')), 0, 40));
    echo '  body text present in ld: '.(str_contains($html, json_encode($bodyFirst) ? substr(json_encode($bodyFirst), 1, 30) : 'zzz') ? 'yes' : 'n/a').PHP_EOL;
}
echo 'sitemap has zero-answer slug: ';
$sm = (string) @file_get_contents('http://localhost/darkquora/sitemap-main.xml');
echo (str_contains($sm, '/'.$zero->slug.'<') ? 'yes' : 'NO').PHP_EOL;
