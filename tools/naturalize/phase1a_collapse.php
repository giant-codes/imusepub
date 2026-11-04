<?php

declare(strict_types=1);

/**
 * PHASE 1a — collapse the vote split onto the single LikeCount accessor.
 * Pure file edits: rewrites the duplicated like-count expressions to call App\Support\LikeCount.
 *
 * Usage: C:/xampp/php/php.exe tools/naturalize/phase1a_collapse.php
 */

$root = dirname(__DIR__, 2);
$edits = 0;
$fails = [];

$apply = static function (string $rel, callable $mutate) use ($root, &$edits, &$fails): void {
    $path = $root.'/'.$rel;
    $before = (string) file_get_contents($path);
    $after = $mutate($before);
    if ($after === $before) {
        $fails[] = $rel.' (no change)';

        return;
    }
    file_put_contents($path, $after);
    $edits++;
    echo 'patched  '.$rel.PHP_EOL;
};

/* --- QuesviController: one accessor for both question and answer counts -------------- */
$apply('app/Http/Controllers/QuesviController.php', static function (string $c): string {
    $c = str_replace(
        'use App\Support\TopicIcons;',
        "use App\\Support\\LikeCount;\nuse App\\Support\\TopicIcons;",
        $c
    );

    $c = preg_replace(
        "#private function questionLikeExpr\(\): string.*?\n    \}#s",
        "private function questionLikeExpr(): string\n    {\n        return LikeCount::questionExpr('q');\n    }",
        $c,
        1
    ) ?? $c;

    return preg_replace(
        "#\\\$likeCount = Schema::hasTable\('historical_answer_like_baselines'\).*?;\r?\n#s",
        "\$likeCount = LikeCount::answerExpr('a');\n",
        $c,
        1
    ) ?? $c;
});

/* --- QaInteractionController: comment expression + the three toggle counters --------- */
$apply('app/Http/Controllers/QaInteractionController.php', static function (string $c): string {
    $c = str_replace(
        'use App\Support\RankScore;',
        "use App\\Support\\LikeCount;\nuse App\\Support\\RankScore;",
        $c
    );

    $c = preg_replace(
        "#\\\$commentLikeCount = Schema::hasTable\('historical_comment_like_baselines'\).*?;\r?\n#s",
        "\$commentLikeCount = LikeCount::commentExpr('c');\n",
        $c,
        1
    ) ?? $c;

    foreach ([['question_likes', 'question'], ['answer_likes', 'answer'], ['comment_likes', 'comment']] as [$table, $method]) {
        $c = preg_replace(
            "#\\\$count = DB::table\('".$table."'\)->where\('.".substr($table, 0, -6)."_id', \\\$id\)->count\(\).*?;\r?\n#s",
            "\$count = LikeCount::".$method.'($id);'."\n",
            $c,
            1
        ) ?? $c;
    }

    return $c;
});

/* --- AdminDashboardController: the site-wide likes tile ------------------------------ */
$apply('app/Http/Controllers/AdminDashboardController.php', static function (string $c): string {
    $c = str_replace(
        'use Illuminate\Http\Request;',
        "use App\\Support\\LikeCount;\nuse Illuminate\\Http\\Request;",
        $c
    );

    return preg_replace(
        "#'likes' => DB::table\('question_likes'\)->count\(\).*?->sum\('adjustment'\),\n#s",
        "'likes' => LikeCount::sumAll(),\n",
        $c,
        1
    ) ?? $c;
});

/* --- RankScore: share the same definition so the two can never drift ----------------- */
$apply('app/Support/RankScore.php', static function (string $c): string {
    return preg_replace(
        "#        \\\$likes = '\(SELECT COUNT\(\*\) FROM question_likes.*?\n        return \\\$replies\.' \* 3 \+ '\.\\\$answers\.' \* 2 \+ \('\.\\\$likes\.'\)';#s",
        "        return \$replies.' * 3 + '.\$answers.' * 2 + ('.LikeCount::questionExpr('q').')';",
        $c,
        1
    ) ?? $c;
});

echo PHP_EOL.'files patched: '.$edits.PHP_EOL;
foreach ($fails as $f) {
    echo 'UNCHANGED: '.$f.PHP_EOL;
}
