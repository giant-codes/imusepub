<?php

declare(strict_types=1);

/** Read-only probe for the live-discussions run. */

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

echo 'questions total: ', DB::table('questions')->count(), PHP_EOL;
echo 'questions null slug: ', DB::table('questions')->whereNull('slug')->count(), PHP_EOL;
echo 'questions max id: ', (int) DB::table('questions')->max('id'), PHP_EOL;
echo 'topics total: ', DB::table('topics')->count(), PHP_EOL;
echo 'answers total: ', DB::table('answers')->count(), PHP_EOL;
echo 'latest question: ';
$row = DB::table('questions')->orderByDesc('id')->first(['id', 'title', 'created_at', 'historical_source_date']);
echo json_encode($row), PHP_EOL;
echo 'now: ', now()->toDateTimeString(), PHP_EOL;
echo 'server date: ', date('Y-m-d H:i:s'), PHP_EOL;
