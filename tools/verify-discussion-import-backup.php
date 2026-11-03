<?php
declare(strict_types=1);
define('QUESVI_BACKUP_LIBRARY_ONLY',true);
require __DIR__.'/discussion-import-backup-restore.php';
$stage='crypto';
try {
    $root=sys_get_temp_dir().'/quesvi-backup-fixture-'.bin2hex(random_bytes(8));mkdir($root,0700,true);
    $canary='FABRICATED_BACKUP_CANARY_'.bin2hex(random_bytes(8));$plain=str_repeat($canary,7000);$key=random_bytes(32);
    $input=fopen('php://temp','w+b');fwrite($input,$plain);rewind($input);
    $summary=qvEncrypt($input,$root.'/data.qenc',$key,'fixture');fclose($input);
    $out=fopen('php://temp','w+b');$decoded=qvDecrypt($root.'/data.qenc',$key,'fixture',$out);rewind($out);
    if(stream_get_contents($out)!==$plain||$decoded!==$summary||str_contains(file_get_contents($root.'/data.qenc'),$canary)){throw new RuntimeException('E_CRYPTO');}fclose($out);
    $stage='tamper';$bytes=file_get_contents($root.'/data.qenc');$bytes[50]=chr(ord($bytes[50])^1);file_put_contents($root.'/tampered.qenc',$bytes);
    $rejected=false;try{qvDecrypt($root.'/tampered.qenc',$key,'fixture');}catch(QuesviBackupFailure){$rejected=true;}if(!$rejected)throw new RuntimeException('E_TAMPER');
    file_put_contents($root.'/truncated.qenc',substr(file_get_contents($root.'/data.qenc'),0,-20));
    $rejected=false;try{qvDecrypt($root.'/truncated.qenc',$key,'fixture');}catch(QuesviBackupFailure){$rejected=true;}if(!$rejected)throw new RuntimeException('E_TRUNCATE');
    $stage='archive';mkdir($root.'/project');file_put_contents($root.'/project/fabricated.txt',$canary);
    $archive=qvArchiveProject($root.'/project',$root.'/project.zip',$root.'/project.qenc',$key);
    if($archive['file_count']!==1||str_contains(file_get_contents($root.'/project.qenc'),$canary))throw new RuntimeException('E_ARCHIVE');
    echo json_encode(['status'=>'backup_fixture_verified','checks'=>5,'database_access'=>false,'real_files_accessed'=>false]).PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'failed','code'=>$e instanceof QuesviBackupFailure?$e->safeCode:'E_BACKUP_FIXTURE','stage'=>$stage,'zip_loaded'=>class_exists('ZipArchive'),'database_access'=>false]).PHP_EOL;exit(1);}finally{restore_error_handler();}
