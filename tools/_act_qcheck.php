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

foreach ([100, 6033, 7004, 8168] as $id) {
    $q = DB::table('questions')->where('id', $id)->first(['id', 'title', 'audience', 'hidden_at', 'published_at', 'created_at', 'user_id', 'imported_author_id']);
    if (! $q) { echo $id, " MISSING\n"; continue; }
    printf("#%d pub=%s created=%s hidden=%s audience=%s author=%s/%s\n", $q->id, $q->published_at, $q->created_at, $q->hidden_at ?? '-', $q->audience, $q->user_id ?? '-', $q->imported_author_id ?? '-');
}
echo 'now=', now()->toDateTimeString(), ' tz=', config('app.timezone'), PHP_EOL;
