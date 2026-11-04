<?php

declare(strict_types=1);

/** Check cardingsecrets spec titles/slugs against the existing questions table. */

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

$spec = $root.'/tools/data/cardingsecrets-specs.txt';
$titles = [];
$slugs = [];
foreach (file($spec) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#') {
        continue;
    }
    $f = explode('|', $line);
    $titles[Str::slug($f[1])] = $f[1];
    $slugs[$f[0]] = true;
}

$existTitles = [];
foreach (DB::table('questions')->select('slug')->cursor() as $row) {
    if ($row->slug !== null) {
        $existTitles[(string) $row->slug] = true;
    }
}
$existSlugs = [];
foreach (DB::table('questions')->select('slug')->cursor() as $row) {
    $existSlugs[(string) $row->slug] = true;
}

$titleClash = array_intersect_key($titles, $existTitles);
$slugClash = array_intersect_key($slugs, $existSlugs);
echo 'spec titles=', count($titles), ' title clashes=', count($titleClash), ' slug clashes=', count($slugClash), PHP_EOL;
foreach (array_slice($titleClash, 0, 10, true) as $s => $t) {
    echo '  TITLE: ', $t, ' [', $s, ']', PHP_EOL;
}
