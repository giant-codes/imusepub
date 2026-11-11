<?php
declare(strict_types=1);
// Prints max id + row count per table, and (if ids are passed in) the count at or below them.
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$_ENV['APP_CONFIG_CACHE'] = $root.'/bootstrap/cache/config.php';
$_SERVER['APP_CONFIG_CACHE'] = $root.'/bootstrap/cache/config.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$tables = ['questions','answers','answer_comments','users'];
$ids = array_slice($argv, 1);

foreach ($tables as $i => $t) {
    $max = DB::table($t)->max('id');
    $n = DB::table($t)->count();
    $line = sprintf('%-16s max=%-10s n=%s', $t, $max, $n);
    if (isset($ids[$i]) && $ids[$i] !== '-') {
        $below = DB::table($t)->where('id', '<=', (int) $ids[$i])->count();
        $line .= sprintf('  below_or_eq=%-8d missing_from_local_view=%d', $below, $n - $below);
    }
    echo $line, PHP_EOL;
}
