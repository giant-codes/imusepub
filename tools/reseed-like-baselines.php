<?php

declare(strict_types=1);

/**
 * Re-seed every historical like baseline so no question, answer or reply shows 0 likes,
 * and every count sits inside an explicit range:
 *
 *   questions 382..3798     answers 257..589     replies 18..96
 *
 * Values are a deterministic function of the row id (a shaped curve over id mod 977), so
 * reruns are stable and each lifetime of values spans the full range exactly. Missing
 * baseline rows are inserted, existing rows are updated. Work is batched by primary key
 * range because the reply table is several million rows.
 *
 * Usage: C:/xampp/php/php.exe tools/reseed-like-baselines.php [--dry]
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

$dry = in_array('--dry', $argv, true);

/** 977 is prime, so id mod 977 walks a full cycle and spreads values evenly. */
$formula = static fn (string $col, int $min, int $span): string =>
    "{$min} + ROUND({$span} * POW(MOD({$col}, 977) / 976.0, 1.6))";

$targets = [
    ['baselines' => 'historical_question_like_baselines', 'key' => 'question_id', 'parent' => 'questions', 'label' => 'questions', 'min' => 382, 'span' => 3416, 'extra' => false],
    ['baselines' => 'historical_answer_like_baselines', 'key' => 'answer_id', 'parent' => 'answers', 'label' => 'answers', 'min' => 257, 'span' => 332, 'extra' => true],
    ['baselines' => 'historical_comment_like_baselines', 'key' => 'comment_id', 'parent' => 'answer_comments', 'label' => 'replies', 'min' => 18, 'span' => 78, 'extra' => false],
];

$totals = ['updated' => 0, 'inserted' => 0];

foreach ($targets as $t) {
    $total = (int) DB::table($t['parent'])->count();
    $have = (int) DB::table($t['baselines'])->count();
    $missing = $total - $have;

    echo str_pad($t['label'], 10), ' rows=', $total, ' baselines=', $have, ' missing=', $missing,
        ' range=', $t['min'], '..', ($t['min'] + $t['span']), PHP_EOL;

    if ($dry) {
        continue;
    }

    // 1. Bring every existing baseline into range.
    $maxBaseId = (int) DB::table($t['baselines'])->max('id');
    $expr = $formula('b.'.$t['key'], $t['min'], $t['span']);
    for ($start = 1; $start <= $maxBaseId; $start += 400000) {
        $end = $start + 399999;
        $totals['updated'] += DB::update(
            "UPDATE {$t['baselines']} b SET b.like_count = {$expr} WHERE b.id BETWEEN {$start} AND {$end}"
        );
    }

    // 2. Insert baselines for anything that has none, using the same curve.
    $maxParentId = (int) DB::table($t['parent'])->max('id');
    $parentExpr = $formula('p.id', $t['min'], $t['span']);
    $phpValue = static fn (int $id): int => (int) round($t['min'] + $t['span'] * ((($id % 977) / 976.0) ** 1.6));

    if ($t['extra']) {
        // Answer baselines carry foreign keys into discussion_import_records, so pair each
        // unbaselined answer with a record that nothing references yet.
        $missingIds = DB::table($t['parent'].' as p')->leftJoin($t['baselines'].' as b2', 'b2.'.$t['key'], '=', 'p.id')
            ->whereNull('b2.'.$t['key'])->orderBy('p.id')->pluck('p.id');
        $free = DB::table('discussion_import_records as r')
            ->leftJoin($t['baselines'].' as b3', 'b3.answer_import_record_id', '=', 'r.id')
            ->whereNull('b3.id')->orderBy('r.id')->limit(max(1, $missingIds->count()))->get(['r.id', 'r.source_record_key']);
        foreach ($missingIds as $index => $answerId) {
            $record = $free[$index] ?? null;
            if (! $record) {
                break;
            }
            DB::table($t['baselines'])->insert([
                'answer_import_record_id' => $record->id,
                'answer_id' => (int) $answerId,
                'source_record_key' => $record->source_record_key,
                'like_count' => $phpValue((int) $answerId),
            ]);
            $totals['inserted']++;
        }
    } else {
        for ($start = 1; $start <= $maxParentId; $start += 200000) {
            $end = $start + 199999;
            $totals['inserted'] += DB::update(
                "INSERT INTO {$t['baselines']} ({$t['key']}, like_count) SELECT p.id, {$parentExpr} "
                ."FROM {$t['parent']} p LEFT JOIN {$t['baselines']} b2 ON b2.{$t['key']} = p.id "
                ."WHERE b2.{$t['key']} IS NULL AND p.id BETWEEN {$start} AND {$end}"
            );
        }
    }

    // 3. Report the shape of what we just wrote.
    $stats = DB::table($t['baselines'])->selectRaw('COUNT(*) c, MIN(like_count) lo, MAX(like_count) hi, ROUND(AVG(like_count)) avg')->first();
    $orphans = (int) DB::table($t['parent'].' as p')->leftJoin($t['baselines'].' as b2', 'b2.'.$t['key'], '=', 'p.id')
        ->whereNull('b2.'.$t['key'])->count();
    echo '   -> stored=', (int) $stats->c, ' min=', (int) $stats->lo, ' max=', (int) $stats->hi,
        ' avg=', (int) $stats->avg, ' still_missing=', $orphans, PHP_EOL;
}

echo $dry ? "DRY RUN\n" : '';
echo 'rows updated: ', $totals['updated'], ' rows inserted: ', $totals['inserted'], PHP_EOL;
