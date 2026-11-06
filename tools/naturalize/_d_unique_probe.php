<?php

declare(strict_types=1);

/** Probe every non-primary UNIQUE index for duplicate-key violations (read-only). */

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
$idx = DB::select(
    'SELECT table_name, index_name, GROUP_CONCAT(column_name ORDER BY seq_in_index) cols '
    .'FROM information_schema.statistics WHERE table_schema = ? AND non_unique = 0 AND index_name <> \'PRIMARY\' '
    .'GROUP BY table_name, index_name ORDER BY table_name, index_name',
    [$db]
);

$bad = 0;
foreach ($idx as $i) {
    $cols = array_map(static fn ($c) => '`'.$c.'`', explode(',', $i->cols));
    $sql = 'SELECT COUNT(*) c FROM (SELECT '.implode(',', $cols).' FROM `'.$i->table_name.'` GROUP BY '.implode(',', $cols).' HAVING COUNT(*) > 1) d';
    $t0 = microtime(true);
    $c = (int) DB::selectOne($sql)->c;
    $ms = (int) ((microtime(true) - $t0) * 1000);
    if ($c > 0) {
        $bad++;
        echo sprintf("VIOLATION %-32s %-40s groups=%d (%dms)%s", $i->table_name, $i->index_name, $c, $ms, PHP_EOL);
    }
}
echo 'unique indexes checked: '.count($idx).' · tables with violations: '.$bad.PHP_EOL;
