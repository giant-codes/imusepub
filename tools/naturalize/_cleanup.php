<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__, 2);
putenv('LOCALAPPDATA=C:/Users/kikom/AppData/Local');
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$rows = DB::select("SHOW TABLES LIKE 'tmp\\_%'");
echo 'tmp tables left: '.count($rows).PHP_EOL;
foreach ($rows as $r) { foreach ((array) $r as $v) { DB::statement('DROP TABLE IF EXISTS `'.$v.'`'); echo '  dropped '.$v.PHP_EOL; } }
echo 'live threads='.DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count().PHP_EOL;
echo 'visible answers='.DB::table('answers')->whereNull('hidden_at')->count().PHP_EOL;
echo 'visible comments='.DB::table('answer_comments')->whereNull('hidden_at')->count().PHP_EOL;
