<?php
declare(strict_types=1);
/** PART C — every production question slug and username must exist locally. */
require __DIR__.'/../../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__, 2);
putenv('LOCALAPPDATA=C:/Users/kikom/AppData/Local');
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$localSlugs = DB::table('questions')->pluck('slug')->flip()->all();
$prodSlugs = file($root.'/storage/logs/prod_slugs.txt', FILE_IGNORE_NEW_LINES);
$missing = [];
foreach ($prodSlugs as $s) { if (! isset($localSlugs[$s])) { $missing[] = $s; } }
echo 'question slugs: prod='.count($prodSlugs).' local='.count($localSlugs).' missing_locally='.count($missing).PHP_EOL;
foreach (array_slice($missing, 0, 10) as $m) { echo '  missing slug: '.$m.PHP_EOL; }

$localUsers = DB::table('users')->pluck('username')->flip()->all();
$prodUsers = array_filter(array_map(static fn ($l) => explode('|', $l)[0], file($root.'/storage/logs/prod_usernames.txt', FILE_IGNORE_NEW_LINES)));
$mu = [];
foreach ($prodUsers as $u) { if ($u !== '' && ! isset($localUsers[$u])) { $mu[] = $u; } }
echo 'usernames: prod='.count($prodUsers).' local='.count($localUsers).' missing_locally='.count($mu).PHP_EOL;
foreach (array_slice($mu, 0, 10) as $m) { echo '  missing user: '.$m.PHP_EOL; }
