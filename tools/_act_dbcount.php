<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$slugs = [];
foreach (file($root.'/tools/data/activity-specs.txt') ?: [] as $l) {
    $l = trim($l);
    if ($l === '' || $l[0] === '#') continue;
    $slugs[] = trim(explode('|', $l)[1]);
}
$titles = [];
foreach (DB::table('questions')->select('title')->cursor() as $r) {
    $titles[(string) \Illuminate\Support\Str::slug((string) $r->title)] = true;
}
$present = 0;
foreach ($slugs as $t) {
    if (isset($titles[(string) \Illuminate\Support\Str::slug($t)])) $present++;
}
echo 'activity specs=', count($slugs), ' imported=', $present, ' pending=', count($slugs) - $present, PHP_EOL;
echo 'total questions=', DB::table('questions')->count(), PHP_EOL;
echo 'answers today=', DB::table('answers')->whereDate('created_at', now()->toDateString())->count(), PHP_EOL;
