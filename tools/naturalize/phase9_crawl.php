<?php

declare(strict_types=1);

/**
 * PHASE 9 (item 5) — fetch every indexed thread URL and every indexed hub.
 * Asserts 200 + self-canonical apex + no robots block. Reports failures by URL.
 * Read-only. Usage: php tools/naturalize/phase9_crawl.php
 */

$root = dirname(__DIR__, 2);
$out = $root.'/reports/naturalize/phase9-crawl.txt';
$BASE = 'http://localhost/darkquora';

$locs = [];
$main = (string) file_get_contents($root.'/public/sitemap-main.xml');
preg_match_all('#<loc>([^<]+)</loc>#', $main, $m);
foreach ($m[1] as $l) {
    $locs[] = $l;
}
$threads = [];
$hubs = [];
$others = [];
foreach ($locs as $l) {
    $path = str_replace('http://localhost/darkquora', '', $l);
    if (str_starts_with($path, '/topics/')) { $hubs[] = $path; }
    elseif (preg_match('#^/[^/]+$#', $path) && ! in_array($path, ['/', '/about', '/topics', '/people', '/guides', '/contact', '/privacy', '/terms', '/corrections', '/editorial-policy', '/how-verification-works'], true)) { $threads[] = $path; }
    else { $others[] = $path; }
}
$targets = array_merge($threads, $hubs);

$fh = fopen($out, 'wb');
$say = static function (string $l) use ($fh): void { fwrite($fh, $l."\n"); echo $l, PHP_EOL; };
$say('# Phase 9 crawl — '.count($threads).' threads + '.count($hubs).' hubs + '.count($others).' other pages');

$stats = ['ok' => 0, 'not200' => [], 'nocanon' => [], 'notself' => [], 'www' => [], 'noindex' => []];
$concurrency = 12;
$queue = $targets;
$running = [];
$mh = curl_multi_init();

$start = static function (string $path) use ($mh, $BASE): \CurlHandle {
    $ch = curl_init($BASE.$path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_HTTPHEADER => ['User-Agent: Googlebot/2.1'],
    ]);
    curl_multi_add_handle($mh, $ch);

    return $ch;
};
$pathOf = [];
$fill = static function () use (&$queue, &$running, $start, $concurrency, $pathOf): void {
    while (count($running) < $concurrency && $queue !== []) {
        $path = array_shift($queue);
        $ch = $start($path);
        $running[(int) $ch] = [$path, $ch];
    }
};
$fill();

do {
    do { $status = curl_multi_exec($mh, $active); } while ($status === CURLM_CALL_MULTI_PERFORM);
    while ($info = curl_multi_info_read($mh)) {
        $ch = $info['handle'];
        $key = (int) $ch;
        [$path] = $running[$key] ?? ['?', null];
        $body = (string) curl_multi_getcontent($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
        unset($running[$key]);

        if ($code !== 200) { $stats['not200'][] = $path.' => '.$code; }
        else {
            $canon = preg_match('/<link rel="canonical" href="([^"]*)"/', $body, $c) ? $c[1] : '';
            $robots = preg_match('/<meta name="robots" content="([^"]*)"/', $body, $r) ? $r[1] : '';
            if ($canon === '') { $stats['nocanon'][] = $path; }
            else {
                if (str_contains($canon, '//www.')) { $stats['www'][] = $path; }
                if (rtrim($canon, '/') !== rtrim($BASE.$path, '/')) { $stats['notself'][] = $path.' => '.$canon; }
            }
            if (str_contains($robots, 'noindex')) { $stats['noindex'][] = $path.' => '.$robots; }
            $stats['ok']++;
        }
    }
    if ($active || $running !== []) { $fill(); usleep(2000); }
    $fill();
} while ($active > 0 || $running !== []);

curl_multi_close($mh);

$say('');
$say('checked: '.count($targets).' · ok(200): '.$stats['ok']);
foreach (['not200' => 'non-200', 'nocanon' => 'missing canonical', 'notself' => 'canonical not self', 'www' => 'canonical has www', 'noindex' => 'robots noindex'] as $k => $label) {
    $n = count($stats[$k]);
    $say($label.': '.$n);
    foreach (array_slice($stats[$k], 0, 25) as $f) { $say('   '.$f); }
    if ($n > 25) { $say('   … and '.($n - 25).' more'); }
}
fclose($fh);
echo PHP_EOL.'written: '.$out.PHP_EOL;
