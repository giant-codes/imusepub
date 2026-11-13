<?php

declare(strict_types=1);

/**
 * Samples profile URLs from sitemap-users.xml and reports, for each, whether the member has any
 * activity and how many words of body copy their profile page renders.
 */

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$xml = (string) file_get_contents($root.'/public/sitemap-users.xml');
preg_match_all('#<loc>([^<]+/user/[^<]+)</loc>#', $xml, $matches);
$urls = $matches[1] ?? [];
$total = count($urls);

$sampleSize = 12;
$step = max(1, (int) floor($total / $sampleSize));
$sample = [];
for ($i = 0; $i < $total && count($sample) < $sampleSize; $i += $step) {
    $sample[] = $urls[$i];
}

$noActivity = 0;
$thin = 0;
$words = [];

foreach ($sample as $url) {
    $handle = rawurldecode(substr($url, strrpos($url, '/user/') + 6));
    $user = DB::table('users')->where('username', $handle)->first(['id', 'username']);

    $activity = 0;
    if ($user) {
        $activity += DB::table('questions')->where('user_id', $user->id)->whereNotNull('published_at')->whereNull('hidden_at')->exists() ? 1 : 0;
        $activity += DB::table('answers')->where('user_id', $user->id)->whereNotNull('published_at')->whereNull('hidden_at')->exists() ? 1 : 0;
        $activity += DB::table('answer_comments')->where('user_id', $user->id)->whereNull('hidden_at')->exists() ? 1 : 0;
    }
    if ($activity === 0) {
        $noActivity++;
    }

    $html = (string) @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 20]]));
    if (preg_match('#<main[^>]*>(.*?)</main>#s', $html, $main)) {
        $body = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $main[1]))));
        $count = $body === '' ? 0 : count(preg_split('/\s+/', $body));
        $words[] = $count;
        if ($count < 200) {
            $thin++;
        }
    }
}

sort($words);
printf(
    "sitemap profile urls=%d sampled=%d no_activity=%d under_200_words=%d median_words=%d p90_words=%d\n",
    $total, count($words), $noActivity, $thin,
    $words === [] ? 0 : $words[intdiv(count($words), 2)],
    $words === [] ? 0 : $words[(int) floor(count($words) * 0.9)],
);
