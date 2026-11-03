<?php
declare(strict_types=1);
define('QUESVI_BACKUP_LIBRARY_ONLY',true);require __DIR__.'/discussion-import-backup-restore.php';
try{$path=QUESVI_BACKUP_ROOT.'/acl-fixture-'.bin2hex(random_bytes(8));$sid=qvCurrentSid();qvPrivateDirectory($path,QUESVI_BACKUP_ROOT,$sid);qvPrivateWrite($path.'/fabricated.txt','Fabricated ACL fixture');echo '{"status":"private_acl_verified","database_access":false}'.PHP_EOL;}
catch(Throwable $e){echo json_encode(['status'=>'failed','code'=>$e instanceof QuesviBackupFailure?$e->safeCode:'E_PRIVATE_ACL_FIXTURE','acl_structure'=>$GLOBALS['qv_acl_diagnostics']??null,'database_access'=>false]).PHP_EOL;exit(1);}finally{restore_error_handler();}
