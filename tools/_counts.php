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

echo 'db=', config('database.connections.mysql.database'), PHP_EOL;
echo 'total=', DB::table('questions')->count(), PHP_EOL;
echo 'published_not_hidden=', DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count(), PHP_EOL;
echo 'null_published=', DB::table('questions')->whereNull('published_at')->count(), PHP_EOL;
echo 'hidden=', DB::table('questions')->whereNotNull('hidden_at')->count(), PHP_EOL;
echo 'audience_public=', DB::table('questions')->where('audience', 'public')->count(), PHP_EOL;
echo 'audience_members=', DB::table('questions')->where('audience', 'members')->count(), PHP_EOL;
echo 'published_not_hidden_public=', DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->where('audience', 'public')->count(), PHP_EOL;
