<?php

declare(strict_types=1);

/** Structural pre-check for one unit file, using the import parser and source gate. */

require __DIR__.'/../vendor/autoload.php';

use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;
use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__);
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$file = $argv[1] ?? '';
$bytes = (string) file_get_contents($root.'/docs/darknet-discussions/'.$file);
echo 'bytes='.strlen($bytes).' bom='.(str_starts_with($bytes, "\xEF\xBB\xBF") ? 'yes' : 'no')
    .' emdash='.substr_count($bytes, "\xE2\x80\x94").' triangle='.substr_count($bytes, "\xE2\x96\xB2")."\n";

$parser = new ProvisionalTextParser();
$res = $parser->parse($bytes);
echo 'file_status='.$res['file_status'].' units='.count($res['units']).' unassigned='.$res['unassigned_regions']
    .' issues='.implode(',', $res['issues'])."\n";

$profile = ImportProfile::fromJson((string) file_get_contents($root.'/docs/discussion-import/local-structural-import-profile.json'));
$gate = new QuestionUnitEligibility();
foreach ($res['units'] as $i => $unit) {
    $ev = $gate->evaluate($unit, $res, str_repeat('a', 64), str_repeat('b', 64), $i + 1, $profile->hash);
    echo 'unit#'.$unit['source_id'].' status='.$ev['status'].' reasons='.implode(',', $ev['reasons'])."\n";
    echo '  title='.$unit['question_title_source']."\n";
    echo '  qdate='.json_encode($unit['question_date'])."\n";
    echo '  answers='.count($unit['answers']).' replies='.$ev['record_counts']['replies']
        .' baselines='.$ev['record_counts']['baselines'].' unit_issues='.implode(',', $unit['issues'])."\n";
}
