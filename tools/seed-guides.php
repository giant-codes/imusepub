<?php
/**
 * Seed the first guides.
 *
 * Bodies live in tools/data/guides/*.html so a human can edit them without touching PHP; this
 * tool just publishes whatever is there. Re-running updates the row and bumps `updated_at`, but
 * leaves `published_at` alone so the URL never looks new.
 *
 * Usage: php tools/seed-guides.php [--apply]
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$apply = in_array('--apply', $argv, true);

/** @var array<int, array{slug: string, title: string, topic: string, file: string}> */
$guides = [
    ['slug' => 'the-carding-method-end-to-end', 'title' => 'The Carding Method, End to End', 'topic' => 'method', 'file' => 'method.html'],
    ['slug' => 'crypto-rails-and-cashout', 'title' => 'Crypto Rails and Cashout', 'topic' => 'crypto', 'file' => 'crypto.html'],
    ['slug' => 'the-jargon-defined-properly', 'title' => 'The Jargon, Defined Properly', 'topic' => 'glossary', 'file' => 'glossary.html'],
];

$authorId = (int) DB::table('users')->orderBy('id')->value('id');

foreach ($guides as $spec) {
    $path = __DIR__.'/data/guides/'.$spec['file'];
    if (! is_file($path)) {
        echo 'MISSING body: '.$spec['file'].PHP_EOL;
        continue;
    }

    $topic = DB::table('topics')->where('slug', $spec['topic'])->first(['id', 'slug']);
    if (! $topic) {
        echo 'MISSING topic: '.$spec['topic'].PHP_EOL;
        continue;
    }

    $body = file_get_contents($path);
    $words = str_word_count(strip_tags($body));
    $todos = substr_count($body, 'TODO-HUMAN');
    $threads = (int) DB::table('question_topics as qt')->join('questions as q', 'q.id', '=', 'qt.question_id')
        ->where('qt.topic_id', $topic->id)->whereNull('q.hidden_at')->whereNotNull('q.published_at')->count();

    echo str_pad($spec['slug'], 34).'topic='.str_pad($spec['topic'], 10).'threads='.str_pad((string) $threads, 6)
        .'words='.str_pad((string) $words, 6).'TODO-HUMAN='.$todos.PHP_EOL;

    if ($words < 900 || $words > 1400) {
        echo '  WARNING outside 900-1400 words'.PHP_EOL;
    }

    if (! $apply) {
        continue;
    }

    $exists = DB::table('guides')->where('slug', $spec['slug'])->exists();
    if ($exists) {
        DB::table('guides')->where('slug', $spec['slug'])
            ->update(['title' => $spec['title'], 'topic_id' => $topic->id, 'author_id' => $authorId, 'body' => $body, 'updated_at' => now()]);
    } else {
        DB::table('guides')->insert([
            'slug' => $spec['slug'], 'title' => $spec['title'], 'topic_id' => $topic->id,
            'author_id' => $authorId, 'body' => $body,
            'published_at' => now(), 'updated_at' => now(), 'created_at' => now(),
        ]);
    }
}

echo PHP_EOL.($apply ? 'APPLIED' : 'DRY RUN').' — author_id='.$authorId.PHP_EOL;
