<?php

declare(strict_types=1);

/**
 * Re-sync the priority batch's question body and topics from its unit files.
 *
 * Needed because an early build of tools/generate-priority-discussions.php wrapped the
 * "Meta description" line, so the parser saw the second line of the description as the start of
 * the body and swallowed Focus keyword / Topics / Tags into the question body. Result: no
 * question_topics rows (so the threads sorted off-brand in the landing feed) and a visible tail of
 * metadata under the question.
 *
 * Reads the current unit files, so it is safe and idempotent after a regeneration, and a no-op on
 * a database that was imported from the fixed generator. --dry reports only.
 *
 * Usage: C:/xampp/php/php.exe tools/repair-priority-units.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use App\DiscussionImport\ProvisionalTextParser;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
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
$parser = new ProvisionalTextParser();

$files = glob($root.'/docs/darknet-discussions/unit-priority-*.txt') ?: [];
$bodies = 0;
$topicRows = 0;
$missing = 0;
$topicsSeen = [];

foreach ($files as $file) {
    $result = $parser->parse((string) file_get_contents($file));
    foreach ($result['units'] as $unit) {
        $title = (string) $unit['question_title_source'];
        $slug = Str::limit(Str::slug($title), 180, '');
        $questionId = (int) DB::table('questions')->where('slug', $slug)->value('id');
        if ($questionId === 0) {
            $missing++;
            fwrite(STDERR, 'no question for slug '.$slug."\n");

            continue;
        }

        $body = trim((string) $unit['question_body_source']);
        if ($body !== '' && trim((string) DB::table('questions')->where('id', $questionId)->value('body')) !== $body) {
            $bodies++;
            if (! $dry) {
                DB::table('questions')->where('id', $questionId)->update(['body' => $body]);
            }
        }

        foreach ($unit['unknown_metadata'] ?? [] as $field) {
            if (strcasecmp((string) $field['key'], 'Topics') !== 0) {
                continue;
            }
            foreach (array_filter(array_map('trim', explode(',', (string) $field['value']))) as $topicName) {
                $topicSlug = Str::slug($topicName);
                if ($topicSlug === '') {
                    continue;
                }
                $topicsSeen[$topicSlug] = true;
                if ($dry) {
                    continue;
                }
                DB::table('topics')->insertOrIgnore(['name' => Str::limit($topicName, 80, ''), 'slug' => Str::limit($topicSlug, 90, '')]);
                $topicId = (int) DB::table('topics')->where('slug', $topicSlug)->value('id');
                $inserted = DB::table('question_topics')->insertOrIgnore(['question_id' => $questionId, 'topic_id' => $topicId]);
                $topicRows += $inserted;
            }
        }
    }
}

printf("%s files=%d bodies_repaired=%d topic_rows_added=%d topics=%d missing_questions=%d\n",
    $dry ? 'DRY' : 'DONE', count($files), $bodies, $dry ? 0 : $topicRows, count($topicsSeen), $missing);
