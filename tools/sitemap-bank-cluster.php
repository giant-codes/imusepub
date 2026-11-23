<?php

declare(strict_types=1);

/**
 * Appends every new bank-cluster URL to public/sitemap-main.xml with a lastmod of 2026-11-13.
 *
 * The file is hand-maintained, so this only inserts what is missing and never rewrites an
 * existing entry. Idempotent.
 *
 * Usage: C:/xampp/php/php.exe tools/sitemap-bank-cluster.php
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$titles = require __DIR__.'/data/bank-cluster-titles.php';
$base = rtrim((string) config('app.url'), '/');

$urls = [];
foreach (['bank-drops', 'bank-takeover', 'business-banking', 'statements'] as $hub) {
    $urls[] = $base.'/topics/'.$hub;
}
foreach (array_keys($titles) as $slug) {
    $urls[] = $base.'/'.$slug;
}

$path = $root.'/public/sitemap-main.xml';
$xml = (string) file_get_contents($path);
$added = 0;
$nodes = '';
foreach ($urls as $url) {
    if (str_contains($xml, '<loc>'.$url.'</loc>')) {
        continue;
    }
    $nodes .= '<url><loc>'.htmlspecialchars($url, ENT_XML1).'</loc><lastmod>2026-11-13</lastmod></url>';
    $added++;
}

if ($nodes !== '') {
    $xml = str_replace('</urlset>', $nodes.'</urlset>', $xml);
    file_put_contents($path, $xml);
}

printf("sitemap: added %d of %d urls, total locs %d\n", $added, count($urls), substr_count($xml, '<loc>'));
