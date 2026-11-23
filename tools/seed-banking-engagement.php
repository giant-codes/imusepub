<?php

declare(strict_types=1);

/**
 * Gives a freshly imported banking batch believable engagement: unique question like baselines
 * in 57..900, reply like baselines in 57..200, and a "last checked" corroboration on roughly
 * one question in four (dated inside 21 days of the ship date, never before the question).
 *
 * Answer like baselines already come from the unit file counters (57..400). Idempotent.
 *
 * Usage: C:/xampp/php/php.exe tools/seed-banking-engagement.php [min_question_id]
 */

require __DIR__.'/../vendor/autoload.php';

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

$min = (int) ($argv[1] ?? 22499);
$ship = '2026-11-13';

$questions = DB::table('questions')->where('id', '>=', $min)->orderBy('id')->get(['id', 'published_at']);
$userIds = DB::table('users')->orderBy('id')->pluck('id')->all();

$usedLikes = [];
$questionLikes = 0;
$replyLikes = 0;
$corroborated = 0;

foreach ($questions as $q) {
    $h = (int) crc32('bq'.$q->id);

    // Unique question baseline in 57..900.
    $likes = 57 + ($h % 844);
    while (isset($usedLikes[$likes])) {
        $likes = $likes >= 900 ? 57 : $likes + 1;
    }
    $usedLikes[$likes] = true;
    DB::table('historical_question_like_baselines')->insertOrIgnore([
        'question_id' => $q->id, 'like_count' => $likes, 'imported_at' => now(),
    ]);
    $questionLikes++;

    // One question in four is "recently corroborated", inside 21 days of the ship date.
    if ($h % 4 === 0) {
        $offset = 1 + ($h % 20); // 1..20 days before ship
        $verifiedAt = date('Y-m-d H:i:s', strtotime($ship.' 12:00 -'.$offset.' days'));
        $questionDate = (string) ($q->published_at ?? '');
        if ($questionDate !== '' && $verifiedAt < $questionDate) {
            $verifiedAt = $questionDate;
        }
        DB::table('questions')->where('id', $q->id)->update(['verified_at' => $verifiedAt, 'verify_score' => 10.0]);
        DB::table('question_verifications')->where('question_id', $q->id)->delete();
        $rows = 1 + ($h % 2);
        for ($i = 0; $i < $rows; $i++) {
            DB::table('question_verifications')->insert([
                'question_id' => $q->id,
                'user_id' => $userIds[($h + $i * 977) % max(1, count($userIds))] ?? ($userIds[0] ?? 1),
                'created_at' => date('Y-m-d H:i:s', strtotime($verifiedAt.' +'.$i.' hours')),
            ]);
        }
        $corroborated++;
    }

    $answerIds = DB::table('answers')->where('question_id', $q->id)->pluck('id');
    foreach ($answerIds as $answerId) {
        foreach (DB::table('answer_comments')->where('answer_id', $answerId)->pluck('id') as $commentId) {
            $rlikes = 57 + ((int) crc32('bc'.$commentId) % 144); // 57..200
            DB::table('historical_comment_like_baselines')->insertOrIgnore([
                'comment_id' => $commentId, 'like_count' => $rlikes, 'imported_at' => now(),
            ]);
            $replyLikes++;
        }
    }
}

printf("questions=%d question_likes=%d reply_likes=%d corroborated=%d\n",
    count($questions), $questionLikes, $replyLikes, $corroborated);
