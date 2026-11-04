<?php

declare(strict_types=1);

/**
 * (Re)apply questions.hub_priority from the title heuristic. Idempotent: recomputes every row
 * so a title change or a new import is picked up. Run after imports.
 *
 * Usage: C:/xampp/php/php.exe tools/seed-hub-priority.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use App\Support\HubPriority;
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

if (! Schema::hasColumn('questions', 'hub_priority')) {
    fwrite(STDERR, "questions.hub_priority is missing, run php artisan migrate first\n");
    exit(1);
}

$counts = [1 => 0, 2 => 0, 3 => 0];
$written = 0;
DB::table('questions')->select('id', 'title', 'hub_priority')->chunkById(500, function ($rows) use (&$counts, &$written, $dry): void {
    foreach ($rows as $row) {
        $level = HubPriority::forTitle($row->title);
        if ($level > 0) {
            $counts[$level] = ($counts[$level] ?? 0) + 1;
        }
        if (! $dry && (int) $row->hub_priority !== $level) {
            DB::table('questions')->where('id', $row->id)->update(['hub_priority' => $level]);
        }
        $written++;
    }
});

printf("%s scanned=%d how_to_card=%d method=%d\n", $dry ? 'DRY' : 'DONE', $written, $counts[3] ?? 0, $counts[2] ?? 0);

// Keep the how-to-card threads in the `method` hub so the priority they carry is visible there.
$methodTopic = DB::table('topics')->where('slug', 'method')->value('id');
if (! $dry && $methodTopic) {
    $ids = DB::table('questions')->where('hub_priority', '>=', HubPriority::HOW_TO_CARD)->pluck('id');
    $have = DB::table('question_topics')->where('topic_id', $methodTopic)->whereIn('question_id', $ids)->pluck('question_id');
    $missing = $ids->diff($have);
    foreach ($missing->chunk(500) as $chunk) {
        DB::table('question_topics')->insertOrIgnore(
            $chunk->map(static fn ($id): array => ['question_id' => (int) $id, 'topic_id' => (int) $methodTopic])->all()
        );
    }
    printf("tagged into method=%d (method hub now=%d)\n", $missing->count(), DB::table('question_topics')->where('topic_id', $methodTopic)->count());
}
