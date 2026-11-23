<?php

declare(strict_types=1);

/**
 * Sets questions.updated_at to the page's real latest activity, so sitemap lastmod matches the
 * newest answer or reply rather than the question date. SitemapBuilder reads updated_at first
 * and falls back to published_at, and the discussion importer leaves updated_at null, so an
 * imported thread otherwise reports its own publish date as its last change forever.
 *
 * Idempotent. Pass a minimum question id to limit the run.
 *
 * Usage: C:/xampp/php/php.exe tools/sync-question-lastmod.php [min_question_id]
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

$min = (int) ($argv[1] ?? 0);

$sql = "UPDATE questions q
    LEFT JOIN (
        SELECT a.question_id,
               MAX(GREATEST(a.created_at, COALESCE(c.created_at, a.created_at))) AS m
        FROM answers a
        LEFT JOIN answer_comments c ON c.answer_id = a.id
        GROUP BY a.question_id
    ) x ON x.question_id = q.id
    SET q.updated_at = GREATEST(
        COALESCE(q.published_at, q.created_at, '1970-01-01'),
        COALESCE(x.m, q.published_at, q.created_at, '1970-01-01')
    )
    WHERE q.id >= ?";

$changed = DB::update($sql, [$min]);
printf("updated_at synced for %d question(s) at or above id %d\n", $changed, $min);

$sample = DB::table('questions')->where('id', '>=', $min)->whereNotNull('updated_at')->orderByDesc('id')->limit(3)->get(['id', 'slug', 'updated_at']);
foreach ($sample as $row) {
    printf("  #%d %s lastmod=%s\n", $row->id, $row->slug, $row->updated_at);
}
