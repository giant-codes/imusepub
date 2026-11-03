<?php

declare(strict_types=1);

/**
 * Backfill question.slug for rows that do not have one yet (the discussion importer predates
 * the slug column, so freshly imported threads arrive with a NULL slug and need one before
 * their permalink resolves). Mirrors the algorithm and reserved list of the
 * 2026_11_01_000000_add_question_slugs migration, and is idempotent: rows that already have a
 * slug are left untouched.
 *
 * Usage: C:/xampp/php/php.exe tools/backfill-question-slugs.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);

if (! Schema::hasColumn('questions', 'slug')) {
    fwrite(STDERR, "questions.slug column is missing\n");
    exit(2);
}

/** Single segment routes the catch all slug route must not swallow. */
const RESERVED = [
    'discover', 'search', 'topics', 'people', 'user', 'login', 'signup', 'forgot',
    'reset', 'verify', 'logout', 'home', 'dashboard', 'saved', 'my-feed', 'questions',
    'question_view', 'question_edit', 'answer_edit', 'feed', 'feed_home', 'feed_poll',
    'settings', 'notifications', 'notifications_poll', 'messages', 'communities',
    'telegram_file', 'reports', 'moderation', 'admin', 'assets', 'storage', 'q',
    'answers', 'comments', 'webhooks', 'sitemap',
];

$taken = [];
foreach (DB::table('questions')->whereNotNull('slug')->pluck('slug') as $slug) {
    $taken[(string) $slug] = true;
}

$pending = DB::table('questions')->whereNull('slug')->orderBy('id')->get(['id', 'title']);
printf("questions without a slug: %d%s\n", $pending->count(), $dry ? ' (dry run)' : '');

$updated = 0;
foreach ($pending as $row) {
    $base = Str::limit(Str::slug((string) $row->title), 180, '');
    if ($base === '') {
        $base = 'question-'.$row->id;
    }
    if (in_array($base, RESERVED, true)) {
        $base .= '-discussion';
    }
    $slug = $base;
    $n = 2;
    while (isset($taken[$slug])) {
        $slug = $base.'-'.$n;
        $n++;
    }
    $taken[$slug] = true;

    if (! $dry) {
        DB::table('questions')->where('id', $row->id)->update(['slug' => $slug]);
    }
    $updated++;
}

printf("slugs assigned: %d\n", $updated);
