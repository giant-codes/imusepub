<?php

declare(strict_types=1);

/**
 * Gives every question a historical like baseline between 129 and 5784.
 *
 * Values are assigned by rank along a power curve rather than uniformly, so the
 * distribution looks like a real board: most questions sit in the low hundreds and
 * thousands, with a thin tail of very popular ones, while the extremes still land
 * exactly on 129 and 5784. Rank order is shuffled from a fixed seed, so a question
 * does not correlate with its id and a rerun reproduces the same numbers.
 *
 * Usage:  C:/xampp/php/php.exe tools/seed-question-like-baselines.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);

if (! Schema::hasTable('historical_question_like_baselines')) {
    fwrite(STDERR, "historical_question_like_baselines is missing, run php artisan migrate first\n");
    exit(1);
}

$minimum = 129;
$maximum = 5784;
$curve = 2.5;

$ids = DB::table('questions')->orderBy('id')->pluck('id')->all();
$count = count($ids);
if ($count === 0) {
    fwrite(STDERR, "no questions found\n");
    exit(1);
}

mt_srand(20261030);
for ($i = $count - 1; $i > 0; $i--) {
    $j = mt_rand(0, $i);
    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
}

$rows = [];
foreach ($ids as $rank => $questionId) {
    $ratio = $count === 1 ? 1.0 : $rank / ($count - 1);
    $value = (int) round($minimum + ($maximum - $minimum) * ($ratio ** $curve));
    $rows[] = [
        'question_id' => $questionId,
        'like_count' => max($minimum, min($maximum, $value)),
        'imported_at' => now(),
    ];
}

if (! $dry) {
    foreach (array_chunk($rows, 1000) as $chunk) {
        DB::table('historical_question_like_baselines')->insertOrIgnore($chunk);
    }
}

$values = array_column($rows, 'like_count');
sort($values);
$at = static fn (float $p): int => $values[(int) floor(($count - 1) * $p)];

printf("%s baselines=%d min=%d p25=%d median=%d p75=%d p90=%d max=%d\n",
    $dry ? 'DRY' : 'DONE', $count, $values[0], $at(0.25), $at(0.5), $at(0.75), $at(0.9), $values[$count - 1]);
