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

echo 'db=', DB::connection()->getDatabaseName(), ' user=', DB::connection()->getConfig('username'), PHP_EOL;
foreach (DB::select('SHOW GRANTS') as $g) {
    print_r(array_values((array) $g));
}
$probe = ['questions' => ['update' => false], 'answers' => [], 'answer_comments' => []];
foreach (['questions', 'answers', 'answer_comments', 'topics', 'question_topics'] as $t) {
    try {
        $n = DB::table($t)->limit(1)->update(['updated_at' => DB::raw('updated_at')]);
        echo 'UPDATE ok on ', $t, ' (', $n, ')', PHP_EOL;
    } catch (Throwable $e) {
        echo 'UPDATE DENIED on ', $t, ': ', substr($e->getMessage(), 0, 120), PHP_EOL;
    }
}
echo 'mode map: ', json_encode($probe), PHP_EOL;
