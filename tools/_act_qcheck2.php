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

$q = DB::table('questions as q')
    ->leftJoin('imported_discussion_authors as ia', 'ia.id', '=', 'q.imported_author_id')
    ->whereNotNull('q.published_at')->whereNull('q.hidden_at')
    ->where('q.id', 8168)
    ->first(['q.id', 'q.title', 'q.published_at', 'q.audience']);

var_dump($q);
echo 'route cached? '.(app()->routesAreCached() ? 'yes' : 'no').PHP_EOL;
echo 'config cached? '.(file_exists($root.'/bootstrap/cache/config.php') ? 'yes-file' : 'no-file').PHP_EOL;
echo 'app.url=', config('app.url'), PHP_EOL;
