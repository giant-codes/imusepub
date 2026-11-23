<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\DiscussionImport\ProvisionalTextParser;
$f = $argv[1];
$r = (new ProvisionalTextParser())->parse((string) file_get_contents($f));
foreach ($r['units'] as $u) {
    echo 'title: ', $u['question_title_source'], "\n";
    foreach ($u['answers'] as $i => $a) {
        printf("a%-3d author=%s status=%s counters=%d date=%s\n", $i + 1, $a['display_author'] ?? '-', $a['author_attribution_status'] ?? '-', count($a['counters']), $a['date']['status']);
        foreach ($a['replies'] as $rep) {
            printf("     reply author=%s status=%s body=%s\n", $rep['display_author'] ?? '-', $rep['author_attribution_status'] ?? '-', substr((string) $rep['body'], 0, 30));
        }
    }
}
