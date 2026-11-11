<?php
require __DIR__.'/../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

echo 'db=', DB::connection()->getDatabaseName(), ' host=', DB::connection()->getConfig('host'), ' user=', DB::connection()->getConfig('username'), PHP_EOL;

$id = (int) DB::table('questions')->whereNotNull('slug')->orderByDesc('id')->value('id');
echo 'probe id=', $id, ' slug=', DB::table('questions')->where('id', $id)->value('slug'), ' title=', substr((string) DB::table('questions')->where('id', $id)->value('title'), 0, 60), PHP_EOL;

try {
    $n = DB::table('questions')->where('id', $id)->update(['slug' => DB::raw('slug')]);
    echo 'UPDATE questions ok rows=', $n, PHP_EOL;
} catch (Throwable $e) {
    echo 'UPDATE questions DENIED: ', substr($e->getMessage(), 0, 200), PHP_EOL;
}

try {
    DB::table('questions')->insert(['user_id' => 1, 'title' => 'ZZ prod write probe', 'body' => 'x', 'media_json' => null, 'edited_once' => 0, 'created_at' => now(), 'published_at' => now(), 'audience' => 'public', 'hidden_at' => now()]);
    echo 'INSERT ok', PHP_EOL;
} catch (Throwable $e) {
    echo 'INSERT DENIED: ', substr($e->getMessage(), 0, 200), PHP_EOL;
}
echo 'now rows=', DB::table('questions')->count(), PHP_EOL;
