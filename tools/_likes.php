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

echo 'answers=', DB::table('answers')->count(), PHP_EOL;
echo 'baselines=', DB::table('historical_answer_like_baselines')->count(), PHP_EOL;
echo 'native_likes=', DB::table('answer_likes')->count(), PHP_EOL;
echo 'adjustments=', DB::table('content_like_adjustments')->where('content_type', 'answer')->count(), PHP_EOL;
$b = DB::table('historical_answer_like_baselines');
echo 'baseline min=', (string) $b->min('like_count'), ' max=', (string) $b->max('like_count'), ' avg=', number_format((float) $b->avg('like_count'), 1), PHP_EOL;
echo 'baselines <20 =', DB::table('historical_answer_like_baselines')->where('like_count', '<', 20)->count(), PHP_EOL;
echo 'baselines >=20 =', DB::table('historical_answer_like_baselines')->where('like_count', '>=', 20)->count(), PHP_EOL;
echo 'baselines 20-25 =', DB::table('historical_answer_like_baselines')->whereBetween('like_count', [20, 25])->count(), PHP_EOL;
echo 'baselines >25 =', DB::table('historical_answer_like_baselines')->where('like_count', '>', 25)->count(), PHP_EOL;
echo 'baselines min=', (string) DB::table('historical_answer_like_baselines')->min('like_count'), ' max=', (string) DB::table('historical_answer_like_baselines')->max('like_count'), PHP_EOL;
// answers that have NO baseline at all
$withBase = DB::table('historical_answer_like_baselines')->distinct()->pluck('answer_id');
echo 'answers_with_baseline=', $withBase->count(), PHP_EOL;
