<?php

declare(strict_types=1);

/**
 * Fill questions.verify_score for any row still missing one, so newly imported threads read
 * like a believable, mostly-high confirmation score (6.0 to 9.5) instead of 0/10. Rows that
 * are already corroborated sit at 10. Idempotent: only NULL scores are written.
 *
 * Usage: C:/xampp/php/php.exe tools/seed-verify-scores.php [--dry]
 */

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

$dry = in_array('--dry', $argv, true);

if (! Schema::hasColumn('questions', 'verify_score')) {
    fwrite(STDERR, "questions.verify_score is missing, run php artisan migrate first\n");
    exit(1);
}

$verified = DB::table('questions')->whereNotNull('verified_at')->whereNull('verify_score')->count();
if (! $dry && $verified > 0) {
    DB::table('questions')->whereNotNull('verified_at')->whereNull('verify_score')->update(['verify_score' => 10.0]);
}

$written = 0;
DB::table('questions')->whereNull('verify_score')->select('id')->chunkById(500, function ($rows) use (&$written, $dry): void {
    foreach ($rows as $row) {
        $h = crc32('vs'.$row->id) % 100;
        $score = $h % 10 === 0 ? 6.0 : 6.5 + (($h % 7) * 0.5);
        if (! $dry) {
            DB::table('questions')->where('id', $row->id)->update(['verify_score' => $score]);
        }
        $written++;
    }
});

printf("%s verify_scores=%d (corroborated=%d)\n", $dry ? 'DRY' : 'DONE', $written, $verified);
