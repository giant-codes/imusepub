<?php

declare(strict_types=1);

/**
 * PART C — backfill user_username_redirects for every production handle that no longer exists
 * locally (Phase 2b renamed handles and folded merged accounts). Points each retired handle at
 * the account that now owns it, so /user/<old-handle> 301s instead of 404ing.
 *
 * Usage: php tools/naturalize/phaseC_username_redirects.php [--execute]
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$exec = in_array('--execute', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };

$lines = file($root.'/storage/logs/prod_ids_usernames.txt', FILE_IGNORE_NEW_LINES) ?: [];
$localUsers = DB::table('users')->pluck('username', 'id')->all();
$taken = [];
foreach ($localUsers as $u) { $taken[mb_strtolower((string) $u)] = true; }

$plan = [];
$already = 0;
foreach ($lines as $line) {
    [$pid, $uname] = array_pad(explode("\t", $line, 2), 2, '');
    $pid = (int) $pid;
    if ($pid <= 0 || $uname === '') { continue; }
    if (isset($taken[mb_strtolower($uname)])) { $already++; continue; }
    $row = DB::table('users')->where('id', $pid)->first(['id', 'merged_into_user_id']);
    if (! $row) { continue; }
    $target = (int) ($row->merged_into_user_id ?: $row->id);
    $taken[mb_strtolower($uname)] = true;   // also guards two old handles mapping onto each other
    $plan[$uname] = $target;
}

$say($exec ? 'EXECUTE' : 'DRY');
$say('  prod handles: '.count($lines).' · still valid locally: '.$already.' · retired (need a 301): '.count($plan));
$ex = array_slice($plan, 0, 6, true);
foreach ($ex as $u => $t) { $say('   '.$u.' -> #'.$t.' ('.(DB::table('users')->where('id', $t)->value('username') ?? '?').')'); }

if ($exec) {
    $rows = [];
    foreach ($plan as $u => $t) { $rows[] = ['username' => $u, 'user_id' => $t]; }
    foreach (array_chunk($rows, 500) as $chunk) { DB::table('user_username_redirects')->insertOrIgnore($chunk); }
    $say('  redirect rows: '.(int) DB::table('user_username_redirects')->count());
}
