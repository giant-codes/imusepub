<?php

declare(strict_types=1);

/** PHASE 9 (item 6) — render 20 representative URLs and report status/canonical/robots/JSON-LD/text. */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$BASE = 'http://localhost/darkquora';
$out = $root.'/reports/naturalize/phase9-dump.txt';

$answered = DB::table('questions')->whereNull('hidden_at')->whereNotNull('published_at')->where('audience', 'public')
    ->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.question_id = questions.id AND a.hidden_at IS NULL) > 0')
    ->orderBy('id')->limit(5)->pluck('slug')->all();
$zero = DB::table('questions')->whereNull('hidden_at')->whereNotNull('published_at')->where('audience', 'public')
    ->whereRaw('(SELECT COUNT(*) FROM answers a WHERE a.question_id = questions.id AND a.hidden_at IS NULL) = 0')
    ->whereRaw('CHAR_LENGTH(TRIM(COALESCE(body,\'\'))) >= 120')->orderBy('id')->limit(3)->pluck('slug')->all();
$hubs = DB::table('topics as t')->whereRaw('(SELECT COUNT(*) FROM question_topics qt JOIN questions q ON q.id = qt.question_id WHERE qt.topic_id = t.id AND q.hidden_at IS NULL AND q.published_at IS NOT NULL AND q.audience = \'public\') >= 20')
    ->orderBy('t.id')->limit(3)->pluck('slug')->all();
$profiles = DB::table('users')->whereNull('merged_into_user_id')->orderBy('id')->limit(3)->pluck('username')->all();
$t1 = DB::table('questions')->whereNull('hidden_at')->whereNotNull('published_at')->where('audience', 'public')->orderBy('id')->value('slug');

$targets = array_merge(
    ['/'],
    array_map(static fn ($s) => '/'.$s, $answered),
    array_map(static fn ($s) => '/'.$s, $zero),
    array_map(static fn ($s) => '/topics/'.$s, $hubs),
    array_map(static fn ($s) => '/user/'.$s, $profiles),
    ['/?page=2', '/topics/'.$hubs[0].'?page=2'],
    ['/sitemap.xml', '/robots.txt', '/search?q=bin'],
);

$fh = fopen($out, 'wb');
$say = static function (string $l) use ($fh): void { fwrite($fh, $l."\n"); echo $l, PHP_EOL; };
$say('# Phase 9 dump — '.count($targets).' URLs, all rendered as a guest with a Googlebot UA');

foreach ($targets as $path) {
    $ch = curl_init($BASE.$path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45, CURLOPT_HTTPHEADER => ['User-Agent: Googlebot/2.1']]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    $say('');
    $say('## '.$path);
    $say('- status: '.$code.' · content-type: '.$ctype);
    if (str_contains($ctype, 'xml')) {
        $say('- locs: '.substr_count($body, '<loc>'));
        continue;
    }
    if (str_contains($ctype, 'text/plain')) {
        $say('- robots.txt present, Sitemap line: '.(preg_match('/^Sitemap:\s*(.+)$/mi', $body, $s) ? $s[1] : 'none'));
        continue;
    }
    $canon = preg_match('/<link rel="canonical" href="([^"]*)"/', $body, $c) ? $c[1] : '(none)';
    $robots = preg_match('/<meta name="robots" content="([^"]*)"/', $body, $r) ? $r[1] : '(none)';
    $say('- canonical: '.$canon);
    $say('- robots: '.$robots);
    preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $body, $mm);
    $types = [];
    $textVsTitle = 'n/a';
    foreach ($mm[1] as $chunk) {
        $ld = json_decode($chunk, true);
        if (! is_array($ld)) { $types[] = 'INVALID JSON'; continue; }
        $types[] = (string) ($ld['@type'] ?? '?');
        $node = $ld['mainEntity'] ?? $ld;
        if (in_array($ld['@type'] ?? '', ['QAPage', 'DiscussionForumPosting'], true)) {
            $text = (string) ($node['text'] ?? '');
            $title = (string) ($node['name'] ?? $node['headline'] ?? '');
            $textVsTitle = $text === $title ? 'text === title (BAD)' : 'text != title (ok)';
        }
    }
    $say('- json-ld types: '.($types === [] ? '(none)' : implode(', ', $types)));
    if ($textVsTitle !== 'n/a') { $say('- Question.text: '.$textVsTitle); }
}
fclose($fh);
