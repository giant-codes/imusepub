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

$titles = [];
foreach (file($root.'/tools/data/hova-specs.txt') ?: [] as $l) {
    $l = trim($l);
    if ($l === '' || $l[0] === '#') { continue; }
    $titles[] = explode('|', $l)[1];
}
foreach (DB::table('questions')->whereIn('title', $titles)->orderBy('id')->limit(8)->get(['id', 'title', 'slug']) as $q) {
    printf("#%d slug=%s | expected=%s\n", $q->id, var_export($q->slug, true), Str::slug($q->title));
}
