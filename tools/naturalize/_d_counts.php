<?php

declare(strict_types=1);

/** Print table=count for every base table, sorted (read-only). */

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

$db = DB::getDatabaseName();
$tables = DB::select('SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = ? ORDER BY table_name', [$db, 'BASE TABLE']);
$out = [];
foreach ($tables as $t) {
    $out[] = $t->table_name.'='.DB::table($t->table_name)->count();
}
file_put_contents($root.'/storage/logs/local-counts-now.txt', implode("\n", $out)."\n");
echo count($out).' tables'.PHP_EOL;
