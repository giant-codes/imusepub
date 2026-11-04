<?php

declare(strict_types=1);

/** Report accounts whose answer count is off the planned T by more than 2%. */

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

$plan = json_decode((string) file_get_contents($root.'/reports/naturalize/.phase2b-plan.json'), true);
$T = $plan['T'];
$orphanUsers = [];
foreach ($plan['orphans'] as $h) {
    $orphanUsers['h:'.$h] = (int) DB::table('users')->where('username', $h)->value('id');
}
$off = [];
$exact = 0;
$total = 0;
foreach ($T as $k => $target) {
    $uid = is_string($k) && str_starts_with($k, 'h:') ? ($orphanUsers[$k] ?? 0) : (int) $k;
    if ($uid <= 0) {
        continue;
    }
    $total++;
    $actual = (int) DB::table('answers')->where('user_id', $uid)->count();
    $delta = abs($actual - (int) $target);
    if ($delta === 0) {
        $exact++;
    }
    if ($target > 0 && ($delta / $target) > 0.02) {
        $off[] = [$uid, (int) $target, $actual, round(100 * $delta / $target, 1)];
    }
}
echo 'targets checked: '.$total.'  exactly on T: '.$exact.'  off by >2%: '.count($off).PHP_EOL;
$over = array_filter($off, static fn ($r) => $r[2] > $r[1]);
$under = array_filter($off, static fn ($r) => $r[2] < $r[1]);
echo 'over T: '.count($over).'  under T: '.count($under).PHP_EOL;
$sumDelta = 0;
foreach ($T as $k => $target) {
    $uid = is_string($k) && str_starts_with($k, 'h:') ? ($orphanUsers[$k] ?? 0) : (int) $k;
    if ($uid <= 0) {
        continue;
    }
    $sumDelta += (int) DB::table('answers')->where('user_id', $uid)->count() - (int) $target;
}
echo 'net delta across targets: '.$sumDelta.PHP_EOL;
usort($off, static fn ($a, $b) => $b[3] <=> $a[3]);
foreach (array_slice($off, 0, 12) as [$uid, $t, $a, $p]) {
    echo '  user '.$uid.' planned '.$t.' actual '.$a.' ('.$p.'% off)'.PHP_EOL;
}
