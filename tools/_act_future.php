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

$now = now();
echo 'now=', $now->toDateTimeString(), PHP_EOL;
echo 'answers future: ', DB::table('answers')->where('created_at', '>', $now)->count(), PHP_EOL;
echo 'comments future: ', DB::table('answer_comments')->where('created_at', '>', $now)->count(), PHP_EOL;
echo 'questions future: ', DB::table('questions')->where('created_at', '>', $now)->count(), PHP_EOL;
echo 'newest comment: ', (string) DB::table('answer_comments')->max('created_at'), PHP_EOL;
