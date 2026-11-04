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

$spec = $root.'/tools/data/cardingsecrets-remaining-specs.txt';
$exist = [];
foreach (DB::table('questions')->select('slug')->cursor() as $r) {
    $exist[(string) $r->slug] = true;
}
foreach (file($spec) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#') {
        continue;
    }
    $f = explode('|', $line);
    $s = Str::slug($f[1]);
    if (isset($exist[$s])) {
        echo 'CLASH: ', $f[1], '  [slug ', $s, ']', PHP_EOL;
    }
}
echo 'checked', PHP_EOL;
