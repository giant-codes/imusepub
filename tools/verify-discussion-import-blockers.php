<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
ini_set('display_errors', '0'); ini_set('log_errors', '0');
set_error_handler(static function (): never { throw new RuntimeException('E_WARNING'); });
try {
    $key = str_repeat('a', 64); $checks = 0;
    $reporter = new App\DiscussionImport\EligibilityBlockerReport();
    $r = $reporter->aggregate([
        ['source_key' => $key, 'reasons' => ['E_METADATA_UNKNOWN']],
        ['source_key' => $key, 'reasons' => ['E_METADATA_UNKNOWN', 'E_DATE_UNSUPPORTED']],
        ['source_key' => str_repeat('b', 64), 'reasons' => []],
    ]);
    $rows = array_column($r['rows'], null, 'code');
    if ($r['source_validated'] !== 1 || $rows['E_METADATA_UNKNOWN']['distinct_units'] !== 2
        || $rows['E_METADATA_UNKNOWN']['affected_files'] !== 1 || $rows['E_METADATA_UNKNOWN']['sole_blocker_units'] !== 1) { throw new RuntimeException('E_MATRIX'); }
    $checks++;
    try { $reporter->aggregate([['source_key'=>$key,'reasons'=>['PRIVATE_CANARY_REASON']]]); throw new RuntimeException('E_ALLOWED'); }
    catch (App\DiscussionImport\ImportFormatException) { $checks++; }
    $root = sys_get_temp_dir().'/quesvi-blocker-canary-'.bin2hex(random_bytes(8));
    $source = $root.'/source'; $state = $root.'/QuesviImportPrivate/state'; mkdir($source,0700,true);
    putenv('LOCALAPPDATA='.$root);
    $canary = 'FABRICATED_CANARY_'.bin2hex(random_bytes(8));
    $fixture = "QUESTION 1 — Fabricated title\nAsked: 2025-02-03 · ".$canary.": private-value\nAnswer 1 — @".$canary." — ▲ 2 — 2025-02-03\nFabricated answer.\n";
    file_put_contents($source.'/'.$canary.'.txt',$fixture);
    (new App\DiscussionImport\PrivateStructuralScan())->run($source,$state);
    $p=proc_open([PHP_BINARY,__DIR__.'/discussion-import-blockers.php',$state],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
    if($exit!==0||$err!==''||str_contains($out,$canary)||str_contains($out,'private-value')){throw new RuntimeException('E_REDACTION');}
    $decoded=json_decode($out,true,64,JSON_THROW_ON_ERROR);
    if(($decoded['units']??null)!==1||($decoded['structural_families_distinct_units']['UNKNOWN_FIELD_SAME_LINE_AS_APPROVED_METADATA']??0)!==1){throw new RuntimeException('E_SHAPE');}
    $checks+=2;
    echo json_encode(['status'=>'verified','checks'=>$checks,'real_files_accessed'=>false,'database_access'=>false]).PHP_EOL;
}catch(Throwable){echo '{"status":"failed","code":"E_BLOCKER_CANARY","database_access":false}'.PHP_EOL;exit(1);}finally{restore_error_handler();}
