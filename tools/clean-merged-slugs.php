<?php
/**
 * Give the six merged winners their clean slug back.
 *
 * The higher-`rank_score` copy of each duplicate pair happened to be the second import, so the
 * surviving URL ended in `-2`. Renaming the winner alone would collide with the hidden loser,
 * which still owns the clean slug. So the two are swapped: the winner takes the clean slug and
 * the retained (hidden, 301-ing) loser takes the `-2` slug.
 *
 * That means the old `-2` URL keeps working with no slug-history table: it resolves to the
 * hidden loser, which already 301s to the winner because it carries a `question_seo.canonical_url`
 * override.
 *
 * Usage: php tools/clean-merged-slugs.php [--apply]
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$apply = in_array('--apply', $argv, true);

/** winner id => loser id, from tools/dedupe-question-titles.php. */
$pairs = [[52, 45], [55, 48], [56, 49], [53, 46], [57, 50], [54, 47]];

foreach ($pairs as [$winnerId, $loserId]) {
    $winner = DB::table('questions')->where('id', $winnerId)->first(['id', 'slug', 'title']);
    $loser = DB::table('questions')->where('id', $loserId)->first(['id', 'slug', 'hidden_at', 'title']);

    if (! $winner || ! $loser) {
        echo "MISSING row for pair {$winnerId}/{$loserId}".PHP_EOL;
        continue;
    }

    $dirty = (string) $winner->slug;
    if (! str_ends_with($dirty, '-2')) {
        echo 'skip '.$winnerId.': slug is not -2 suffixed ('.$dirty.')'.PHP_EOL;
        continue;
    }

    $clean = substr($dirty, 0, -2);
    if ($loser->slug !== $clean) {
        echo 'NOTE loser '.$loserId.' slug is '.$loser->slug.', expected '.$clean.PHP_EOL;
    }

    $collision = DB::table('questions')->whereIn('slug', [$clean, $dirty])->whereNotIn('id', [$winnerId, $loserId])->pluck('slug');
    echo PHP_EOL.'pair winner='.$winnerId.' loser='.$loserId.PHP_EOL;
    echo '  clean slug : '.$clean.PHP_EOL;
    echo '  winner had : '.$dirty.'  -> will become '.$clean.PHP_EOL;
    echo '  loser  had : '.$loser->slug.'  -> will become '.$dirty.'  (hidden: '.(bool) $loser->hidden_at.')'.PHP_EOL;
    echo '  outside collisions: '.($collision->isEmpty() ? 'none' : $collision->implode(', ')).PHP_EOL;

    if (! $apply || ! $loser->hidden_at) {
        continue;
    }

    $canonical = rtrim((string) config('app.url'), '/').'/'.$clean;

    // `questions_slug_unique` means a straight swap collides, so the winner parks on a
    // temporary slug for one statement. Order: winner -> tmp, loser -> dirty, winner -> clean.
    $tmp = $clean.'-tmp';
    while (DB::table('questions')->where('slug', $tmp)->exists()) {
        $tmp .= 'x';
    }

    DB::table('questions')->where('id', $winnerId)->update(['slug' => $tmp]);
    DB::table('questions')->where('id', $loserId)->update(['slug' => $dirty]);
    DB::table('questions')->where('id', $winnerId)->update(['slug' => $clean]);

    if (DB::getSchemaBuilder()->hasTable('question_seo')) {
        foreach ([[$loserId, $dirty], [$winnerId, $clean]] as [$id, $slug]) {
            $exists = DB::table('question_seo')->where('question_id', $id)->exists();
            if ($exists) {
                DB::table('question_seo')->where('question_id', $id)->update(['slug' => $slug]);
            } else {
                DB::table('question_seo')->insert(['question_id' => $id, 'slug' => $slug]);
            }
        }
        // The loser's 301 target must follow the winner's new URL.
        DB::table('question_seo')->where('question_id', $loserId)->update(['canonical_url' => $canonical]);
    }

    echo '  applied'.PHP_EOL;
}

echo PHP_EOL.($apply ? 'APPLIED' : 'DRY RUN').PHP_EOL;
