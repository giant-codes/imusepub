<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

foreach ([['questions', 'historical_question_like_baselines', 'question_likes', 'question_id'], ['answer_comments', 'historical_comment_like_baselines', 'comment_likes', 'comment_id']] as [$table, $baseline, $native, $fk]) {
    $hasB = Schema::hasTable($baseline);
    $hasN = Schema::hasTable($native);
    $owner = DB::table($table)->count();
    $bRows = $hasB ? DB::table($baseline)->count() : 0;
    $withB = $hasB ? DB::table($baseline)->where($fk, '>', 0)->count() : 0;
    $nativeCount = $hasN ? DB::table($native)->count() : 0;
    $min = $hasB ? DB::table($baseline)->min('like_count') : null;
    $max = $hasB ? DB::table($baseline)->max('like_count') : null;
    $below20 = $hasB ? DB::table($baseline)->where('like_count', '<', 20)->count() : 0;
    $zero = $hasB ? DB::table($baseline)->where('like_count', 0)->count() : 0;
    printf("%-20s owners=%d baseline_rows=%d native=%d min=%s max=%s zero=%d below20=%d\n",
        $table, $owner, $bRows, $nativeCount, var_export($min, true), var_export($max, true), $zero, $below20);
}
