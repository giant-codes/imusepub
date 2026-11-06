<?php
declare(strict_types=1);
/** PART C — every prod slug/handle absent locally must be covered by a 301 record. */
require __DIR__.'/../../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
$root = dirname(__DIR__, 2);
putenv('LOCALAPPDATA=C:/Users/kikom/AppData/Local');
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$localSlugs = DB::table('questions')->pluck('slug')->flip()->all();
$redirectSlugs = DB::table('question_slug_redirects')->pluck('slug')->flip()->all();
$prodSlugs = file($root.'/storage/logs/prod_slugs.txt', FILE_IGNORE_NEW_LINES);
$missing = $uncovered = 0;
foreach ($prodSlugs as $s) {
    if (! isset($localSlugs[$s])) { $missing++; if (! isset($redirectSlugs[$s])) { $uncovered++; echo '  UNCOVERED slug: '.$s.PHP_EOL; } }
}
echo 'prod question slugs: '.count($prodSlugs).' · absent locally: '.$missing.' · without a 301: '.$uncovered.PHP_EOL;

$localUsers = DB::table('users')->pluck('username')->flip()->all();
$redirectUsers = DB::table('user_username_redirects')->pluck('username')->flip()->all();
$prodUsers = array_filter(array_map(static fn ($l) => explode("\t", $l)[1] ?? '', file($root.'/storage/logs/prod_ids_usernames.txt', FILE_IGNORE_NEW_LINES)));
$mu = $uu = 0;
foreach ($prodUsers as $u) {
    if ($u === '' || isset($localUsers[$u])) { continue; }
    $mu++;
    if (! isset($redirectUsers[$u])) { $uu++; echo '  UNCOVERED handle: '.$u.PHP_EOL; }
}
echo 'prod handles: '.count($prodUsers).' · absent locally: '.$mu.' · without a 301: '.$uu.PHP_EOL;
echo ($uncovered === 0 && $uu === 0) ? 'RESULT: every absent prod slug/handle is 301-covered' : 'RESULT: uncovered entries remain';
