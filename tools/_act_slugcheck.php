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

foreach ([100, 8168, 8169] as $id) {
    $q = DB::table('questions')->where('id', $id)->first(['id', 'slug', 'title']);
    $seo = Schema::hasTable('question_seo') ? DB::table('question_seo')->where('question_id', $id)->first() : null;
    printf("#%d q.slug=%s seo.slug=%s\n", $id, var_export($q?->slug, true), var_export($seo?->slug ?? null, true));
}
echo 'questions with null slug: ', DB::table('questions')->whereNull('slug')->count(), PHP_EOL;
