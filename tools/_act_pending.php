<?php

declare(strict_types=1);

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

$existing = [];
foreach (DB::table('questions')->select('title')->cursor() as $row) {
    $existing[(string) Str::slug((string) $row->title)] = true;
}

foreach (['darknet-discussion-specs', 'cardex-specs', 'hacking-specs', 'crypto-specs', 'next-specs', 'carding-specs', 'carding-seo-specs'] as $name) {
    foreach (file($root.'/tools/data/'.$name.'.txt') ?: [] as $raw) {
        $line = trim($raw);
        if ($line === '' || $line[0] === '#') continue;
        [$slug, $title] = explode('|', $line);
        if (! isset($existing[(string) Str::slug($title)])) {
            echo $name, ' :: ', $slug, ' :: ', $title, PHP_EOL;
        }
    }
}
