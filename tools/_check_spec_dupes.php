<?php

declare(strict_types=1);

/** Report spec titles whose slug already exists as a question. Usage: php tools/_check_spec_dupes.php <spec>. */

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

$spec = $argv[1] ?? ($root.'/tools/data/cardinghub-specs.txt');
$exist = [];
foreach (DB::table('questions')->select('slug')->cursor() as $r) {
    $exist[(string) $r->slug] = true;
}
$clash = 0;
$total = 0;
foreach (file($spec) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#') {
        continue;
    }
    $f = explode('|', $line);
    $total++;
    if (isset($exist[Str::slug($f[1])])) {
        $clash++;
        echo 'CLASH: ', $f[1], PHP_EOL;
    }
}
echo "spec=$total clashes=$clash", PHP_EOL;
