<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$titles = [];
foreach (file(__DIR__.'/data/carding2-specs.txt') ?: [] as $l) {
    $l = trim($l);
    if ($l === '' || $l[0] === '#') { continue; }
    $titles[] = explode('|', $l)[1];
}
echo 'spec titles: ', count($titles), PHP_EOL;
$present = DB::table('questions')->whereIn('title', $titles)->count();
echo 'imported titles present: ', $present, PHP_EOL;
$slugs = DB::table('questions')->where('slug', 'like', 'cdx-%')->count();
echo 'cdx slug questions: ', $slugs, PHP_EOL;
$nullSlug = DB::table('questions')->whereIn('title', $titles)->whereNull('slug')->count();
echo 'null slug among ours: ', $nullSlug, PHP_EOL;
$ids = DB::table('questions')->whereIn('title', $titles)->orderBy('id')->pluck('id');
echo 'ids: ', $ids->first(), ' .. ', $ids->last(), PHP_EOL;
$missing = array_values(array_diff($titles, DB::table('questions')->whereIn('title', $titles)->pluck('title')->all()));
echo 'missing: ', count($missing), PHP_EOL;
foreach (array_slice($missing, 0, 5) as $m) { echo '  MISS ', $m, PHP_EOL; }
$dates = DB::table('questions')->whereIn('title', $titles)->selectRaw('COUNT(DISTINCT DATE(created_at)) d, MIN(created_at) lo, MAX(created_at) hi')->first();
echo 'dates: distinct=', $dates->d, ' lo=', $dates->lo, ' hi=', $dates->hi, PHP_EOL;
