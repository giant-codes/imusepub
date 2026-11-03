<?php

declare(strict_types=1);

/**
 * Two site facing fixes in one pass:
 *
 *   1. Publishes everything. Questions and answers left at audience members by the
 *      original historical import become public, so signed out visitors can read
 *      them like everything else.
 *   2. Gives imported replies a historical like floor of 37 to 79, filling
 *      historical_comment_like_baselines the same way answers already use
 *      historical_answer_like_baselines. Native comment_likes rows still add on top.
 *
 * Deterministic per reply id and idempotent, so a rerun changes nothing.
 *
 * Usage:  C:/xampp/php/php.exe tools/publish-and-seed-reply-likes.php [--dry]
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

/* --------------------------------------------------------------- publish -- */

$privateQuestions = DB::table('questions')->where('audience', 'members')->count();
$privateAnswers = DB::table('answers')->where('audience', 'members')->count();

if (! $dry) {
    DB::table('questions')->where('audience', 'members')->update(['audience' => 'public']);
    DB::table('answers')->where('audience', 'members')->update(['audience' => 'public']);
}

printf("published questions=%d answers=%d\n", $privateQuestions, $privateAnswers);

/* ---------------------------------------------------------- reply  likes -- */

if (! Schema::hasTable('historical_comment_like_baselines')) {
    fwrite(STDERR, "historical_comment_like_baselines is missing, run php artisan migrate first\n");
    exit(1);
}

$totalReplies = DB::table('answer_comments')->count();
$written = 0;

if ($dry) {
    $written = $totalReplies;
} else {
    DB::table('answer_comments')->select('id')->orderBy('id')->chunk(5000, function ($rows) use (&$written): void {
        $batch = [];
        foreach ($rows as $row) {
            mt_srand(crc32('reply'.$row->id));
            $batch[] = ['comment_id' => $row->id, 'like_count' => mt_rand(37, 79), 'imported_at' => now()];
        }
        DB::table('historical_comment_like_baselines')->insertOrIgnore($batch);
        $written += count($batch);
    });
}

printf("%s reply_baselines=%d of %d replies, range 37 to 79\n",
    $dry ? 'DRY' : 'DONE', $written, $totalReplies);
