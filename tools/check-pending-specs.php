<?php

/**
 * Report how many authored specs are not yet in the database.
 *
 * Idempotency check for the discussion series: the importer keys on the slug, so a
 * spec whose slug already has a question will be skipped on the next run.
 *
 * Usage: C:/xampp/php/php.exe tools/check-pending-specs.php
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$specs = [];
$duplicates = [];

foreach (['darknet-discussion-specs', 'cardex-specs', 'hacking-specs', 'crypto-specs', 'next-specs', 'carding-specs', 'carding-seo-specs'] as $name) {
    foreach (file($root.'/tools/data/'.$name.'.txt') ?: [] as $raw) {
        $line = trim($raw);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $slug = (string) Str::slug((string) explode('|', $line)[1]);

        if (isset($specs[$slug])) {
            $duplicates[$slug] = true;
        }

        $specs[$slug] = true;
    }
}

$existing = [];
foreach (DB::table('questions')->select('title')->orderBy('id')->cursor() as $row) {
    $existing[(string) Str::slug((string) $row->title)] = true;
}

$pending = array_diff_key($specs, $existing);

echo 'spec slugs: ', count($specs), PHP_EOL;
echo 'in database: ', count(array_intersect_key($specs, $existing)), PHP_EOL;
echo 'duplicate slugs inside the specs: ', count($duplicates), PHP_EOL;
echo 'pending (would import): ', count($pending), PHP_EOL;

if ($pending !== []) {
    echo 'first pending: ', implode(', ', array_slice(array_keys($pending), 0, 8)), PHP_EOL;
}
