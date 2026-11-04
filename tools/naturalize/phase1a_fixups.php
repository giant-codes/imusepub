<?php

declare(strict_types=1);

/**
 * PHASE 1a fixups — index-based slicing (no regex anchors) + de-duplicate the added import.
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase1a_fixups.php
 */

$root = dirname(__DIR__, 2);
$changed = 0;

$patch = static function (string $rel, string $needle, string $replacement) use ($root, &$changed): void {
    $path = $root.'/'.$rel;
    $c = (string) file_get_contents($path);
    $start = strpos($c, $needle);
    if ($start === false) {
        echo 'MISS   '.$rel.' :: '.$needle.PHP_EOL;

        return;
    }
    $end = strpos($c, ';', $start);
    if ($end === false) {
        echo 'NO-END '.$rel.' :: '.$needle.PHP_EOL;

        return;
    }
    $after = substr($c, 0, $start).$replacement.substr($c, $end + 1);
    if ($after !== $c) {
        file_put_contents($path, $after);
        $changed++;
        echo 'patched '.$rel.' :: '.$needle.PHP_EOL;
    }
};

$dedupe = static function (string $rel) use ($root, &$changed): void {
    $path = $root.'/'.$rel;
    $lines = file($path) ?: [];
    $out = [];
    $prev = null;
    foreach ($lines as $line) {
        if ($line === "use App\\Support\\LikeCount;\n" && $line === $prev) {
            continue;
        }
        $out[] = $line;
        $prev = $line;
    }
    if ($out !== $lines) {
        file_put_contents($path, implode('', $out));
        $changed++;
        echo 'deduped '.$rel.PHP_EOL;
    }
};

// 1. duplicate import from the first pass
foreach (['app/Http/Controllers/QuesviController.php', 'app/Http/Controllers/QaInteractionController.php', 'app/Http/Controllers/AdminDashboardController.php'] as $f) {
    $dedupe($f);
}

// 2. the remaining expressions, sliced from needle to the statement's terminating ';'
$patch('app/Http/Controllers/QuesviController.php',
    "return Schema::hasTable('historical_question_like_baselines')",
    "return LikeCount::questionExpr('q')");

$patch('app/Http/Controllers/QuesviController.php',
    "\$likeCount = Schema::hasTable('historical_answer_like_baselines')",
    "\$likeCount = LikeCount::answerExpr('a')");

$patch('app/Http/Controllers/QaInteractionController.php',
    "\$commentLikeCount = Schema::hasTable('historical_comment_like_baselines')",
    "\$commentLikeCount = LikeCount::commentExpr('c')");

foreach ([['question_likes', 'question'], ['answer_likes', 'answer'], ['comment_likes', 'comment']] as [$table, $method]) {
    $patch('app/Http/Controllers/QaInteractionController.php',
        "\$count = DB::table('".$table."')->where('".substr($table, 0, -6)."_id', \$id)->count()",
        "\$count = LikeCount::".$method.'($id)');
}

echo PHP_EOL.'files changed: '.$changed.PHP_EOL;

// 3. the slice consumed the statement's ';' — put it back (idempotent).
$semi = static function (string $rel) use ($root, &$changed): void {
    $path = $root.'/'.$rel;
    $c = (string) file_get_contents($path);
    $touched = 0;
    foreach (['question', 'answer', 'comment'] as $m) {
        $needle = '$count = LikeCount::'.$m.'($id)';
        $pos = strpos($c, $needle);
        if ($pos === false) {
            continue;
        }
        $after = $pos + strlen($needle);
        if (($c[$after] ?? '') === ';') {
            continue;
        }
        $c = substr($c, 0, $after).';'.substr($c, $after);
        $touched++;
    }
    if ($touched > 0) {
        file_put_contents($path, $c);
        $changed++;
        echo 'semicolons restored: '.$touched.' in '.$rel.PHP_EOL;
    }
};
$semi('app/Http/Controllers/QaInteractionController.php');
