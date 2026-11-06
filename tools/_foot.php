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

echo 'total=', DB::table('questions')->count(), PHP_EOL;
echo 'footer_threads(pub,not hidden)=', DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count(), PHP_EOL;
echo 'pub+public+not hidden=', DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->where('audience', 'public')->count(), PHP_EOL;
echo 'hidden=', DB::table('questions')->whereNotNull('hidden_at')->count(), ' null_published=', DB::table('questions')->whereNull('published_at')->count(), PHP_EOL;
