<?php
declare(strict_types=1);
require __DIR__.'/../../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__, 2);
putenv('LOCALAPPDATA=C:/Users/kikom/AppData/Local');
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$tables = array_map(static fn ($r) => array_values((array) $r)[0], DB::select('SHOW TABLES'));
foreach ($tables as $t) {
    if (str_contains($t, 'setting')) { echo 'table: '.$t.PHP_EOL; }
}
$settings = app(\App\Services\AdminSettings::class);
foreach (['canonical_domain', 'gsc_verification', 'bing_verification', 'public_indexing', 'sitemap_enabled', 'robots_directives'] as $k) {
    echo $k.' = '.var_export($settings->get($k), true).PHP_EOL;
}
echo 'app.url = '.config('app.url').PHP_EOL;
echo 'indexing config = '.var_export(config('quesvi.indexing'), true).PHP_EOL;
echo 'publicIndexingAllowed = '.var_export($settings->publicIndexingAllowed(), true).PHP_EOL;
foreach (glob($root.'/public/google*.html') as $f) {
    echo basename($f).' => '.trim((string) file_get_contents($f)).PHP_EOL;
}
