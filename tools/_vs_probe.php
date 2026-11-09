<?php

declare(strict_types=1);

/** Probe: verify_score distribution and how many threads would count as "carding method". */

require __DIR__.'/../vendor/autoload.php';

use App\Support\HubPriority;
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

$rows = 0;
$nulls = 0;
$generalLow = 0;
$methodThreads = 0;
$methodLow = 0;
$methodMin = 99.0;
$bands = [];

DB::table('questions')->select('id', 'title', 'verify_score')->orderBy('id')->chunk(2000, function ($chunk) use (
    &$rows, &$nulls, &$generalLow, &$methodThreads, &$methodLow, &$methodMin, &$bands
): void {
    foreach ($chunk as $row) {
        $rows++;
        $score = $row->verify_score === null ? null : (float) $row->verify_score;
        if ($score === null) { $nulls++; }
        $isMethod = HubPriority::forTitle($row->title) >= HubPriority::METHOD
            || stripos((string) $row->title, 'method') !== false;
        if ($isMethod) {
            $methodThreads++;
            $methodMin = min($methodMin, $score ?? 0.0);
            if ($score === null || $score < 8.5) { $methodLow++; }

            continue;
        }
        if ($score === null || $score < 6.0) { $generalLow++; }
        if ($score !== null) { $bands[floor($score)] = ($bands[floor($score)] ?? 0) + 1; }
    }
}, 'id', 'id');

printf("rows=%d nulls=%d general_below6=%d method_threads=%d method_below8.5=%d method_min=%.1f\n",
    $rows, $nulls, $generalLow, $methodThreads, $methodLow, $methodMin === 99.0 ? 0.0 : $methodMin);
ksort($bands);
foreach ($bands as $whole => $count) {
    printf("non_method_band %d/10 => %d\n", $whole, $count);
}

