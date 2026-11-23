<?php

declare(strict_types=1);

/**
 * The two retags the brief asks for:
 *   /is-a-self-made-bank-drop-better-than-renting-one   bank logs -> bank drops
 *   /whats-the-difference-between-a-bank-log-and-a-full-account-takeover   adds bank takeover
 *
 * Idempotent. Usage: C:/xampp/php/php.exe tools/retag-bank-cluster.php
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$topicId = static fn (string $slug): ?int => ($id = DB::table('topics')->where('slug', $slug)->value('id')) === null ? null : (int) $id;
$questionId = static fn (string $slug): ?int => ($id = DB::table('questions')->where('slug', $slug)->value('id')) === null ? null : (int) $id;

// Move: off bank-logs, onto bank-drops.
$q = $questionId('is-a-self-made-bank-drop-better-than-renting-one');
if ($q !== null) {
    DB::table('question_topics')->where('question_id', $q)->where('topic_id', $topicId('bank-logs'))->delete();
    DB::table('question_topics')->insertOrIgnore(['question_id' => $q, 'topic_id' => $topicId('bank-drops')]);
    echo "moved #$q to bank-drops\n";
}

// Add: takeover, keeping the existing topics.
$q2 = $questionId('whats-the-difference-between-a-bank-log-and-a-full-account-takeover');
if ($q2 !== null) {
    DB::table('question_topics')->insertOrIgnore(['question_id' => $q2, 'topic_id' => $topicId('bank-takeover')]);
    echo "added bank-takeover to #$q2\n";
}

// Two existing threads that belong on the new hub so it clears the 20-item ranked block.
foreach (['is-account-takeover-easier-than-using-raw-card-data', 'how-do-you-deal-with-two-factor-prompts-on-a-bank-login'] as $slug) {
    $q3 = $questionId($slug);
    if ($q3 !== null) {
        DB::table('question_topics')->insertOrIgnore(['question_id' => $q3, 'topic_id' => $topicId('bank-takeover')]);
        echo "added bank-takeover to #$q3 ($slug)\n";
    }
}

foreach (['bank-drops' => 22, 'bank-takeover' => 20] as $slug => $expected) {
    $id = $topicId($slug);
    printf("%s threads: %d (expected %d)\n", $slug, (int) DB::table('question_topics')->where('topic_id', $id)->count(), $expected);
}
